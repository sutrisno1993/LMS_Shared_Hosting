<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Clas extends Model
{
    protected $table = 'classes';
    protected $primaryKey = 'id_kelas';
    protected $fillable = [
        'nama_kelas', 'nama_resmi_rapor', 'shift_operasional', 'tingkat', 'jurusan',
        'id_guru_wali', 'cctv_type', 'cctv_url', 'cctv_verification_code',
        'source', 'external_ref', 'is_active', 'allow_student_backfill_attendance',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'allow_student_backfill_attendance' => 'boolean',
    ];

    public function waliKelas()
    {
        return $this->belongsTo(Teacher::class, 'id_guru_wali', 'id_guru');
    }

    public function students()
    {
        return $this->hasMany(Student::class, 'id_kelas', 'id_kelas');
    }

    public function siswa()
    {
        return $this->hasMany(Student::class, 'id_kelas', 'id_kelas');
    }

    public function classSubjects()
    {
        return $this->hasMany(ClassSubject::class, 'id_kelas', 'id_kelas');
    }

    public function getOfficialReportNameAttribute(): string
    {
        return $this->nama_resmi_rapor ?: $this->nama_kelas;
    }
}
