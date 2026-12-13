<?php

namespace App\Services;

use App\Models\Clas;
use App\Models\ClassDailyLink;
use App\Models\Event;
use App\Models\Student;
use App\Models\StudentDailyAttendance;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MissedAttendanceAuditService
{
    protected const HARI_SINGKAT = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    protected const BULAN_SINGKAT = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /**
     * Cek apakah suatu event di tabel `events` merupakan libur/pengecualian seharian bagi kelas tertentu.
     */
    protected function isHolidayForClass(Event $event, Clas $clas): bool
    {
        // Jika event hanya membatasi jam_ke tertentu (bukan libur/kegiatan seharian), tetap ada absen harian
        if (is_array($event->jam_ke) && count($event->jam_ke) > 0) {
            return false;
        }

        // Cek target shift
        $targetShift = strtoupper((string) ($event->target_shift ?? ''));
        if ($targetShift !== '' && $targetShift !== 'SEMUA' && $targetShift !== 'ALL') {
            $classShift = strtoupper((string) ($clas->shift_operasional ?? 'PAGI'));
            if ($targetShift !== $classShift) {
                return false;
            }
        }

        // Cek target kelas (null/kosong = berlaku untuk seluruh kelas)
        if (is_array($event->target_kelas) && count($event->target_kelas) > 0) {
            $ids = array_map('intval', $event->target_kelas);
            if (!in_array((int) $clas->id_kelas, $ids, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Format tanggal singkat Indonesia (misal "Sen, 08 Des").
     */
    protected function formatShortIndoDate(Carbon $date): string
    {
        return self::HARI_SINGKAT[$date->dayOfWeek] . ', ' . $date->format('d') . ' ' . self::BULAN_SINGKAT[$date->month];
    }

    /**
     * Format nomor WhatsApp Indonesia (628...).
     */
    protected function formatWaNumber(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }
        $clean = preg_replace('/[^0-9]/', '', $raw);
        if (!$clean) {
            return null;
        }
        if (str_starts_with($clean, '0')) {
            return '62' . substr($clean, 1);
        }
        return $clean;
    }

    /**
     * Membangun audit absensi harian kelewat (Live Hari Ini + Rekap Bulanan) untuk Admin.
     * Hari efektif = Senin–Jumat, dikurangi hari libur dari tabel `events`.
     */
    public function buildMonthlyAudit(int $bulan, int $tahun, ?int $filterKelasId = null): array
    {
        $today = Carbon::today();
        $todayStr = $today->toDateString();

        $monthStart = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        // Batasi sampai hari ini agar tanggal masa depan tidak dihitung kelewat
        $effectiveEnd = $monthEnd->gt($today) ? $today->copy() : $monthEnd->copy();

        $classes = Clas::with(['waliKelas'])
            ->where('is_active', true)
            ->when($filterKelasId, fn ($q) => $q->where('id_kelas', $filterKelasId))
            ->orderBy('tingkat')
            ->orderBy('nama_kelas')
            ->get();

        $classIds = $classes->pluck('id_kelas');

        // Hitung siswa aktif & petugas absen per kelas
        $studentsByClass = Student::whereIn('id_kelas', $classIds)
            ->orderBy('nama_siswa')
            ->get(['id_siswa', 'id_kelas', 'nama_siswa', 'is_petugas_absen'])
            ->groupBy('id_kelas');

        // Ambil semua event pada rentang bulan terpilih (+ hari ini bila bulan berbeda)
        $eventsStart = $monthStart->copy()->min($today)->toDateString();
        $eventsEnd = $effectiveEnd->copy()->max($today)->toDateString();
        $events = Event::whereBetween('tanggal', [$eventsStart, $eventsEnd])->get();
        $eventsByDate = $events->groupBy(function ($ev) {
            return $ev->tanggal instanceof Carbon ? $ev->tanggal->toDateString() : substr((string) $ev->tanggal, 0, 10);
        });

        // Kumpulkan daftar tanggal Senin–Jumat di bulan terpilih hingga effectiveEnd
        $weekdayDates = [];
        if ($effectiveEnd->gte($monthStart)) {
            $cursor = $monthStart->copy();
            while ($cursor->lte($effectiveEnd)) {
                if ($cursor->isWeekday()) {
                    $weekdayDates[] = $cursor->copy();
                }
                $cursor->addDay();
            }
        }

        // Ambil pasangan (id_kelas, tanggal) yang SUDAH mengisi student_daily_attendances
        $filledPairs = StudentDailyAttendance::whereIn('id_kelas', $classIds)
            ->whereBetween('tanggal', [$eventsStart, $eventsEnd])
            ->select('id_kelas', 'tanggal')
            ->distinct()
            ->get();

        $filledLookup = [];
        foreach ($filledPairs as $pair) {
            $dStr = $pair->tanggal instanceof Carbon ? $pair->tanggal->toDateString() : substr((string) $pair->tanggal, 0, 10);
            $filledLookup[(int) $pair->id_kelas][$dStr] = true;
        }

        // Cek status foto kegiatan pagi hari ini di class_daily_links
        $todayLinks = ClassDailyLink::whereIn('id_kelas', $classIds)
            ->where('tanggal', $todayStr)
            ->get()
            ->keyBy('id_kelas');

        $isTodayWeekday = $today->isWeekday();
        $todayWholeSchoolHoliday = null;
        if ($isTodayWeekday) {
            foreach ($eventsByDate->get($todayStr, collect()) as $ev) {
                $noClassLimit = !is_array($ev->target_kelas) || count($ev->target_kelas) === 0;
                $noShiftLimit = empty($ev->target_shift) || in_array(strtoupper((string) $ev->target_shift), ['SEMUA', 'ALL'], true);
                $noJamLimit = !is_array($ev->jam_ke) || count($ev->jam_ke) === 0;
                if ($noClassLimit && $noShiftLimit && $noJamLimit) {
                    $todayWholeSchoolHoliday = $ev->nama_event;
                    break;
                }
            }
        }

        $todayEffectiveTotal = 0;
        $todayFilledCount = 0;
        $todayMissingClasses = [];

        $totalEffectiveInstances = 0;
        $totalFilledInstances = 0;
        $totalMissedInstances = 0;
        $classesWithMissed = 0;

        $classRows = [];

        foreach ($classes as $cls) {
            $cid = (int) $cls->id_kelas;
            $classStudents = $studentsByClass->get($cid, collect());
            $studentCount = $classStudents->count();
            if ($studentCount === 0) {
                continue;
            }

            $petugasNames = $classStudents->where('is_petugas_absen', true)->pluck('nama_siswa')->values()->all();
            $waliNama = $cls->waliKelas?->nama_guru ?? 'Belum Diatur';
            $waliWa = $this->formatWaNumber($cls->waliKelas?->no_wa);

            // 1. Cek status Live Hari Ini untuk kelas ini
            $todayIsHolidayForClass = !$isTodayWeekday;
            $todayHolidayName = !$isTodayWeekday ? 'Akhir Pekan' : null;
            if (!$todayIsHolidayForClass) {
                foreach ($eventsByDate->get($todayStr, collect()) as $ev) {
                    if ($this->isHolidayForClass($ev, $cls)) {
                        $todayIsHolidayForClass = true;
                        $todayHolidayName = $ev->nama_event;
                        break;
                    }
                }
            }

            $todayFilled = isset($filledLookup[$cid][$todayStr]);
            $todayLink = $todayLinks->get($cid);
            $todayHasPhoto = $todayLink && is_array($todayLink->foto_kegiatan_pagi) && count($todayLink->foto_kegiatan_pagi) > 0;

            if ($todayIsHolidayForClass) {
                $todayStatus = 'LIBUR_ATAU_AKHIR_PEKAN';
            } else {
                $todayEffectiveTotal++;
                if ($todayFilled) {
                    $todayFilledCount++;
                    $todayStatus = 'SUDAH_ISI';
                } else {
                    $todayStatus = 'BELUM_ISI';
                    $todayMissingClasses[] = [
                        'id_kelas' => $cid,
                        'nama_kelas' => $cls->nama_kelas,
                        'shift' => $cls->shift_operasional ?? 'PAGI',
                        'jumlah_siswa' => $studentCount,
                        'wali_kelas' => $waliNama,
                        'no_hp_wali' => $waliWa,
                        'petugas_absen' => $petugasNames,
                        'today_has_photo' => $todayHasPhoto,
                        'allow_student_backfill' => (bool) $cls->allow_student_backfill_attendance,
                    ];
                }
            }

            // 2. Hitung audit bulanan untuk kelas ini
            $effectiveDaysCount = 0;
            $filledDaysCount = 0;
            $missedDates = [];

            foreach ($weekdayDates as $dateObj) {
                $dStr = $dateObj->toDateString();

                $exempted = false;
                foreach ($eventsByDate->get($dStr, collect()) as $ev) {
                    if ($this->isHolidayForClass($ev, $cls)) {
                        $exempted = true;
                        break;
                    }
                }
                if ($exempted) {
                    continue;
                }

                $effectiveDaysCount++;
                if (isset($filledLookup[$cid][$dStr])) {
                    $filledDaysCount++;
                } else {
                    $missedDates[] = [
                        'tanggal' => $dStr,
                        'label' => $this->formatShortIndoDate($dateObj),
                        'is_today' => $dStr === $todayStr,
                    ];
                }
            }

            $missedCount = count($missedDates);
            $compliancePct = $effectiveDaysCount > 0
                ? round(($filledDaysCount / $effectiveDaysCount) * 100, 1)
                : 100.0;

            $totalEffectiveInstances += $effectiveDaysCount;
            $totalFilledInstances += $filledDaysCount;
            $totalMissedInstances += $missedCount;
            if ($missedCount > 0) {
                $classesWithMissed++;
            }

            $classRows[] = [
                'id_kelas' => $cid,
                'nama_kelas' => $cls->nama_kelas,
                'shift' => $cls->shift_operasional ?? 'PAGI',
                'jumlah_siswa' => $studentCount,
                'wali_kelas' => $waliNama,
                'no_hp_wali' => $waliWa,
                'petugas_absen' => $petugasNames,
                'allow_student_backfill' => (bool) $cls->allow_student_backfill_attendance,
                'today_status' => $todayStatus,
                'today_holiday_name' => $todayHolidayName,
                'today_has_photo' => $todayHasPhoto,
                'effective_days' => $effectiveDaysCount,
                'filled_days' => $filledDaysCount,
                'missed_days' => $missedCount,
                'compliance_pct' => $compliancePct,
                'missed_dates' => $missedDates,
            ];
        }

        // Urutkan kelas dengan jumlah hari kelewat terbanyak di atas
        usort($classRows, function ($a, $b) {
            if ($b['missed_days'] !== $a['missed_days']) {
                return $b['missed_days'] <=> $a['missed_days'];
            }
            return strcmp($a['nama_kelas'], $b['nama_kelas']);
        });

        $avgCompliance = $totalEffectiveInstances > 0
            ? round(($totalFilledInstances / $totalEffectiveInstances) * 100, 1)
            : 100.0;

        return [
            'today_info' => [
                'date' => $todayStr,
                'date_label' => $this->formatShortIndoDate($today) . ' ' . $today->year,
                'is_effective_school_day' => $isTodayWeekday && $todayWholeSchoolHoliday === null,
                'holiday_name' => !$isTodayWeekday ? 'Akhir Pekan (Sabtu/Minggu)' : $todayWholeSchoolHoliday,
                'total_classes' => $todayEffectiveTotal,
                'filled_count' => $todayFilledCount,
                'missing_count' => count($todayMissingClasses),
                'missing_classes' => $todayMissingClasses,
            ],
            'monthly_summary' => [
                'bulan' => $bulan,
                'tahun' => $tahun,
                'total_effective_weekdays' => count($weekdayDates),
                'total_missed_instances' => $totalMissedInstances,
                'classes_with_missed' => $classesWithMissed,
                'total_classes_audited' => count($classRows),
                'avg_compliance_pct' => $avgCompliance,
            ],
            'class_rows' => $classRows,
        ];
    }

    /**
     * Daftar tanggal hari efektif (Senin–Jumat, non-libur) yang belum terisi untuk 1 kelas
     * dalam N hari terakhir (tidak termasuk hari ini, khusus untuk pengisian susulan Walas / Petugas Kelas).
     */
    public function getMissedPastDatesForClass(int $idKelas, int $lookbackDays = 30): array
    {
        $cls = Clas::find($idKelas);
        if (!$cls) {
            return [];
        }

        $yesterday = Carbon::today()->subDay();
        $start = Carbon::today()->subDays($lookbackDays);

        $events = Event::whereBetween('tanggal', [$start->toDateString(), $yesterday->toDateString()])->get();
        $eventsByDate = $events->groupBy(function ($ev) {
            return $ev->tanggal instanceof Carbon ? $ev->tanggal->toDateString() : substr((string) $ev->tanggal, 0, 10);
        });

        $filledDates = StudentDailyAttendance::where('id_kelas', $idKelas)
            ->whereBetween('tanggal', [$start->toDateString(), $yesterday->toDateString()])
            ->select('tanggal')
            ->distinct()
            ->pluck('tanggal')
            ->map(fn ($d) => $d instanceof Carbon ? $d->toDateString() : substr((string) $d, 0, 10))
            ->flip();

        $missed = [];
        $cursor = $yesterday->copy();
        while ($cursor->gte($start)) {
            if ($cursor->isWeekday()) {
                $dStr = $cursor->toDateString();
                $exempted = false;
                foreach ($eventsByDate->get($dStr, collect()) as $ev) {
                    if ($this->isHolidayForClass($ev, $cls)) {
                        $exempted = true;
                        break;
                    }
                }
                if (!$exempted && !$filledDates->has($dStr)) {
                    $missed[] = [
                        'tanggal' => $dStr,
                        'label' => $this->formatShortIndoDate($cursor) . ' ' . $cursor->year,
                    ];
                }
            }
            $cursor->subDay();
        }

        return $missed;
    }
}
