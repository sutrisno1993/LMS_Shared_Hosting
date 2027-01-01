<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    protected $primaryKey = 'id_mapel';
    protected $fillable = [
        'nama_mapel', 'nama_resmi_rapor', 'cp_fase_umum', 'grup_rapor_produktif', 'kategori_mapel',
        'kelompok_rapor', 'urutan_rapor', 'tingkat', 'jurusan', 'kkm',
        'source', 'external_ref', 'is_active',
    ];

    protected $casts = [
        'kkm' => 'integer',
        'urutan_rapor' => 'integer',
        'is_active' => 'boolean',
    ];

    public function teachers()
    {
        return $this->belongsToMany(Teacher::class, 'teacher_subjects', 'id_mapel', 'id_guru')
            ->withPivot('source')
            ->withTimestamps();
    }

    public function teacherSubjects()
    {
        return $this->hasMany(TeacherSubject::class, 'id_mapel', 'id_mapel');
    }

    public function classSubjects()
    {
        return $this->hasMany(ClassSubject::class, 'id_mapel', 'id_mapel');
    }

    public function getOfficialReportNameAttribute(): string
    {
        return $this->nama_resmi_rapor ?: $this->nama_mapel;
    }
}
