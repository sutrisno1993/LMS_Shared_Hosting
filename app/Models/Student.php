<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use HasFactory;

    protected $table = 'students';
    protected $primaryKey = 'id_siswa';

    protected $guarded = [];

    protected $casts = [
        'tanggal_masuk' => 'date',
        'tanggal_keluar' => 'date',
        'is_petugas_absen' => 'boolean',
    ];

    protected static function booted()
    {
        // Secara default hanya siswa AKTIF yang muncul di daftar absen kelas, ujian, nilai berjalan, dan login
        static::addGlobalScope('active', function (Builder $builder) {
            $builder->where('students.status_siswa', 'AKTIF');
        });
    }

    public function user()
    {
        return $this->hasOne(User::class, 'id_siswa', 'id_siswa');
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }

    public function attendances()
    {
        return $this->hasMany(StudentAttendance::class, 'id_siswa', 'id_siswa');
    }

    public function classHistories()
    {
        return $this->hasMany(StudentClassHistory::class, 'id_siswa', 'id_siswa')->orderByDesc('academic_year')->orderByDesc('id');
    }

    public function disciplines()
    {
        return $this->hasMany(StudentDiscipline::class, 'id_siswa', 'id_siswa');
    }

    public function mutations()
    {
        return $this->hasMany(StudentMutation::class, 'id_siswa', 'id_siswa');
    }

    public function dailyAttendances()
    {
        return $this->hasMany(StudentDailyAttendance::class, 'id_siswa', 'id_siswa');
    }

    public function attendanceAnomalies()
    {
        return $this->hasMany(AttendanceAnomaly::class, 'id_siswa', 'id_siswa');
    }

    public function assignmentSubmissions()
    {
        return $this->hasMany(AssignmentSubmission::class, 'id_siswa', 'id_siswa');
    }
}
