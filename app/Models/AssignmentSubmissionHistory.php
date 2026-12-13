<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentSubmissionHistory extends Model
{
    protected $table = 'assignment_submission_histories';
    protected $guarded = [];

    protected $casts = [
        'nilai_lama' => 'integer',
        'nilai_baru' => 'integer',
    ];

    public function submission()
    {
        return $this->belongsTo(AssignmentSubmission::class, 'id_pengumpulan', 'id_pengumpulan');
    }

    public function assignment()
    {
        return $this->belongsTo(Assignment::class, 'id_tugas', 'id_tugas');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa')->withoutGlobalScope('active');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id', 'id');
    }
}
