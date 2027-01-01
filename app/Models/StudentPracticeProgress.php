<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentPracticeProgress extends Model
{
    protected $table = 'student_practice_progress';

    protected $guarded = [];

    protected $casts = [
        'last_skor' => 'float',
        'last_practiced_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa');
    }
}
