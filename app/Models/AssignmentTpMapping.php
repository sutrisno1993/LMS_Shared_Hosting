<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentTpMapping extends Model
{
    protected $table = 'assignment_tp_mappings';
    protected $guarded = [];

    public function assignment()
    {
        return $this->belongsTo(Assignment::class, 'id_tugas', 'id_tugas');
    }

    public function tp()
    {
        return $this->belongsTo(LearningObjective::class, 'id_tp', 'id_tp');
    }
}
