<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Assignment extends Model
{
    use HasFactory;

    protected $table = 'assignments';
    protected $primaryKey = 'id_tugas';
    protected $guarded = [];

    protected $casts = [
        'deadline' => 'datetime',
        'allowed_ext' => 'array',
        'max_file_mb' => 'integer',
        'urutan_tp' => 'integer',
        'wajib_urut' => 'boolean',
        'wajib_tuntas_kkm' => 'boolean',
        'has_deadline' => 'boolean',
        'allow_late_submit' => 'boolean',
        'is_cross_tp' => 'boolean',
    ];

    public function tp()
    {
        return $this->belongsTo(LearningObjective::class, 'id_tp', 'id_tp');
    }

    public function slot()
    {
        return $this->belongsTo(TpAssessmentSlot::class, 'id_slot', 'id_slot');
    }

    public function mappedTps()
    {
        return $this->belongsToMany(LearningObjective::class, 'assignment_tp_mappings', 'id_tugas', 'id_tp');
    }

    public function dispensations()
    {
        return $this->hasMany(AssignmentUnlockDispensation::class, 'id_tugas', 'id_tugas');
    }

    public function histories()
    {
        return $this->hasMany(AssignmentSubmissionHistory::class, 'id_tugas', 'id_tugas')->orderByDesc('id');
    }

    public function kbmSession()
    {
        return $this->belongsTo(KbmSession::class, 'id_kbm_session', 'id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class, 'id_mapel', 'id_mapel');
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'id_guru', 'id_guru');
    }

    public function submissions()
    {
        return $this->hasMany(AssignmentSubmission::class, 'id_tugas', 'id_tugas');
    }

    public function scopeAktif($query)
    {
        return $query->where('status', 'AKTIF')->where('deadline', '>=', now());
    }

    public function scopeForClassAndSubject($query, $kelasId, $mapelId)
    {
        return $query->where('id_kelas', $kelasId)->where('id_mapel', $mapelId);
    }

    public function getSubmissionStatsAttribute()
    {
        $total = $this->clas->students()->count();
        $submitted = $this->submissions()->count();
        $graded = $this->submissions()->where('status', 'DINILAI')->count();
        $avgNilai = $this->submissions()->where('status', 'DINILAI')->avg('nilai');

        return [
            'total_siswa' => $total,
            'sudah_kumpul' => $submitted,
            'belum_kumpul' => $total - $submitted,
            'sudah_dinilai' => $graded,
            'persentase_kumpul' => $total > 0 ? round(($submitted / $total) * 100, 1) : 0,
            'rata_rata_nilai' => $avgNilai ? round($avgNilai, 1) : null,
        ];
    }
}