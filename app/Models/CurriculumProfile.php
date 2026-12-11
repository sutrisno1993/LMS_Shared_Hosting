<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CurriculumProfile extends Model
{
    protected $table = 'curriculum_profiles';

    protected $fillable = [
        'code', 'name', 'description', 'terminology', 'semester_labels', 'is_active',
    ];

    protected $casts = [
        'terminology' => 'array',
        'semester_labels' => 'array',
        'is_active' => 'boolean',
    ];

    public static function defaultTerminology(): array
    {
        return [
            'curriculum_badge' => 'Kurikulum Merdeka',
            'elemen_label' => 'CP / Elemen',
            'atp_label' => 'ATP (Alur Tujuan Pembelajaran)',
            'tp_label' => 'TP (Tujuan Pembelajaran)',
            'bab_label' => 'Bab / Modul Ajar',
            'sub_materi_label' => 'Sub-Materi',
            'aktivitas_label' => 'Aktivitas Pembelajaran',
            'formatif_label' => 'Formatif',
            'sumatif_label' => 'Sumatif',
            'sts_label' => 'Sumatif Tengah Semester (STS)',
            'sas_label' => 'Sumatif Akhir Semester (SAS)',
            'sts_short' => 'STS',
            'sas_short' => 'SAS',
        ];
    }
}
