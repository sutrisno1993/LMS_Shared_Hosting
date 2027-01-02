<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'password_changed_at',
        'role',
        'id_guru',
        'id_siswa',
        'can_monitor_curriculum',
        'monitoring_class_ids',
        'permissions',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'can_monitor_curriculum' => 'boolean',
            'monitoring_class_ids' => 'array',
            'permissions' => 'array',
        ];
    }

    public function canMonitorCurriculum(): bool
    {
        if ($this->role === 'STUDENT') {
            return false;
        }
        return (bool) $this->can_monitor_curriculum;
    }

    /**
     * Null = akses seluruh kelas aktif; array = dibatasi hanya pada ID kelas dalam daftar.
     */
    public function allowedMonitoringClassIds(): ?array
    {
        if (!$this->canMonitorCurriculum()) {
            return [];
        }
        if (is_array($this->monitoring_class_ids) && count($this->monitoring_class_ids) > 0) {
            return array_values(array_map('intval', $this->monitoring_class_ids));
        }
        return null;
    }

    /**
     * Cek hak akses granular per bidang (none, read, write).
     * Jika permissions null (Admin utama / legacy), dianggap full access (write).
     */
    public function canAccessModule(string $module, string $requiredLevel = 'read'): bool
    {
        if ($this->role !== 'ADMIN') {
            return false;
        }
        if ($this->permissions === null) {
            return true;
        }

        $granted = $this->permissions[$module] ?? 'none';
        if ($requiredLevel === 'write') {
            return $granted === 'write';
        }

        return in_array($granted, ['read', 'write'], true);
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'id_guru', 'id_guru');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'id_siswa', 'id_siswa');
    }
}
