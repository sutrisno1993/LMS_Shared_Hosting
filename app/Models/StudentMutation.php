<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentMutation extends Model
{
    protected $table = 'student_mutations';

    protected $fillable = [
        'id_siswa',
        'tipe',
        'kategori',
        'tanggal_mutasi',
        'nama_kelas',
        'alasan',
        'sekolah_asal_tujuan',
        'nomor_surat',
        'file_surat',
        'dicatat_oleh',
    ];

    protected $casts = [
        'tanggal_mutasi' => 'date',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa')->withoutGlobalScope('active');
    }
}
