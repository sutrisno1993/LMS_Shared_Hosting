<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\CpClassTeacher;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\Teacher;
use App\Models\Timetable;
use Illuminate\Support\Collection;

class TeacherNotificationService
{
    /**
     * Ambil daftar tugas yang sudah dikumpulkan siswa namun belum dinilai.
     */
    public function getUngradedTasks(int $idGuru, int $limit = 5): Collection
    {
        return Assignment::with(['clas:id_kelas,nama_kelas', 'subject:id_mapel,nama_mapel', 'tp:id_tp,kode_tp'])
            ->where('id_guru', $idGuru)
            ->whereIn('status', ['AKTIF', 'SELESAI'])
            ->whereHas('submissions', fn ($q) => $q->whereNotNull('first_submitted_at')->where('status', '!=', 'DINILAI'))
            ->withCount([
                'submissions as ungraded_count' => fn ($q) => $q->whereNotNull('first_submitted_at')->where('status', '!=', 'DINILAI'),
            ])
            ->orderByDesc('ungraded_count')
            ->limit($limit)
            ->get()
            ->map(fn ($a) => [
                'id_tugas' => $a->id_tugas,
                'id_mapel' => (int) $a->id_mapel,
                'id_kelas' => (int) $a->id_kelas,
                'id_kbm_session' => $a->id_kbm_session ? (int) $a->id_kbm_session : null,
                'judul' => $a->judul,
                'tp_kode' => $a->tp?->kode_tp,
                'nama_kelas' => $a->clas->nama_kelas ?? '-',
                'nama_mapel' => $a->subject->nama_mapel ?? '-',
                'ungraded_count' => (int) $a->ungraded_count,
                'href' => $a->id_kbm_session
                    ? "/guru/sesi-kbm/{$a->id_kbm_session}/tugas/{$a->id_tugas}"
                    : "/guru/perangkat-pembelajaran?id_mapel={$a->id_mapel}&id_kelas={$a->id_kelas}",
            ])
            ->values();
    }

    /**
     * Ringkasan per mapel untuk TP yang belum memiliki materi ajar tertaut.
     */
    public function getMissingTpMaterialsSummary(int $idGuru, int $limit = 3): Collection
    {
        $setting = AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $semester = $setting->active_semester ?? 'GANJIL';

        $allocations = ClassSubject::with(['clas:id_kelas,nama_kelas,is_active', 'subject:id_mapel,nama_mapel'])
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->where(function ($query) use ($idGuru) {
                $query->where('id_guru_mutlak', $idGuru)
                    ->orWhereIn(
                        'id_class_subject',
                        Timetable::where('id_guru', $idGuru)->pluck('id_class_subject')
                    );
            })
            ->get();

        if ($allocations->isEmpty()) {
            return collect();
        }

        $mapelGroups = $allocations->groupBy('id_mapel');
        $cpsByMapel = CurriculumCp::with([
            'tps' => fn ($q) => $q->orderBy('urutan')->orderBy('id_tp'),
            'tps.cpMaterials:id_cp_material',
        ])
            ->whereIn('id_mapel', $mapelGroups->keys()->all())
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->get()
            ->groupBy('id_mapel');

        $allCpIds = $cpsByMapel->flatten(1)->pluck('id_cp')->unique()->values()->all();
        $cpOwnerMap = !empty($allCpIds)
            ? CpClassTeacher::whereIn('id_cp', $allCpIds)
                ->get(['id_cp', 'id_kelas', 'id_guru'])
                ->mapWithKeys(fn ($r) => [$r->id_cp . '-' . $r->id_kelas => (int) $r->id_guru])
                ->all()
            : [];

        $items = collect();
        foreach ($mapelGroups as $idMapel => $group) {
            $firstAlloc = $group->first();
            $classIdsForMapel = $group->pluck('id_kelas')->map(fn ($id) => (int) $id)->unique()->all();
            $cps = $cpsByMapel->get($idMapel, collect())->filter(function ($cp) use ($idGuru, $classIdsForMapel, $cpOwnerMap) {
                if (($cp->is_global === false || $cp->is_global === 0) && (int) $cp->id_guru !== $idGuru) {
                    return false;
                }
                // Jika setiap kelas yang diampu punya klaim CP oleh guru lain, abaikan TP CP tsb
                $ownedByOtherEverywhere = count($classIdsForMapel) > 0 && collect($classIdsForMapel)->every(function ($idKls) use ($cp, $idGuru, $cpOwnerMap) {
                    $key = $cp->id_cp . '-' . $idKls;
                    return isset($cpOwnerMap[$key]) && $cpOwnerMap[$key] !== $idGuru;
                });
                return !$ownedByOtherEverywhere;
            });
            $missingTps = $cps->flatMap(fn ($cp) => $cp->tps)
                ->filter(fn ($tp) => $tp->cpMaterials->isEmpty())
                ->values();

            if ($missingTps->isEmpty()) {
                continue;
            }

            $sampleTpCodes = $missingTps
                ->take(3)
                ->map(fn ($tp) => $tp->kode_tp ?: $tp->deskripsi_tp)
                ->filter()
                ->values()
                ->all();

            $items->push([
                'id_mapel' => (int) $idMapel,
                'id_kelas' => (int) $firstAlloc->id_kelas,
                'nama_mapel' => $firstAlloc->subject?->nama_mapel ?? 'Mata Pelajaran',
                'missing_count' => $missingTps->count(),
                'sample_tps' => $sampleTpCodes,
                'href' => "/guru/perangkat-pembelajaran?id_mapel={$idMapel}&id_kelas={$firstAlloc->id_kelas}",
            ]);
        }

        return $items
            ->sortByDesc('missing_count')
            ->take($limit)
            ->values();
    }

