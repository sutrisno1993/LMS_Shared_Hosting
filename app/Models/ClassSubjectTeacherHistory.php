<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClassSubjectTeacherHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'id_class_subject',
        'id_guru_lama',
        'id_guru_baru',
        'tanggal_efektif',
        'alasan',
        'handover_cp_tp',
        'recorded_by',
    ];

    protected $casts = [
        'tanggal_efektif' => 'date',
        'handover_cp_tp' => 'boolean',
    ];
}
