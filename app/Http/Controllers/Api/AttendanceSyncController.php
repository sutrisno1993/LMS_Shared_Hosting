<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentDailyAttendance;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttendanceSyncController extends Controller
{
    /**
     * GET /api/v1/master-attendance
     * Mengembalikan data master kelas, guru, dan siswa aktif untuk di-pull (Upsert) oleh SI-Absensi.
     */
    public function masterAttendance(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeRequest($request)) {
            return $authError;
        }

        $branch = $this->resolveBranch();
        $database = DB::connection()->getDatabaseName();

        $classes = Clas::query()
            ->where('is_active', true)
            ->orderBy('nama_kelas')
            ->get([
                'id_kelas',
                'nama_kelas',
                'shift_operasional',
                'tingkat',
                'jurusan',
                'id_guru_wali',
                'is_active',
            ]);

        $teachers = Teacher::query()
            ->where('is_active', true)
            ->orderBy('nama_guru')
            ->get([
                'id_guru',
                'nama_guru',
                'kode_guru',
                'no_wa',
                'is_active',
            ]);

        $students = Student::query()
            ->with('clas:id_kelas,nama_kelas')
            ->orderBy('nama_siswa')
            ->get()
            ->map(static function (Student $student) {
                return [
                    'id_siswa'         => $student->id_siswa,
                    'nis'              => $student->nis,
                    'nisn'             => $student->nisn,
                    'nama_siswa'       => $student->nama_siswa,
                    'jenis_kelamin'    => $student->jenis_kelamin ?? null,
                    'id_kelas'         => $student->id_kelas,
                    'nama_kelas'       => $student->clas?->nama_kelas,
                    'status_siswa'     => $student->status_siswa ?? 'AKTIF',
                    'is_petugas_absen' => (bool) ($student->is_petugas_absen ?? false),
                ];
            })
            ->values();

        return response()->json([
            'status'   => 'SUCCESS',
            'branch'   => $branch,
            'database' => $database,
            'classes'  => $classes,
            'teachers' => $teachers,
            'students' => $students,
        ], 200);
    }

    /**
     * POST /api/v1/sync-attendance
     * Menerima push absensi harian dan keterlambatan dari SI-Absensi.
     * Urutan pencocokan siswa: nis -> nisn -> nama_siswa + nama_kelas.
     * Menghormati kunci is_locked_walas.
     */
    public function syncAttendance(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeRequest($request)) {
            return $authError;
        }

        $validated = $request->validate([
            'branch'                     => ['nullable', 'string', 'max:50'],
            'records'                    => ['required', 'array', 'min:1'],
            'records.*.nis'              => ['nullable', 'string', 'max:30'],
            'records.*.nisn'             => ['nullable', 'string', 'max:30'],
            'records.*.nama_siswa'       => ['nullable', 'string', 'max:150'],
            'records.*.nama_kelas'       => ['nullable', 'string', 'max:80'],
            'records.*.tanggal'          => ['required', 'date'],
            'records.*.status'           => ['nullable', 'string', 'max:20'],
            'records.*.is_terlambat'     => ['nullable', 'boolean'],
            'records.*.waktu_datang'     => ['nullable', 'string', 'max:20'],
            'records.*.keterangan'       => ['nullable', 'string', 'max:255'],
            'records.*.recorded_by_role' => ['nullable', 'string', 'max:30'],
            'records.*.force'            => ['nullable', 'boolean'],
        ]);

        // Isolasi cabang ketat (Jakarta != Bekasi) jika LMS_BRANCH dikonfigurasi
        $configuredBranch = $this->resolveBranch(false);
        $incomingBranch = isset($validated['branch']) ? strtoupper(trim($validated['branch'])) : null;
        if ($configuredBranch && $incomingBranch && $configuredBranch !== $incomingBranch) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => "Branch mismatch: server LMS ini untuk cabang {$configuredBranch}, tetapi payload mengirim cabang {$incomingBranch}.",
            ], 403);
        }

        $synced = 0;
        $skippedLocked = 0;
        $unmatched = [];

        foreach ($validated['records'] as $idx => $rec) {
            $student = $this->matchStudent($rec);
            if (! $student) {
                $unmatched[] = [
                    'index'      => $idx,
                    'nis'        => $rec['nis'] ?? null,
                    'nisn'       => $rec['nisn'] ?? null,
                    'nama_siswa' => $rec['nama_siswa'] ?? null,
                    'nama_kelas' => $rec['nama_kelas'] ?? null,
                    'tanggal'    => $rec['tanggal'],
                ];
                continue;
            }

            $tanggal = substr((string) $rec['tanggal'], 0, 10);
            $role = strtoupper(trim((string) ($rec['recorded_by_role'] ?? 'WALI_KELAS')));
            $force = (bool) ($rec['force'] ?? false);
            $isLatePayload = array_key_exists('is_terlambat', $rec) && (bool) $rec['is_terlambat'];

            $existing = StudentDailyAttendance::query()
                ->where('id_siswa', $student->id_siswa)
                ->where('tanggal', $tanggal)
                ->first();

            // Hormati kunci is_locked_walas: push dari PETUGAS_SISWA tidak boleh menimpa kecuali force=true
            if ($existing && $existing->is_locked_walas && $role === 'PETUGAS_SISWA' && ! $force) {
                $skippedLocked++;
                continue;
            }

            [$mappedStatus, $defaultKet] = $this->mapStatus($rec['status'] ?? null);

            // Jika payload hanya keterlambatan (status kosong), pertahankan status existing atau default HADIR
            $finalStatus = $mappedStatus ?? ($existing?->status ?? 'HADIR');
            $finalKet = $rec['keterangan'] ?? ($defaultKet ?? $existing?->keterangan);
            $finalIsTerlambat = array_key_exists('is_terlambat', $rec)
                ? (bool) $rec['is_terlambat']
                : ($existing?->is_terlambat ?? false);
            $finalWaktuDatang = array_key_exists('waktu_datang', $rec)
                ? $this->normalizeTime($rec['waktu_datang'])
                : ($existing?->waktu_datang ?? null);

            // Jika status dari WALI_KELAS (atau sudah terkunci), tandai is_locked_walas = true
            $isLockedWalas = ($existing?->is_locked_walas ?? false) || ($role === 'WALI_KELAS');

            // Khusus update keterlambatan dari PIKET, jangan ubah status non-HADIR yang sudah dikunci jika status tidak dikirim
            if ($isLatePayload && empty($rec['status']) && $existing) {
                $existing->update([
                    'is_terlambat' => true,
                    'waktu_datang' => $finalWaktuDatang ?? $existing->waktu_datang,
                    'keterangan'   => $finalKet ?? $existing->keterangan,
                ]);
                $synced++;
                continue;
            }

            StudentDailyAttendance::updateOrCreate(
                [
                    'id_siswa' => $student->id_siswa,
                    'tanggal'  => $tanggal,
                ],
                [
                    'id_kelas'         => $student->id_kelas,
                    'status'           => $finalStatus,
                    'is_terlambat'     => $finalIsTerlambat,
                    'waktu_datang'     => $finalWaktuDatang,
                    'keterangan'       => $finalKet,
                    'recorded_by_role' => $role ?: 'WALI_KELAS',
                    'is_locked_walas'  => $isLockedWalas,
                ]
            );

            $synced++;
        }

        return response()->json([
            'status'  => 'SUCCESS',
            'branch'  => $this->resolveBranch(),
            'summary' => [
                'total'          => count($validated['records']),
                'synced'         => $synced,
                'skipped_locked' => $skippedLocked,
                'unmatched'      => count($unmatched),
            ],
            'unmatched' => $unmatched,
        ], 200);
    }

    /**
     * Validasi Bearer Token memakai pola yang sama persis dengan TimetableSyncController.
     */
    private function authorizeRequest(Request $request): ?JsonResponse
    {
        $token = $request->bearerToken();
        $expectedKey = config('services.sitab.key') ?: AppSetting::current()->sitab_api_key;

        if (empty($expectedKey)) {
            return response()->json([
                'message' => 'Token API Sinkronisasi belum diatur di LMS (SITAB_API_KEY / app_settings).',
            ], 401);
        }

        if (! $token || ! hash_equals((string) $expectedKey, (string) $token)) {
            return response()->json([
                'message' => 'Unauthorized Access - Invalid Bearer Token.',
            ], 401);
        }

        return null;
    }

    /**
     * Cocokkan siswa dengan urutan prioritas: nis -> nisn -> nama_siswa + nama_kelas.
     */
    private function matchStudent(array $rec): ?Student
    {
        $nis = isset($rec['nis']) ? trim((string) $rec['nis']) : '';
        if ($nis !== '') {
            $found = Student::withoutGlobalScope('active')->where('nis', $nis)->first();
            if ($found) {
                return $found;
            }
        }

        $nisn = isset($rec['nisn']) ? trim((string) $rec['nisn']) : '';
        if ($nisn !== '') {
            $found = Student::withoutGlobalScope('active')->where('nisn', $nisn)->first();
            if ($found) {
                return $found;
            }
        }

        $namaSiswa = isset($rec['nama_siswa']) ? trim((string) $rec['nama_siswa']) : '';
        $namaKelas = isset($rec['nama_kelas']) ? trim((string) $rec['nama_kelas']) : '';
        if ($namaSiswa !== '' && $namaKelas !== '') {
            return Student::withoutGlobalScope('active')
                ->whereRaw('LOWER(nama_siswa) = ?', [mb_strtolower($namaSiswa)])
                ->whereHas('clas', static function ($q) use ($namaKelas) {
                    $q->whereRaw('LOWER(nama_kelas) = ?', [mb_strtolower($namaKelas)]);
                })
                ->first();
        }

        return null;
    }

    /**
     * Mapping kode status SI-Absensi (H, S, I, A, P) & LMS (HADIR, SAKIT, IZIN, ALPA).
     * Mengembalikan [status_lms|null, default_keterangan|null].
     */
    private function mapStatus(?string $rawStatus): array
    {
        if ($rawStatus === null || trim($rawStatus) === '') {
            return [null, null];
        }

        return match (strtoupper(trim($rawStatus))) {
            'H', 'HADIR' => ['HADIR', null],
            'S', 'SAKIT' => ['SAKIT', null],
            'I', 'IZIN'  => ['IZIN', null],
            'A', 'ALPA'  => ['ALPA', null],
            'P', 'PKL'   => ['IZIN', 'PKL'],
            default      => ['HADIR', null],
        };
    }

    private function normalizeTime(?string $time): ?string
    {
        if ($time === null || trim($time) === '') {
            return null;
        }
        $clean = trim($time);
        if (preg_match('/^\d{2}:\d{2}$/', $clean)) {
            return $clean . ':00';
        }
        return $clean;
    }

    private function resolveBranch(bool $withDefault = true): ?string
    {
        $branch = config('services.sitab.branch');
        if (! empty($branch)) {
            return strtoupper(trim((string) $branch));
        }
        return $withDefault ? 'DEFAULT' : null;
    }
}
