<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\KbmSession;
use App\Models\Student;
use App\Models\StudentDiscipline;
use App\Models\Clas;

class GuruPiketController extends Controller
{
    /**
     * Halaman Utama Tugas Piket
     */
    public function index()
    {
        $user = Auth::user();
        $teacherInfo = Teacher::find($user->id_guru);
        
        $dayOfWeek = now()->dayOfWeek;
        $days = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
        $hariEnum = $days[$dayOfWeek];
        $todayStr = now()->toDateString();
        
        $piketPagi = is_array($teacherInfo->piket_pagi) ? $teacherInfo->piket_pagi : [];
        $piketSiang = is_array($teacherInfo->piket_siang) ? $teacherInfo->piket_siang : [];
        
        $isPiketPagi = in_array($hariEnum, $piketPagi);
        $isPiketSiang = in_array($hariEnum, $piketSiang);

        // Cek apakah guru ini piket hari ini
        if (!$teacherInfo || (!$isPiketPagi && !$isPiketSiang)) {
            return redirect()->route('guru.dashboard')->with('error', 'Anda tidak dijadwalkan piket hari ini.');
        }

        // Tentukan shift piket aktif (bisa pagi atau siang)
        $shiftPiket = $isPiketPagi ? 'PAGI' : 'SIANG';
        $operationMode = \App\Models\AppSetting::current()->operation_mode ?? 'PRO';

        if ($operationMode === 'SIMPLE') {
            // Mode Sederhana: Kehadiran harian seluruh guru aktif pada shift tersebut (tanpa terikat slot JP)
            $shiftCol = $shiftPiket === 'PAGI' ? 'shift_pagi' : 'shift_siang';
            $teachersRaw = Teacher::where('is_active', true)
                ->where($shiftCol, true)
                ->orderBy('nama_guru')
                ->get();

            $guruIds = $teachersRaw->pluck('id_guru')->all();
            $attendances = TeacherAttendance::where('tanggal', $todayStr)
                ->whereIn('id_guru', $guruIds)
                ->get()
                ->keyBy('id_guru');

            $openedCounts = KbmSession::where('tanggal', $todayStr)
                ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
                ->whereIn('id_guru_aktual', $guruIds)
                ->selectRaw('id_guru_aktual, COUNT(*) as cnt')
                ->groupBy('id_guru_aktual')
                ->pluck('cnt', 'id_guru_aktual');

            $teachersList = $teachersRaw->map(function ($t) use ($attendances, $openedCounts) {
                $att = $attendances->get($t->id_guru);
                $cnt = (int) ($openedCounts[$t->id_guru] ?? 0);
                // Jika guru sudah membuka kelas hari ini namun piket belum mencentang, otomatis dianggap sudah hadir mengajar
                return [
                    'id_guru' => $t->id_guru,
                    'nama_guru' => $t->nama_guru,
                    'jam_ke' => null,
                    'sesi_dibuka' => $cnt,
                    'status' => $att ? $att->status : ($cnt > 0 ? 'HADIR' : null),
                    'keterangan_jam' => $att ? $att->keterangan_jam : ($cnt > 0 ? "Sudah buka {$cnt} sesi kelas" : null),
                ];
            })->values();
        } else {
            // Mode Pro: Ambil semua sesi KBM terjadwal hari ini (berdasarkan shift)
            $sessions = KbmSession::with(['guruTerjadwal', 'clas'])
                ->where('tanggal', $todayStr)
                ->whereHas('clas', function($q) use ($shiftPiket) {
                    $q->where('shift_operasional', $shiftPiket);
                })
                ->get();

            // Cari jam pertama tiap guru
            $firstSessionPerTeacher = [];
            foreach ($sessions as $session) {
                $id = $session->id_guru_terjadwal;
                if (!$id) continue;
                
                if (!isset($firstSessionPerTeacher[$id]) || $session->jam_ke < $firstSessionPerTeacher[$id]) {
                    $firstSessionPerTeacher[$id] = $session->jam_ke;
                }
            }

            $guruIds = array_keys($firstSessionPerTeacher);
            $attendances = TeacherAttendance::where('tanggal', $todayStr)
                ->whereIn('id_guru', $guruIds)
                ->get()
                ->keyBy('id_guru');

            $teachersRaw = Teacher::whereIn('id_guru', $guruIds)->orderBy('nama_guru')->get();
            
            $teachersList = $teachersRaw->map(function ($t) use ($firstSessionPerTeacher, $attendances) {
                $att = $attendances->get($t->id_guru);
                return [
                    'id_guru' => $t->id_guru,
                    'nama_guru' => $t->nama_guru,
                    'jam_ke' => $firstSessionPerTeacher[$t->id_guru],
                    'sesi_dibuka' => null,
                    'status' => $att ? $att->status : null,
                    'keterangan_jam' => $att ? $att->keterangan_jam : null,
                ];
            })->sortBy('jam_ke')->values();
        }

        // Data untuk Tab Siswa Terlambat
        $allStudents = Student::with('clas')->orderBy('nama_siswa')->get()->map(function($s) {
            return [
                'id' => $s->id_siswa,
                'nama' => $s->nama_siswa,
                'nis' => $s->nis,
                'kelas' => $s->clas->nama_kelas ?? 'Unknown',
            ];
        });

        $lateStudentsToday = StudentDiscipline::with('student.clas')
            ->where('tanggal_tindakan', $todayStr)
            ->where('kategori_kasus', 'ABSENSI')
            ->orderBy('created_at', 'desc')
            ->get()->map(function($d) {
                return [
                    'id' => $d->id,
                    'nama' => $d->student->nama_siswa ?? 'Unknown',
                    'kelas' => $d->student->clas->nama_kelas ?? 'Unknown',
                    'kasus_detail' => $d->kasus_detail,
                    'keterangan' => $d->keterangan,
                    'tipe_tindakan' => $d->tipe_tindakan,
                    'waktu' => $d->created_at->format('H:i'),
                ];
            });

        // Data Kelas untuk Tab Keliling Kelas (difilter berdasarkan shift piket & aktif)
        $classes = Clas::where('is_active', true)
            ->where('shift_operasional', $shiftPiket)
            ->orderBy('tingkat')
            ->orderBy('nama_kelas')
            ->get()->map(function($c) {
                return [
                    'id' => $c->id_kelas,
                    'nama_kelas' => $c->nama_kelas
                ];
            });

        $anomaliesToday = \App\Models\AttendanceAnomaly::with(['student', 'clas', 'subject', 'teacher'])
            ->where('tanggal', $todayStr)
            ->orderBy('is_resolved')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'nama_siswa' => $a->student?->nama_siswa ?? '-',
                'kelas' => $a->clas?->nama_kelas ?? '-',
                'mapel' => $a->subject?->nama_mapel ?? '-',
                'guru' => $a->teacher?->nama_guru ?? '-',
                'deskripsi' => $a->deskripsi,
                'is_resolved' => (bool) $a->is_resolved,
            ])->values();

        return Inertia::render('Guru/TugasPiket', [
            'shift' => $shiftPiket,
            'operationMode' => $operationMode,
            'hariIni' => $todayStr,
            'teachers' => $teachersList,
            'students' => $allStudents,
            'lateStudentsToday' => $lateStudentsToday,
            'classes' => $classes,
            'anomaliesToday' => $anomaliesToday,
        ]);
    }

    /**
     * Simpan Absensi Harian Guru (Oleh Piket)
     */
    public function simpanAbsensiGuru(Request $request)
    {
        $request->validate([
            'id_guru' => 'required|exists:teachers,id_guru',
            'status' => 'required|in:HADIR,TERLAMBAT,SAKIT,IZIN,ALPA,LAINNYA',
            'keterangan_jam' => 'nullable|string',
        ]);

        $todayStr = now()->toDateString();
        $user = Auth::user();
        $teacherInfo = Teacher::find($user->id_guru);
        $dayOfWeek = now()->dayOfWeek;
        $days = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
        $hariEnum = $days[$dayOfWeek];
        
        $piketPagi = is_array($teacherInfo->piket_pagi) ? $teacherInfo->piket_pagi : [];
        $isPiketPagi = in_array($hariEnum, $piketPagi);
        
        $shiftPiket = $isPiketPagi ? 'PAGI' : 'SIANG';

        TeacherAttendance::updateOrCreate(
            [
                'tanggal' => $todayStr,
                'id_guru' => $request->id_guru,
            ],
            [
                'shift' => $shiftPiket,
                'waktu_datang' => in_array($request->status, ['HADIR', 'TERLAMBAT']) ? now()->toTimeString() : null,
                'status' => $request->status,
                'keterangan_jam' => $request->keterangan_jam,
            ]
        );

        return redirect()->back()->with('success', 'Absensi harian guru berhasil disimpan.');
    }

    /**
     * Simpan Data Siswa Terlambat (Oleh Piket)
     * Sekaligus OTOMATIS mengubah status Absen Harian dari ALPA menjadi HADIR (Status: Terlambat)!
     */
    public function catatSiswaTelat(Request $request)
    {
        $request->validate([
            'id_siswa' => 'required|exists:students,id_siswa',
            'alasan' => 'nullable|string',
            'tindakan' => 'required|string',
        ]);

        $todayStr = now()->toDateString();
        $siswa = Student::findOrFail($request->id_siswa);
        $wasFlippedFromAlpa = false;

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $siswa, $todayStr, &$wasFlippedFromAlpa) {
            StudentDiscipline::create([
                'id_siswa' => $siswa->id_siswa,
                'kategori_kasus' => 'ABSENSI',
                'kasus_detail' => 'TERLAMBAT DATANG',
                'tipe_tindakan' => $request->tindakan,
                'tanggal_tindakan' => $todayStr,
                'keterangan' => $request->alasan,
            ]);

            $daily = \App\Models\StudentDailyAttendance::where('id_siswa', $siswa->id_siswa)
                ->where('tanggal', $todayStr)
                ->first();

            if (!$daily || in_array($daily->status, ['ALPA', 'HADIR'], true)) {
                if ($daily && $daily->status === 'ALPA') {
                    $wasFlippedFromAlpa = true;
                }

                \App\Models\StudentDailyAttendance::updateOrCreate(
                    ['id_siswa' => $siswa->id_siswa, 'tanggal' => $todayStr],
                    [
                        'id_kelas' => $siswa->id_kelas,
                        'status' => 'HADIR',
                        'is_terlambat' => true,
                        'waktu_datang' => now()->toTimeString(),
                        'keterangan' => $request->alasan ?: 'Terlambat datang (dicatat Petugas Piket)',
                        'recorded_by_role' => 'PIKET',
                        'recorded_by_user_id' => Auth::id(),
                    ]
                );

                // Jika sedang ada sesi KBM AKTIF hari ini di kelas siswa tersebut yang masih SYSTEM ALPA, ubah ke HADIR
                $activeSessionIds = KbmSession::where('tanggal', $todayStr)
                    ->where('id_kelas', $siswa->id_kelas)
                    ->where('status_sesi', 'AKTIF')
                    ->pluck('id');

                if ($activeSessionIds->isNotEmpty()) {
                    \App\Models\StudentAttendance::whereIn('id_kbm_session', $activeSessionIds)
                        ->where('id_siswa', $siswa->id_siswa)
                        ->where('metode', 'SYSTEM')
                        ->where('status', 'ALPA')
                        ->update(['status' => 'HADIR']);
                }
            }
        });

        $msg = $wasFlippedFromAlpa
            ? "Keterlambatan {$siswa->nama_siswa} dicatat & status Absen Harian yang semula ALFA otomatis diubah menjadi HADIR (Terlambat)!"
            : "Data keterlambatan {$siswa->nama_siswa} berhasil dicatat (Hadir - Terlambat).";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Catat Absensi Kelas (Rekap Harian Piket Keliling)
     */
    public function catatAbsensiKelas(Request $request)
    {
        $request->validate([
            'id_kelas' => 'required|exists:classes,id_kelas',
            'absensi' => 'required|array',
        ]);

        $todayStr = now()->toDateString();
        $kelas = Clas::findOrFail($request->id_kelas);

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $todayStr, $kelas) {
            foreach ($request->absensi as $absen) {
                $status = $absen['status'] ?? 'HADIR';
                if (in_array($status, ['SAKIT', 'IZIN', 'ALPA'], true)) {
                    $detail = "TIDAK HADIR ({$status}) - Rekap Harian Piket";

                    StudentDiscipline::create([
                        'id_siswa' => $absen['id_siswa'],
                        'kategori_kasus' => 'ABSENSI',
                        'kasus_detail' => $detail,
                        'tipe_tindakan' => 'Dicatat Piket',
                        'tanggal_tindakan' => $todayStr,
                        'keterangan' => $absen['keterangan'] ?? null,
                    ]);

                    $existing = \App\Models\StudentDailyAttendance::where('id_siswa', $absen['id_siswa'])
                        ->where('tanggal', $todayStr)
                        ->first();

                    if (!$existing || !$existing->is_locked_walas) {
                        \App\Models\StudentDailyAttendance::updateOrCreate(
                            ['id_siswa' => $absen['id_siswa'], 'tanggal' => $todayStr],
                            [
                                'id_kelas' => $kelas->id_kelas,
                                'status' => $status,
                                'is_terlambat' => false,
                                'keterangan' => $absen['keterangan'] ?? null,
                                'recorded_by_role' => 'PIKET',
                                'recorded_by_user_id' => Auth::id(),
                            ]
                        );
                    }
                }
            }
        });

        return redirect()->back()->with('success', "Absensi harian kelas {$kelas->nama_kelas} berhasil direkap.");
    }
}
