<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CpClassTeacher extends Model
{
    protected $table = 'cp_class_teachers';

    protected $guarded = [];

    protected $casts = [
        'id_cp' => 'integer',
        'id_kelas' => 'integer',
        'id_guru' => 'integer',
        'assigned_by_admin' => 'boolean',
    ];

    public function cp()
    {
        return $this->belongsTo(CurriculumCp::class, 'id_cp', 'id_cp');
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'id_guru', 'id_guru');
    }
}
