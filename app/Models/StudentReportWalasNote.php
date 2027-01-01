<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentReportWalasNote extends Model
{
    protected $table = 'student_report_walas_notes';

    protected $fillable = [
        'id_siswa',
        'academic_year',
        'semester',
        'periode',
        'kelakuan',
        'kerajinan',
        'kerapihan',
        'catatan_walas',
        'prestasi_catatan',
        'ekstrakurikuler',
        'sakit_override',
        'izin_override',
        'alpa_override',
        'updated_by',
    ];

    protected $casts = [
        'ekstrakurikuler' => 'array',
        'sakit_override' => 'integer',
        'izin_override' => 'integer',
        'alpa_override' => 'integer',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa')->withoutGlobalScope('active');
    }
}
