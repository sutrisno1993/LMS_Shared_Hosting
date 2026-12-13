<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DataSyncLog extends Model
{
    protected $table = 'data_sync_logs';

    protected $fillable = [
        'channel',
        'mode',
        'status',
        'teachers_count',
        'classes_count',
        'subjects_count',
        'allocations_count',
        'timetables_count',
        'ip_address',
        'notes',
    ];
}
