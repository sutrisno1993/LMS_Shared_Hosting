<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CpTpAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'cp_tp_audit_logs';

    protected $fillable = [
        'entity_type',
        'entity_id',
        'id_mapel',
        'kode_item',
        'action',
        'actor_user_id',
        'actor_guru_id',
        'actor_name',
        'actor_role',
        'before_summary',
        'after_summary',
        'created_at',
    ];

    protected $casts = [
        'before_summary' => 'array',
        'after_summary' => 'array',
        'created_at' => 'datetime',
    ];
}
