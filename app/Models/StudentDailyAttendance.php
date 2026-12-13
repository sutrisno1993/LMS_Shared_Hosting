<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentDailyAttendance extends Model
{
    protected $table = 'student_daily_attendances';

    protected $fillable = [
        'id_siswa',
        'id_kelas',
        'tanggal',
        'status',
        'is_terlambat',
        'waktu_datang',
        'keterangan',
        'recorded_by_role',
        'recorded_by_user_id',
        'is_locked_walas',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'is_terlambat' => 'boolean',
        'is_locked_walas' => 'boolean',
    ];

    public function setTanggalAttribute($value): void
    {
        $this->attributes['tanggal'] = $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : ($value ? substr((string) $value, 0, 10) : null);
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa')->withoutGlobalScope('active');
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }
}
