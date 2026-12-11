<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubject;
use App\Models\Timetable;
use Illuminate\Support\Facades\DB;

class SitabSyncService
{
    public const MODE_MERGE_SAFE = 'MERGE_SAFE';
    public const MODE_REPLACE_SITAB_ONLY = 'REPLACE_SITAB_ONLY';
    public const MODE_FULL_REPLACE = 'FULL_REPLACE';

    /**
     * Jalankan sinkronisasi data master & jadwal dari payload SITAB secara aman.
     */
    public function sync(array $data, ?string $syncMode = null): array
    {
        $setting = AppSetting::current();
        $mode = strtoupper($syncMode ?: ($setting->default_sync_mode ?? self::MODE_FULL_REPLACE));
        if (!in_array($mode, [self::MODE_MERGE_SAFE, self::MODE_REPLACE_SITAB_ONLY, self::MODE_FULL_REPLACE], true)) {
            $mode = self::MODE_FULL_REPLACE;
        }

        $summary = [
            'mode' => $mode,
            'teachers_synced' => 0,
            'classes_synced' => 0,
            'subjects_synced' => 0,
            'teacher_subjects_synced' => 0,
            'class_subjects_synced' => 0,
            'timetable_synced' => 0,
            'deactivated' => 0,
        ];

        DB::transaction(function () use ($data, $mode, &$summary, $setting) {
            // --- A. SYNC GURU ---
            $activeTeacherIds = [];
            if (!empty($data['teachers']) && is_array($data['teachers'])) {
                foreach ($data['teachers'] as $t) {
                    if (empty($t['kode_guru']) && empty($t['nama_guru'])) {
                        continue;
                    }
                    $lookup = !empty($t['kode_guru'])
                        ? ['kode_guru' => $t['kode_guru']]
                        : ['nama_guru' => $t['nama_guru']];

                    $teacher = Teacher::updateOrCreate(
                        $lookup,
                        [
                            'nama_guru'           => $t['nama_guru'],
                            'hari_tersedia'       => $t['hari_tersedia'] ?? ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'],
                            'shift_pagi'          => $t['shift_pagi'] ?? true,
                            'shift_siang'         => $t['shift_siang'] ?? true,
                            'hari_tersedia_pagi'  => $t['hari_tersedia_pagi'] ?? null,
                            'hari_tersedia_siang' => $t['hari_tersedia_siang'] ?? null,
                            'min_jp'              => $t['min_jp'] ?? 2,
                            'max_jp'              => $t['max_jp'] ?? 60,
                            'allowed_jp_pagi'     => $t['allowed_jp_pagi'] ?? null,
                            'allowed_jp_siang'    => $t['allowed_jp_siang'] ?? null,
                            'no_wa'               => $t['no_wa'] ?? null,
                            'source'              => 'SITAB',
                            'external_ref'        => isset($t['kode_guru']) ? (string) $t['kode_guru'] : null,
                            'is_active'           => true,
                        ]
                    );
                    $activeTeacherIds[] = $teacher->id_guru;
                    \App\Models\User::where('id_guru', $teacher->id_guru)
                        ->update(['name' => $teacher->nama_guru]);
                    $summary['teachers_synced']++;
                }
            }

            // --- B. SYNC KELAS ---
            $activeClassIds = [];
            if (!empty($data['classes']) && is_array($data['classes'])) {
                foreach ($data['classes'] as $c) {
                    if (empty($c['nama_kelas'])) {
                        continue;
                    }
                    $class = Clas::updateOrCreate(
                        ['nama_kelas' => $c['nama_kelas']],
                        [
                            'shift_operasional' => $c['shift_operasional'] ?? 'PAGI',
                            'tingkat'           => $c['tingkat'] ?? null,
                            'jurusan'           => $c['jurusan'] ?? null,
                            'source'            => 'SITAB',
                            'external_ref'      => $c['nama_kelas'],
                            'is_active'         => true,
                        ]
                    );
                    $activeClassIds[] = $class->id_kelas;
                    $summary['classes_synced']++;
                }
            }

            // --- C. SYNC MAPEL ---
            $activeSubjectIds = [];
            if (!empty($data['subjects']) && is_array($data['subjects'])) {
                foreach ($data['subjects'] as $s) {
                    if (empty($s['nama_mapel'])) {
                        continue;
                    }
                    $existing = Subject::where('nama_mapel', $s['nama_mapel'])->first();
                    $subject = Subject::updateOrCreate(
                        ['nama_mapel' => $s['nama_mapel']],
                        [
                            'kategori_mapel' => $s['kategori_mapel'] ?? 'Umum',
                            'tingkat'        => $s['tingkat'] ?? null,
                            'jurusan'        => $s['jurusan'] ?? null,
                            'kkm'            => $s['kkm'] ?? ($existing->kkm ?? ($setting->default_kkm ?? 75)),
                            'source'         => 'SITAB',
                            'external_ref'   => $s['nama_mapel'],
                            'is_active'      => true,
                        ]
                    );
                    $activeSubjectIds[] = $subject->id_mapel;
                    $summary['subjects_synced']++;
                }
            }

            // --- D. SYNC PENUGASAN GURU <-> MAPEL (MANY TO MANY) ---
            $activeTeacherSubjectIds = [];
            if (!empty($data['teacher_subjects']) && is_array($data['teacher_subjects'])) {
                foreach ($data['teacher_subjects'] as $ts) {
                    $tModel = !empty($ts['kode_guru']) ? Teacher::where('kode_guru', $ts['kode_guru'])->first() : null;
                    $sModel = !empty($ts['nama_mapel']) ? Subject::where('nama_mapel', $ts['nama_mapel'])->first() : null;

                    if ($tModel && $sModel) {
                        $pivot = TeacherSubject::updateOrCreate(
                            [
                                'id_guru'  => $tModel->id_guru,
                                'id_mapel' => $sModel->id_mapel,
                            ],
                            [
                                'source' => 'SITAB',
                            ]
                        );
                        $activeTeacherSubjectIds[] = $pivot->id_teacher_subject;
                        $summary['teacher_subjects_synced']++;
                    }
                }
            }

            // --- E. SYNC ALOKASI KURIKULUM (CLASS SUBJECTS) ---
            $activeClassSubjectIds = [];
            if (!empty($data['class_subjects']) && is_array($data['class_subjects'])) {
                foreach ($data['class_subjects'] as $cs) {
                    $cModel = !empty($cs['nama_kelas']) ? Clas::where('nama_kelas', $cs['nama_kelas'])->first() : null;
                    $sModel = !empty($cs['nama_mapel']) ? Subject::where('nama_mapel', $cs['nama_mapel'])->first() : null;

                    if ($cModel && $sModel) {
                        $gMutlakModel = null;
                        if (!empty($cs['kode_guru_mutlak'])) {
                            $gMutlakModel = Teacher::where('kode_guru', $cs['kode_guru_mutlak'])->first();
                        }

                        $allocation = ClassSubject::updateOrCreate(
                            [
                                'id_kelas' => $cModel->id_kelas,
                                'id_mapel' => $sModel->id_mapel,
                            ],
                            [
                                'durasi_jp'      => $cs['durasi_jp'] ?? 2,
                                'id_guru_mutlak' => $gMutlakModel ? $gMutlakModel->id_guru : null,
                                'source'         => 'SITAB',
                            ]
                        );
                        $activeClassSubjectIds[] = $allocation->id_class_subject;
                        $summary['class_subjects_synced']++;
                    }
                }
            }

            // --- F. CLEANUP SESUAI SYNC MODE ---
            if ($mode === self::MODE_FULL_REPLACE) {
                // Reset penuh jadwal & alokasi lama agar 100% sesuai suntikan SITAB terbaru (tidak menimpa/mencampur)
                Timetable::query()->delete();

                if (!empty($data['class_subjects'])) {
                    ClassSubject::whereNotIn('id_class_subject', $activeClassSubjectIds)->delete();
                } elseif (!empty($data['timetable'])) {
                    ClassSubject::query()->delete();
                }

                if (!empty($data['teacher_subjects'])) {
                    TeacherSubject::whereNotIn('id_teacher_subject', $activeTeacherSubjectIds)->delete();
                } elseif (!empty($data['timetable'])) {
                    TeacherSubject::query()->delete();
                }

                if (!empty($data['subjects'])) {
                    $staleSubjects = Subject::whereNotIn('id_mapel', $activeSubjectIds)->get();
                    foreach ($staleSubjects as $staleSub) {
                        $hasHistory = DB::table('kbm_sessions')->where('id_mapel', $staleSub->id_mapel)->exists()
                            || DB::table('assessments')->where('id_mapel', $staleSub->id_mapel)->exists()
                            || DB::table('materials')->where('id_mapel', $staleSub->id_mapel)->exists();
                        if ($hasHistory) {
                            $staleSub->update(['is_active' => false]);
                            $summary['deactivated']++;
                        } else {
                            $staleSub->delete();
                        }
                    }
                }

                if (!empty($data['classes'])) {
                    $staleClasses = Clas::whereNotIn('id_kelas', $activeClassIds)->get();
                    foreach ($staleClasses as $staleClass) {
                        $hasStudentsOrKbm = \App\Models\Student::withoutGlobalScope('active')
                            ->where('id_kelas', $staleClass->id_kelas)
                            ->exists()
                            || DB::table('kbm_sessions')->where('id_kelas', $staleClass->id_kelas)
                                ->whereNotIn('status_sesi', ['KOSONG', 'PENDING'])->exists();

                        if ($hasStudentsOrKbm) {
                            $staleClass->update(['is_active' => false]);
                            $summary['deactivated']++;
                        } else {
                            DB::table('kbm_sessions')->where('id_kelas', $staleClass->id_kelas)->delete();
                            $staleClass->delete();
                        }
                    }
                }

                if (!empty($data['teachers'])) {
                    $staleTeachers = Teacher::whereNotIn('id_guru', $activeTeacherIds)->get();
                    foreach ($staleTeachers as $staleTeacher) {
                        $hasHistory = DB::table('kbm_sessions')
                            ->where(function ($q) use ($staleTeacher) {
                                $q->where('id_guru_aktual', $staleTeacher->id_guru)
                                  ->orWhere('id_guru_terjadwal', $staleTeacher->id_guru);
                            })
                            ->whereNotIn('status_sesi', ['KOSONG', 'PENDING'])
                            ->exists();
                        if ($hasHistory) {
                            $staleTeacher->update(['is_active' => false]);
                            $summary['deactivated']++;
                        } else {
                            $staleTeacher->delete();
                        }
                    }
                }

                // Bersihkan sesi KBM hari ini yang masih KOSONG/PENDING agar ter-generate ulang dari jadwal baru
                $today = now()->toDateString();
                DB::table('kbm_sessions')
                    ->where('tanggal', '>=', $today)
                    ->whereIn('status_sesi', ['KOSONG', 'PENDING'])
                    ->delete();
                \Illuminate\Support\Facades\Cache::forget('kbm_generated_' . $today);
            } elseif ($mode === self::MODE_REPLACE_SITAB_ONLY) {
                // Hanya bersihkan record yang berasal dari SITAB; record MANUAL tetap aman
                if (isset($data['timetable'])) {
                    Timetable::where('source', 'SITAB')->delete();
                }
                if (!empty($data['class_subjects'])) {
                    ClassSubject::where('source', 'SITAB')
                        ->whereNotIn('id_class_subject', $activeClassSubjectIds)
                        ->delete();
                }
                if (!empty($data['teacher_subjects'])) {
                    TeacherSubject::where('source', 'SITAB')
                        ->whereNotIn('id_teacher_subject', $activeTeacherSubjectIds)
                        ->delete();
                }
                if (!empty($data['subjects'])) {
                    $deactivatedSubjects = Subject::where('source', 'SITAB')
                        ->whereNotIn('id_mapel', $activeSubjectIds)
                        ->update(['is_active' => false]);
                    $summary['deactivated'] += $deactivatedSubjects;
                }
                if (!empty($data['classes'])) {
                    $deactivatedClasses = Clas::where('source', 'SITAB')
                        ->whereNotIn('id_kelas', $activeClassIds)
                        ->update(['is_active' => false]);
                    $summary['deactivated'] += $deactivatedClasses;
                }
                if (!empty($data['teachers'])) {
                    $deactivatedTeachers = Teacher::where('source', 'SITAB')
                        ->whereNotIn('id_guru', $activeTeacherIds)
                        ->update(['is_active' => false]);
                    $summary['deactivated'] += $deactivatedTeachers;
                }
            } else {
                // MERGE_SAFE: Data master & manual dipertahankan; hanya perbarui timetable SITAB jika dikirim
                if (isset($data['timetable'])) {
                    Timetable::where('source', 'SITAB')->delete();
                }
            }

            // --- G. SYNC JADWAL BARU (TIMETABLE) ---
            if (!empty($data['timetable']) && is_array($data['timetable'])) {
                foreach ($data['timetable'] as $slot) {
                    $cModel = !empty($slot['nama_kelas']) ? Clas::where('nama_kelas', $slot['nama_kelas'])->first() : null;
                    $sModel = !empty($slot['nama_mapel']) ? Subject::where('nama_mapel', $slot['nama_mapel'])->first() : null;

                    if ($cModel && $sModel) {
                        $csModel = ClassSubject::firstOrCreate(
                            [
                                'id_kelas' => $cModel->id_kelas,
                                'id_mapel' => $sModel->id_mapel,
                            ],
                            [
                                'durasi_jp' => 2,
                                'source'    => 'SITAB',
                            ]
                        );

                        $gModel = !empty($slot['kode_guru'])
                            ? Teacher::where('kode_guru', $slot['kode_guru'])->first()
                            : null;

                        $gOrigModel = !empty($slot['original_guru_kode'])
                            ? Teacher::where('kode_guru', $slot['original_guru_kode'])->first()
                            : null;

                        Timetable::updateOrCreate(
                            [
                                'id_class_subject' => $csModel->id_class_subject,
                                'hari'             => strtoupper($slot['hari']),
                                'jam_ke'           => (int) $slot['jam_ke'],
                            ],
                            [
                                'id_guru'          => $gModel ? $gModel->id_guru : null,
                                'is_fallback'      => $slot['is_fallback'] ?? false,
                                'original_guru_id' => $gOrigModel ? $gOrigModel->id_guru : null,
                                'source'           => 'SITAB',
                            ]
                        );

                        // Jika SITAB menugaskan guru lewat solver di timetable (tanpa kode_guru_mutlak di class_subjects),
                        // otomatis isi id_guru_mutlak & relasi M2M teacher_subjects agar Mode Sederhana & Penugasan Guru 100% lengkap.
                        if ($gModel) {
                            if (empty($csModel->id_guru_mutlak)) {
                                $csModel->update(['id_guru_mutlak' => $gModel->id_guru]);
                            }
                            TeacherSubject::firstOrCreate(
                                [
                                    'id_guru'  => $gModel->id_guru,
                                    'id_mapel' => $sModel->id_mapel,
                                ],
                                [
                                    'source' => 'SITAB',
                                ]
                            );
                        }

                        $summary['timetable_synced']++;
                    }
                }
            }

            $setting->update([
                'last_sitab_sync_at' => now(),
                'last_sitab_sync_summary' => $summary,
            ]);
        });

        return $summary;
    }
}
