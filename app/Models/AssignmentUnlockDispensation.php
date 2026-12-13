<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentUnlockDispensation extends Model
{
    protected $table = 'assignment_unlock_dispensations';
    protected $guarded = [];

    public function assignment()
    {
        return $this->belongsTo(Assignment::class, 'id_tugas', 'id_tugas');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa')->withoutGlobalScope('active');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'granted_by', 'id_guru');
    }
}
