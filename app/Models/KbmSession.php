<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KbmSession extends Model
{
    use HasFactory;

    protected $table = 'kbm_sessions';

    protected $fillable = [
        'tanggal',
        'id_timetable',
        'id_kelas',
        'id_mapel',
        'jam_ke',
        'jumlah_jp',
        'mode_sesi',
        'id_guru_terjadwal',
        'id_guru_aktual',
        'status_sesi',
        'status_guru',
        'waktu_scan_masuk',
        'waktu_scan_keluar',
        'materi_log',
        'foto_selfie',
        'latitude',
        'longitude',
        'id_cp',
        'id_tp',
        'id_cp_material',
        'id_tugas_fokus',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'jumlah_jp' => 'integer',
        'waktu_scan_masuk' => 'datetime',
        'waktu_scan_keluar' => 'datetime',
    ];

    public function setTanggalAttribute($value): void
    {
        $this->attributes['tanggal'] = $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : ($value ? substr((string) $value, 0, 10) : null);
    }

    public function timetable()
    {
        return $this->belongsTo(Timetable::class, 'id_timetable', 'id_timetable');
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class, 'id_mapel', 'id_mapel');
    }

    public function guruTerjadwal()
    {
        return $this->belongsTo(Teacher::class, 'id_guru_terjadwal', 'id_guru');
    }

    public function guruAktual()
    {
        return $this->belongsTo(Teacher::class, 'id_guru_aktual', 'id_guru');
    }

    public function attendances()
    {
        return $this->hasMany(StudentAttendance::class, 'id_kbm_session');
    }

    public function assignments()
    {
        return $this->hasMany(Assignment::class, 'id_kbm_session', 'id');
    }

    public function cp()
    {
        return $this->belongsTo(CurriculumCp::class, 'id_cp', 'id_cp');
    }

    public function tp()
    {
        return $this->belongsTo(LearningObjective::class, 'id_tp', 'id_tp');
    }

    public function cpMaterial()
    {
        return $this->belongsTo(CpMaterial::class, 'id_cp_material', 'id_cp_material');
    }

    public function fokusTugas()
    {
        return $this->belongsTo(Assignment::class, 'id_tugas_fokus', 'id_tugas');
    }
}