    /**
     * Susun maks. 6 notifikasi urgen yang dapat langsung ditindaklanjuti guru.
     */
    public function getNotificationsForTeacher(int $idGuru, int $maxItems = 6): array
    {
        $items = collect();
        $today = now()->toDateString();
        $daysMap = [
            0 => 'MINGGU',
            1 => 'SENIN',
            2 => 'SELASA',
            3 => 'RABU',
            4 => 'KAMIS',
            5 => 'JUMAT',
            6 => 'SABTU',
        ];
        $hariEnum = $daysMap[now()->dayOfWeek] ?? 'SENIN';

        // 1. Sesi KBM hari ini yang masih AKTIF
        $activeSessions = KbmSession::with(['clas:id_kelas,nama_kelas', 'subject:id_mapel,nama_mapel'])
            ->where('tanggal', $today)
            ->where('id_guru_aktual', $idGuru)
            ->where('status_sesi', 'AKTIF')
            ->orderByDesc('id')
            ->get();

        foreach ($activeSessions as $session) {
            $items->push([
                'id' => 'session-active-' . $session->id,
                'type' => 'session_active',
                'severity' => 'urgent',
                'title' => 'Sesi KBM masih aktif: ' . ($session->clas->nama_kelas ?? '-') . ' — ' . ($session->subject->nama_mapel ?? '-'),
                'description' => 'Pastikan absensi dan jurnal diisi lalu akhiri sesi setelah pelajaran selesai.',
                'cta' => 'Buka Sesi',
                'href' => "/guru/sesi-kbm/{$session->id}",
            ]);
        }

        // 2. Tugas Piket Hari Ini
        $teacher = Teacher::find($idGuru);
        if ($teacher) {
            $piketPagi = is_array($teacher->piket_pagi) ? $teacher->piket_pagi : [];
            $piketSiang = is_array($teacher->piket_siang) ? $teacher->piket_siang : [];
            if (in_array($hariEnum, $piketPagi, true) || in_array($hariEnum, $piketSiang, true)) {
                $items->push([
                    'id' => 'piket-' . $today,
                    'type' => 'piket_today',
                    'severity' => 'urgent',
                    'title' => 'Anda bertugas Piket Hari Ini',
                    'description' => 'Pantau keterlambatan & periksa kelas yang membutuhkan penanganan piket.',
                    'cta' => 'Tugas Piket',
                    'href' => '/guru/tugas-piket',
                ]);
            }
        }

        // 3. Tugas Pengganti / Inval Hari Ini yang belum selesai
        $invalSessions = KbmSession::with(['clas:id_kelas,nama_kelas', 'subject:id_mapel,nama_mapel'])
            ->where('tanggal', $today)
            ->where('id_guru_aktual', $idGuru)
            ->where(function ($q) use ($idGuru) {
                $q->whereNull('id_guru_terjadwal')
                    ->orWhere('id_guru_terjadwal', '!=', $idGuru);
            })
            ->whereNotIn('status_sesi', ['SELESAI', 'KOSONG'])
            ->get();

        foreach ($invalSessions as $inv) {
            $items->push([
                'id' => 'inval-' . $inv->id,
                'type' => 'inval_today',
                'severity' => 'urgent',
                'title' => 'Tugas Guru Pengganti: ' . ($inv->clas->nama_kelas ?? '-') . ' — ' . ($inv->subject->nama_mapel ?? '-'),
                'description' => 'Anda ditugaskan mengisi kelas pengganti hari ini.',
                'cta' => 'Masuk Kelas',
                'href' => "/guru/sesi-kbm/{$inv->id}",
            ]);
        }

        // 4. Tugas siswa yang sudah dikumpulkan namun belum dinilai
        foreach ($this->getUngradedTasks($idGuru, 3) as $task) {
            $tpPrefix = $task['tp_kode'] ? "[{$task['tp_kode']}] " : '';
            $items->push([
                'id' => 'ungraded-' . $task['id_tugas'],
                'type' => 'ungraded_task',
                'severity' => 'warning',
                'title' => $task['ungraded_count'] . ' kiriman belum dinilai — ' . $tpPrefix . $task['judul'],
                'description' => $task['nama_kelas'] . ' • ' . $task['nama_mapel'],
                'cta' => 'Beri Nilai',
                'href' => $task['href'],
            ]);
        }

        // 5. Guru produktif yang ditugaskan mengajar kelas aktif tetapi belum mengambil Elemen/CP
        foreach (app(CpTpLearningService::class)->getMissingProductiveCpClaims($idGuru)->take(3) as $claimGap) {
            $desc = $claimGap['status_reason'] === 'BELUM_ADA_CP_MASTER'
                ? 'Master Elemen/CP mapel produktif semester ini masih kosong. Silakan susun CP atau hubungi Admin.'
                : ($claimGap['status_reason'] === 'SEMUA_CP_SUDAH_DIKLAIM_TIM'
                    ? 'Seluruh Elemen/CP sudah diambil rekan tim. Koordinasikan dengan Admin jika perlu pembagian ulang.'
                    : "Tersedia {$claimGap['unclaimed_cp_count']} Elemen/CP yang belum diambil pada semester ini.");
            $items->push([
                'id' => 'missing-cp-claim-' . $claimGap['id_kelas'] . '-' . $claimGap['id_mapel'],
                'type' => 'productive_missing_cp',
                'severity' => 'urgent',
                'title' => "Belum mengambil Elemen/CP: {$claimGap['nama_mapel']} — {$claimGap['nama_kelas']}",
                'description' => $desc,
                'cta' => 'Ambil Elemen / CP',
                'href' => $claimGap['href'],
            ]);
        }

        // 6. Ringkasan TP yang belum memiliki materi ajar (maks. 2 mapel agar tidak spam)
        foreach ($this->getMissingTpMaterialsSummary($idGuru, 2) as $summary) {
            $sampleLabel = count($summary['sample_tps']) > 0
                ? ' (' . implode(', ', $summary['sample_tps']) . ')'
                : '';
            $items->push([
                'id' => 'missing-tp-materi-' . $summary['id_mapel'],
                'type' => 'tp_missing_material',
                'severity' => 'info',
                'title' => $summary['missing_count'] . ' TP belum punya materi — ' . $summary['nama_mapel'],
                'description' => 'Lengkapi materi di Perangkat Pembelajaran' . $sampleLabel . '.',
                'cta' => 'Unggah Materi',
                'href' => $summary['href'],
            ]);
        }

        return $items->take($maxItems)->values()->all();
    }
}
