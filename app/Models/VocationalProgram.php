<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VocationalProgram extends Model
{
    protected $table = 'vocational_programs';

    protected $fillable = [
        'kode_jurusan',
        'bidang_keahlian',
        'program_keahlian',
        'konsentrasi_keahlian',
    ];
}
