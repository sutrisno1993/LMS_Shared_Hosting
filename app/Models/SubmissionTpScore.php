<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubmissionTpScore extends Model
{
    protected $table = 'submission_tp_scores';
    protected $guarded = [];

    protected $casts = [
        'nilai' => 'float',
    ];

    public function submission()
    {
        return $this->belongsTo(AssignmentSubmission::class, 'id_pengumpulan', 'id_pengumpulan');
    }

    public function tp()
    {
        return $this->belongsTo(LearningObjective::class, 'id_tp', 'id_tp');
    }
}
