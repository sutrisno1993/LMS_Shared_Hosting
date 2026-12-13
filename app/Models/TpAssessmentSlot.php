<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TpAssessmentSlot extends Model
{
    use HasFactory;

    protected $table = 'tp_assessment_slots';
    protected $primaryKey = 'id_slot';
    protected $guarded = [];

    protected $casts = [
        'urutan' => 'integer',
        'wajib_urut' => 'boolean',
        'max_file_mb' => 'integer',
        'allowed_ext' => 'array',
    ];

    public function tp()
    {
        return $this->belongsTo(LearningObjective::class, 'id_tp', 'id_tp');
    }

    public function assignments()
    {
        return $this->hasMany(Assignment::class, 'id_slot', 'id_slot');
    }
}
