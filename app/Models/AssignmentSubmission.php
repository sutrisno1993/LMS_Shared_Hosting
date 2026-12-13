<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssignmentSubmission extends Model
{
    use HasFactory;

    protected $table = 'assignment_submissions';
    protected $primaryKey = 'id_pengumpulan';
    protected $guarded = [];

    protected $casts = [
        'submitted_at' => 'datetime',
        'first_submitted_at' => 'datetime',
        'graded_at' => 'datetime',
        'nilai' => 'integer',
        'nilai_awal' => 'integer',
        'nilai_remedial' => 'integer',
        'attempt_number' => 'integer',
        'is_late' => 'boolean',
        'is_remedial' => 'boolean',
        'file_size' => 'integer',
    ];

    public function tpScores()
    {
        return $this->hasMany(SubmissionTpScore::class, 'id_pengumpulan', 'id_pengumpulan');
    }

    public function histories()
    {
        return $this->hasMany(AssignmentSubmissionHistory::class, 'id_pengumpulan', 'id_pengumpulan')->orderByDesc('id');
    }

    public function assignment()
    {
        return $this->belongsTo(Assignment::class, 'id_tugas', 'id_tugas');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa');
    }

    public function grader()
    {
        return $this->belongsTo(Teacher::class, 'graded_by', 'id_guru');
    }

    public function getFileExtensionAttribute()
    {
        return strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION));
    }

    public function isImage()
    {
        return in_array($this->file_extension, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
    }

    public function isPdf()
    {
        return $this->file_extension === 'pdf';
    }

    public function getFileIconAttribute()
    {
        return match ($this->file_extension) {
            'pdf' => '📄',
            'doc', 'docx' => '📝',
            'xls', 'xlsx' => '📊',
            'zip', 'rar' => '📦',
            'jpg', 'jpeg', 'png', 'gif', 'webp' => '🖼️',
            default => '📎',
        };
    }
}