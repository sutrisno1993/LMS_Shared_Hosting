<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    protected $table = 'app_settings';

    protected $fillable = [
        'branch_name',
        'operation_mode',
        'allow_global_cp_tp_edit',
        'guru_cp_edit_mode',
        'global_cp_tp_start_date',
        'global_cp_tp_deadline',
        'shared_cp_tp_token',
        'simple_mode',
        'require_student_qr_validation',
        'kelas_xii_end_date',
        'pts_input_start',
        'pts_input_end',
        'pas_input_start',
        'pas_input_end',
        'school_level',
        'academic_year',
        'active_semester',
        'default_kkm',
        'student_email_domain',
        'teacher_email_domain',
        'tingkat_options',
        'jurusan_options',
        'kategori_mapel_options',
        'shift_options',
        'active_curriculum_id',
        'default_sync_mode',
        'sitab_api_key',
        'last_sitab_sync_at',
        'last_sitab_sync_summary',
        'school_official_name',
        'school_sub_name',
        'school_address',
        'school_phone',
        'report_city',
        'principal_name',
        'principal_nip',
        'left_logo_path',
        'sts_issue_date',
        'sts_attendance_cutoff_date',
        'sas_issue_date',
        'sas_attendance_cutoff_date',
        'khs_score_source',
        'rapor_cp_mode',
    ];

    protected $hidden = [
        'sitab_api_key',
    ];

    protected $casts = [
        'allow_global_cp_tp_edit' => 'boolean',
        'global_cp_tp_start_date' => 'date:Y-m-d',
        'global_cp_tp_deadline' => 'date:Y-m-d',
        'simple_mode' => 'boolean',
        'require_student_qr_validation' => 'boolean',
        'default_kkm' => 'integer',
        'tingkat_options' => 'array',
        'jurusan_options' => 'array',
        'kategori_mapel_options' => 'array',
        'shift_options' => 'array',
        'last_sitab_sync_at' => 'datetime',
        'last_sitab_sync_summary' => 'array',
        'sts_issue_date' => 'date:Y-m-d',
        'sts_attendance_cutoff_date' => 'date:Y-m-d',
        'sas_issue_date' => 'date:Y-m-d',
        'sas_attendance_cutoff_date' => 'date:Y-m-d',
    ];

    public function activeCurriculum()
    {
        return $this->belongsTo(CurriculumProfile::class, 'active_curriculum_id');
    }

    public function resolveGuruCpEditMode(): string
    {
        $rawMode = strtoupper(trim((string) ($this->guru_cp_edit_mode ?? '')));
        if (!in_array($rawMode, ['LOCKED', 'OWN_ONLY', 'COLLABORATIVE'], true)) {
            $rawMode = (bool) ($this->allow_global_cp_tp_edit ?? false) ? 'COLLABORATIVE' : 'LOCKED';
        } elseif ($rawMode === 'LOCKED' && (bool) ($this->allow_global_cp_tp_edit ?? false)) {
            $rawMode = 'COLLABORATIVE';
        }

        if ($rawMode === 'LOCKED') {
            return 'LOCKED';
        }

        $today = now()->toDateString();
        if ($this->global_cp_tp_start_date && $today < $this->global_cp_tp_start_date->format('Y-m-d')) {
            return 'LOCKED';
        }
        if ($this->global_cp_tp_deadline && $today > $this->global_cp_tp_deadline->format('Y-m-d')) {
            return 'LOCKED';
        }

        return $rawMode;
    }

    public function canTeacherAddCp(): bool
    {
        return in_array($this->resolveGuruCpEditMode(), ['OWN_ONLY', 'COLLABORATIVE'], true);
    }

    public function isGlobalCpTpOpen(): bool
    {
        return $this->resolveGuruCpEditMode() === 'COLLABORATIVE';
    }

    public static function current(): self
    {
        $setting = static::with('activeCurriculum')->first();

        if (!$setting) {
            $setting = static::create([
                'branch_name' => 'LMS 11 Maret',
                'operation_mode' => 'SIMPLE',
                'simple_mode' => true,
                'school_level' => 'SMK',
                'academic_year' => '2026/2027',
                'active_semester' => 'GANJIL',
                'default_kkm' => 75,
                'student_email_domain' => 'smk11maret.sch.id',
                'teacher_email_domain' => 'guru.lms.com',
                'tingkat_options' => ['X', 'XI', 'XII'],
                'jurusan_options' => ['UMUM', 'TJKT', 'PPLG', 'AKL', 'MPLB'],
                'kategori_mapel_options' => ['Umum', 'Kejuruan', 'Muatan Lokal', 'Pilihan'],
                'shift_options' => ['PAGI', 'SIANG'],
                'default_sync_mode' => 'FULL_REPLACE',
            ]);
        }

        return $setting;
    }
}
