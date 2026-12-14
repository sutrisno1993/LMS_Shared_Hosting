<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Teacher extends Model
{
    protected $primaryKey = 'id_guru';
    protected $fillable = [
        'nama_guru', 'kode_guru', 'hari_tersedia',
        'shift_pagi', 'shift_siang', 'hari_tersedia_pagi',
        'hari_tersedia_siang', 'min_jp', 'max_jp',
        'allowed_jp_pagi', 'allowed_jp_siang', 'no_wa',
        'piket_pagi', 'piket_siang',
        'source', 'external_ref', 'is_active',
        'is_honorer', 'is_struktural', 'struktural_level', 'jabatan_struktural',
    ];

    protected $casts = [
        'hari_tersedia' => 'array',
        'hari_tersedia_pagi' => 'array',
        'hari_tersedia_siang' => 'array',
        'allowed_jp_pagi' => 'array',
        'allowed_jp_siang' => 'array',
        'shift_pagi' => 'boolean',
        'shift_siang' => 'boolean',
        'min_jp' => 'integer',
        'max_jp' => 'integer',
        'piket_pagi' => 'array',
        'piket_siang' => 'array',
        'is_active' => 'boolean',
        'is_honorer' => 'boolean',
        'is_struktural' => 'boolean',
        'struktural_level' => 'integer',
    ];

    protected static function booted()
    {
        static::creating(function ($teacher) {
            if ($teacher->hari_tersedia === null) {
                $teacher->hari_tersedia = ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'];
            }
            if (empty($teacher->kode_guru)) {
                $maxCode = (int) static::max('kode_guru');
                $teacher->kode_guru = max(100, $maxCode + 1);
            }
        });

        static::created(function ($teacher) {
            if ($teacher->no_wa) {
                $domain = AppSetting::current()->teacher_email_domain ?? 'guru.lms.com';
                $email = $teacher->no_wa . '@' . $domain;
                User::firstOrCreate(
                    ['id_guru' => $teacher->id_guru],
                    [
                        'name' => $teacher->nama_guru,
                        'email' => $email,
                        'password' => \Illuminate\Support\Facades\Hash::make('password123'),
                        'role' => 'TEACHER',
                    ]
                );
            }
        });
    }

    public function subjects()
    {
        return $this->belongsToMany(Subject::class, 'teacher_subjects', 'id_guru', 'id_mapel')
            ->withPivot('source')
            ->withTimestamps();
    }

    public function teacherSubjects()
    {
        return $this->hasMany(TeacherSubject::class, 'id_guru', 'id_guru');
    }

    public function classSubjects()
    {
        return $this->hasMany(ClassSubject::class, 'id_guru_mutlak', 'id_guru');
    }

    public function timetables()
    {
        return $this->hasMany(Timetable::class, 'id_guru', 'id_guru');
    }

    public function user()
    {
        return $this->hasOne(User::class, 'id_guru', 'id_guru');
    }

    public function waliKelas()
    {
        return $this->hasOne(Clas::class, 'id_guru_wali', 'id_guru');
    }

    public function assignments()
    {
        return $this->hasMany(Assignment::class, 'id_guru', 'id_guru');
    }

    public function gradedSubmissions()
    {
        return $this->hasMany(AssignmentSubmission::class, 'graded_by', 'id_guru');
    }
}
