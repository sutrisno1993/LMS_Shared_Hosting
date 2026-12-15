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
    ];

    public function activeCurriculum()
    {
        return $this->belongsTo(CurriculumProfile::class, 'active_curriculum_id');
    }

    public function isGlobalCpTpOpen(): bool
    {
        if (! (bool) ($this->allow_global_cp_tp_edit ?? false)) {
            return false;
        }

        $today = now()->toDateString();
        if ($this->global_cp_tp_start_date && $today < $this->global_cp_tp_start_date->format('Y-m-d')) {
            return false;
        }
        if ($this->global_cp_tp_deadline && $today > $this->global_cp_tp_deadline->format('Y-m-d')) {
            return false;
        }

        return true;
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
