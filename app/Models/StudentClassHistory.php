<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentClassHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'id_siswa',
        'id_kelas',
        'nama_kelas_snapshot',
        'academic_year',
        'status',
        'catatan',
        'recorded_by',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa')->withoutGlobalScope('active');
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }
}
