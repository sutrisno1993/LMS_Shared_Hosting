<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LearningObjective extends Model
{
    use HasFactory;

    protected $table = 'learning_objectives';
    protected $primaryKey = 'id_tp';

    protected $guarded = [];

    protected $casts = [
        'urutan' => 'integer',
        'batas_kktp' => 'integer',
        'target_penilaian_sumatif' => 'integer',
    ];

    public function cp()
    {
        return $this->belongsTo(CurriculumCp::class, 'id_cp', 'id_cp');
    }

    public function cpMaterials()
    {
        return $this->belongsToMany(CpMaterial::class, 'tp_materials', 'id_tp', 'id_cp_material');
    }

    public function slots()
    {
        return $this->hasMany(TpAssessmentSlot::class, 'id_tp', 'id_tp')->orderBy('urutan');
    }

    public function assignments()
    {
        return $this->hasMany(Assignment::class, 'id_tp', 'id_tp')->orderBy('urutan_tp')->orderBy('id_tugas');
    }

    public function crossTpAssignments()
    {
        return $this->belongsToMany(Assignment::class, 'assignment_tp_mappings', 'id_tp', 'id_tugas');
    }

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

    public function grades()
    {
        return $this->hasMany(StudentGrade::class, 'id_tp', 'id_tp');
    }

    public function classes()
    {
        return $this->belongsToMany(Clas::class, 'learning_objective_class', 'id_tp', 'id_kelas');
    }

    public function element()
    {
        return $this->belongsTo(LearningElement::class, 'id_element', 'id_element');
    }

    public function topics()
    {
        return $this->hasMany(LearningTopic::class, 'id_tp', 'id_tp');
    }

    public function atp()
    {
        return $this->belongsTo(Atp::class, 'id_atp', 'id_atp');
    }

    public function babs()
    {
        return $this->belongsToMany(Bab::class, 'bab_tp', 'id_tp', 'id_bab');
    }

    public function assessments()
    {
        return $this->belongsToMany(Assessment::class, 'assessment_tp', 'id_tp', 'id_assessment');
    }
}
