<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CurriculumCp extends Model
{
    use HasFactory;

    protected $table = 'curriculum_cps';
    protected $primaryKey = 'id_cp';
    protected $guarded = [];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'id_guru', 'id_guru');
    }

    public function editorTeacher()
    {
        return $this->belongsTo(Teacher::class, 'updated_by', 'id_guru');
    }

    public function creatorUser()
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function editorUser()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id', 'id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class, 'id_mapel', 'id_mapel');
    }

    public function materials()
    {
        return $this->hasMany(CpMaterial::class, 'id_cp', 'id_cp')->orderBy('urutan')->orderBy('id_cp_material');
    }

    public function tps()
    {
        return $this->hasMany(LearningObjective::class, 'id_cp', 'id_cp')->orderBy('urutan')->orderBy('id_tp');
    }

    public function classTeachers()
    {
        return $this->hasMany(CpClassTeacher::class, 'id_cp', 'id_cp');
    }
}
