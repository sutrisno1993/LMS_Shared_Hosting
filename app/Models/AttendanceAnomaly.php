<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceAnomaly extends Model
{
    protected $table = 'attendance_anomalies';

    protected $fillable = [
        'tanggal',
        'id_siswa',
        'id_kelas',
        'id_kbm_session',
        'id_mapel',
        'id_guru',
        'jenis_anomali',
        'status_sebelumnya',
        'deskripsi',
        'is_resolved',
        'resolved_note',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'is_resolved' => 'boolean',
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

    public function session()
    {
        return $this->belongsTo(KbmSession::class, 'id_kbm_session', 'id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class, 'id_mapel', 'id_mapel');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'id_guru', 'id_guru');
    }
}
