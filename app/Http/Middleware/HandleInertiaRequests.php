<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use App\Models\CurriculumProfile;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $host = strtolower($request->getHost());
        $subdomain = strtolower(explode('.', $host)[0] ?? '');

        if ($subdomain === 'jkt' || $subdomain === 'jakarta' || str_contains($host, 'jkt.')) {
            $branchCode = 'JKT';
            $branchName = 'LMS SMK 11 Maret Jakarta';
        } elseif ($subdomain === 'bks' || $subdomain === 'bekasi' || str_contains($host, 'bks.')) {
            $branchCode = 'BKS';
            $branchName = 'LMS SMK 11 Maret Bekasi';
        } elseif (app()->environment(['local', 'development']) || in_array($host, ['localhost', '127.0.0.1'], true)) {
            $branchCode = 'LOCAL';
            $branchName = 'LMS SMK 11 Maret (Lokal)';
        } else {
            $branchCode = 'JKT';
            $branchName = 'LMS SMK 11 Maret Jakarta';
        }

        $setting = null;
        $curriculum = null;
        try {
            $setting = AppSetting::with('activeCurriculum')->first();
            $curriculum = $setting?->activeCurriculum ?? CurriculumProfile::where('is_active', true)->first();
        } catch (\Exception $e) {
            $setting = null;
        }

        $terminology = array_merge(
            CurriculumProfile::defaultTerminology(),
            $curriculum?->terminology ?? []
        );

        $authUserPayload = null;
        if ($user = $request->user()) {
            $walikelasClass = $user->role === 'TEACHER'
                ? \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first()
                : null;
            $isPetugasAbsen = false;
            $anomalyCount = 0;

            try {
                if ($user->role === 'STUDENT' && $user->id_siswa) {
                    $isPetugasAbsen = (bool) \App\Models\Student::where('id_siswa', $user->id_siswa)->value('is_petugas_absen');
                } elseif ($user->role === 'ADMIN') {
                    $anomalyCount = \App\Models\AttendanceAnomaly::where('is_resolved', false)->count();
                } elseif ($walikelasClass) {
                    $anomalyCount = \App\Models\AttendanceAnomaly::where('id_kelas', $walikelasClass->id_kelas)
                        ->where('is_resolved', false)
                        ->count();
                }
            } catch (\Throwable $e) {
                $isPetugasAbsen = false;
                $anomalyCount = 0;
            }

            $mustChangePassword = false;
            if (in_array($user->role, ['TEACHER', 'STUDENT'], true) && $user->password_changed_at === null) {
                $sessionCheckKey = 'checked_pwd_changed_v1_' . $user->id;
                if ($request->hasSession() && $request->session()->has($sessionCheckKey)) {
                    $mustChangePassword = (bool) $request->session()->get($sessionCheckKey);
                } else {
                    $isStillDefault = true;
                    try {
                        if ($user->role === 'TEACHER' && $user->id_guru) {
                            $noWa = \App\Models\Teacher::where('id_guru', $user->id_guru)->value('no_wa');
                            if (!empty($noWa) && !\Illuminate\Support\Facades\Hash::check((string) $noWa, (string) $user->password)) {
                                $isStillDefault = false;
                            }
                        } elseif ($user->role === 'STUDENT' && $user->id_siswa) {
                            $st = \App\Models\Student::find($user->id_siswa, ['nisn', 'nis']);
                            $matchesNisn = $st && !empty($st->nisn) && \Illuminate\Support\Facades\Hash::check((string) $st->nisn, (string) $user->password);
                            $matchesNis = $st && !empty($st->nis) && \Illuminate\Support\Facades\Hash::check((string) $st->nis, (string) $user->password);
                            if ($st && !$matchesNisn && !$matchesNis) {
                                $isStillDefault = false;
                            }
                        }
                    } catch (\Throwable $e) {
                        $isStillDefault = true;
                    }

                    if (!$isStillDefault) {
                        $user->forceFill(['password_changed_at' => now()])->save();
                        $mustChangePassword = false;
                    } else {
                        $mustChangePassword = true;
                    }

                    if ($request->hasSession()) {
                        $request->session()->put($sessionCheckKey, $mustChangePassword);
                    }
                }
            }

            $authUserPayload = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'id_guru' => $user->id_guru,
                'id_siswa' => $user->id_siswa,
                'is_walikelas' => $walikelasClass !== null,
                'is_petugas_absen' => $isPetugasAbsen,
                'anomaly_count' => $anomalyCount,
                'can_monitor_curriculum' => $user->canMonitorCurriculum(),
                'is_owner' => str_starts_with(strtolower((string) $user->email), 'sutrisno763'),
                'must_change_password' => $mustChangePassword,
            ];
        }

        $teacherNotifications = fn () => [];
        if ($user && $user->role === 'TEACHER' && $user->id_guru) {
            $idGuru = (int) $user->id_guru;
            $teacherNotifications = function () use ($idGuru) {
                try {
                    return app(\App\Services\TeacherNotificationService::class)->getNotificationsForTeacher($idGuru);
                } catch (\Throwable $e) {
                    return [];
                }
            };
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $authUserPayload,
                'notifications' => $teacherNotifications,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'message' => fn () => $request->session()->get('message'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'app' => [
                'branch' => [
                    'code' => $branchCode,
                    'name' => $branchName,
                ],
                'settings' => [
                    'operation_mode' => $setting?->operation_mode ?? 'PRO',
                    'simple_mode' => (bool) ($setting?->simple_mode ?? ($setting?->operation_mode === 'SIMPLE')),
                    'allow_global_cp_tp_edit' => (bool) ($setting?->allow_global_cp_tp_edit ?? false),
                    'global_cp_tp_deadline' => $setting?->global_cp_tp_deadline?->format('Y-m-d'),
                    'school_level' => $setting?->school_level ?? 'SMK',
                    'academic_year' => $setting?->academic_year ?? '2026/2027',
                    'active_semester' => $setting?->active_semester ?? 'GANJIL',
                    'expected_semester' => ((int) now()->month >= 7) ? 'GANJIL' : 'GENAP',
                    'expected_academic_year' => ((int) now()->month >= 7)
                        ? (now()->year . '/' . (now()->year + 1))
                        : ((now()->year - 1) . '/' . now()->year),
                    'semester_mismatch' => ($setting?->active_semester ?? 'GANJIL') !== (((int) now()->month >= 7) ? 'GANJIL' : 'GENAP'),
                    'default_kkm' => $setting?->default_kkm ?? 75,
                    'tingkat_options' => $setting?->tingkat_options ?? ['X', 'XI', 'XII'],
                    'jurusan_options' => $setting?->jurusan_options ?? ['UMUM'],
                    'kategori_mapel_options' => $setting?->kategori_mapel_options ?? ['Umum', 'Kejuruan', 'Muatan Lokal', 'Pilihan'],
                    'shift_options' => $setting?->shift_options ?? ['PAGI', 'SIANG'],
                    'default_sync_mode' => $setting?->default_sync_mode ?? 'MERGE_SAFE',
                ],
                'curriculum' => [
                    'id' => $curriculum?->id,
                    'code' => $curriculum?->code ?? 'MERDEKA',
                    'name' => $curriculum?->name ?? 'Kurikulum Merdeka',
                    'terminology' => $terminology,
                    'semester_labels' => $curriculum?->semester_labels ?? [
                        'GANJIL' => 'Semester Ganjil',
                        'GENAP' => 'Semester Genap',
                    ],
                ],
                'is_local_env' => app()->environment(['local', 'development']),
                'current_time' => now()->format('Y-m-d H:i:s'),
                'is_mock_time' => app()->environment(['local', 'development']) && \Illuminate\Support\Facades\Cache::has('time_offset'),
                'time_offset' => app()->environment(['local', 'development']) ? (\Illuminate\Support\Facades\Cache::get('time_offset', 0) * 1000) : 0,
                'real_time' => date('Y-m-d H:i:s'),
                'today_schedules' => \Illuminate\Support\Facades\Cache::remember('jp_schedules_today_' . now()->dayOfWeek, 60 * 60, function () {
                    $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                    return \App\Models\JpSchedule::where('hari', $days[now()->dayOfWeek])->get();
                }),
            ],
        ];
    }
}
