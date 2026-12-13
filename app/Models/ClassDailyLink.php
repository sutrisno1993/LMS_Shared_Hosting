<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ClassDailyLink extends Model
{
    protected $table = 'class_daily_links';

    protected $fillable = [
        'id_kelas',
        'tanggal',
        'share_token',
        'foto_kegiatan_pagi',
        'catatan_pagi',
        'created_by_user_id',
        'is_active',
        'show_ranking',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'foto_kegiatan_pagi' => 'array',
        'is_active' => 'boolean',
        'show_ranking' => 'boolean',
    ];

    public function setTanggalAttribute($value): void
    {
        $this->attributes['tanggal'] = $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : ($value ? substr((string) $value, 0, 10) : null);
    }

    public function clas()
    {
        return $this->belongsTo(Clas::class, 'id_kelas', 'id_kelas');
    }

    public static function generateToken(): string
    {
        do {
            $token = Str::random(32);
        } while (static::where('share_token', $token)->exists());

        return $token;
    }

    public static function getOrCreateForDate(int $idKelas, string $tanggal, ?int $userId = null): self
    {
        $existing = static::where('id_kelas', $idKelas)
            ->where('tanggal', $tanggal)
            ->first();

        if ($existing) {
            return $existing;
        }

        // Ikuti preferensi show_ranking terakhir dari kelas tersebut bila sudah pernah diatur Wali Kelas
        $lastLink = static::where('id_kelas', $idKelas)->orderByDesc('tanggal')->first();

        return static::create([
            'id_kelas' => $idKelas,
            'tanggal' => $tanggal,
            'share_token' => static::generateToken(),
            'foto_kegiatan_pagi' => [],
            'catatan_pagi' => null,
            'created_by_user_id' => $userId,
            'is_active' => true,
            'show_ranking' => $lastLink ? (bool) $lastLink->show_ranking : true,
        ]);
    }
}
