<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentPracticeSession extends Model
{
    protected $table = 'student_practice_sessions';

    protected $guarded = [];

    protected $casts = [
        'tanggal' => 'date',
        'skor' => 'float',
        'sprint_summary_json' => 'array',
        'finished_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa');
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }
}
