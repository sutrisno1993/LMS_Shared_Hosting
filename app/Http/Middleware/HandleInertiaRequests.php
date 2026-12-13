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
        $subdomain = strtolower(explode('.', $request->getHost())[0] ?? '');

        if (app()->environment(['local', 'development'])) {
            $isBekasi = !($subdomain === 'jakarta' || $subdomain === 'jkt');
        } else {
            $isBekasi = ($subdomain === 'bekasi' || $subdomain === 'bks');
        }

        $setting = null;
        $curriculum = null;
        try {
            $setting = AppSetting::with('activeCurriculum')->first();
            $curriculum = $setting?->activeCurriculum ?? CurriculumProfile::where('is_active', true)->first();
        } catch (\Exception $e) {
            $setting = null;
        }

        $branchName = $setting?->branch_name ?: ($isBekasi ? 'LMS 11 Maret Bekasi' : 'LMS 11 Maret Jakarta');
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
            ];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $authUserPayload,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'message' => fn () => $request->session()->get('message'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'app' => [
                'branch' => [
                    'code' => $isBekasi ? 'BKS' : 'JKT',
                    'name' => $branchName,
                ],
                'settings' => [
                    'operation_mode' => $setting?->operation_mode ?? 'PRO',
                    'school_level' => $setting?->school_level ?? 'SMK',
                    'academic_year' => $setting?->academic_year ?? '2026/2027',
                    'active_semester' => $setting?->active_semester ?? 'GANJIL',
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
