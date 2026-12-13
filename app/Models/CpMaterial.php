<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CpMaterial extends Model
{
    use HasFactory;

    protected $table = 'cp_materials';
    protected $primaryKey = 'id_cp_material';
    protected $guarded = [];

    protected $casts = [
        'file_size' => 'integer',
        'urutan' => 'integer',
    ];

    public function cp()
    {
        return $this->belongsTo(CurriculumCp::class, 'id_cp', 'id_cp');
    }

    public function tps()
    {
        return $this->belongsToMany(LearningObjective::class, 'tp_materials', 'id_cp_material', 'id_tp');
    }
}
