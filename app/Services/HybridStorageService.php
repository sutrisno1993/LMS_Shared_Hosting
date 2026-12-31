<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Dual-mode file storage service:
 * 1. Prioritizes Cloudflare R2 when configured and reachable.
 * 2. Automatically falls back to local `public` disk if R2 is unconfigured, times out, or fails.
 *
 * Stored path convention:
 * - R2 objects are prefixed with `r2:` (e.g. `r2:bekasi/tugas/12/file.jpg`).
 * - Local `public` objects remain unprefixed (e.g. `tugas/12/file.jpg`), 100% backward compatible.
 */
class HybridStorageService
{
    public const R2_PREFIX = 'r2:';

    public static function isR2Configured(): bool
    {
        return ! empty(config('filesystems.disks.r2.key'))
            && ! empty(config('filesystems.disks.r2.secret'))
            && ! empty(config('filesystems.disks.r2.bucket'))
            && ! empty(config('filesystems.disks.r2.endpoint'));
    }

    /**
     * Simpan UploadedFile ke R2 terlebih dahulu; jika gagal/tidak merespons, fallback ke disk `public`.
     */
    public static function storeUploadedFile(UploadedFile $file, string $directory): string
    {
        $cleanDir = trim($directory, '/');

        if (self::isR2Configured()) {
            try {
                $branch = strtolower(trim((string) (config('services.sitab.branch') ?: 'default')));
                $r2Dir = $branch . '/' . $cleanDir;
                $storedKey = $file->store($r2Dir, 'r2');
                if ($storedKey !== false && $storedKey !== '') {
                    return self::R2_PREFIX . ltrim($storedKey, '/');
                }
            } catch (\Throwable $e) {
                Log::warning('[HybridStorageService] Upload ke Cloudflare R2 gagal, fallback ke disk lokal: ' . $e->getMessage());
            }
        }

        return (string) $file->store($cleanDir, 'public');
    }

    /**
     * Dapatkan URL akses file (mendukung path `r2:` maupun path lokal `public`).
     */
    public static function url(?string $storedPath): ?string
    {
        if (empty($storedPath)) {
            return null;
        }

        if (str_starts_with($storedPath, self::R2_PREFIX)) {
            $key = substr($storedPath, strlen(self::R2_PREFIX));
            try {
                if (! empty(config('filesystems.disks.r2.url'))) {
                    return Storage::disk('r2')->url($key);
                }
                return Storage::disk('r2')->temporaryUrl($key, now()->addMinutes(30));
            } catch (\Throwable $e) {
                Log::warning('[HybridStorageService] Gagal membuat URL R2: ' . $e->getMessage());
                return null;
            }
        }

        return Storage::url($storedPath);
    }

    /**
     * Hapus file dari R2 atau disk lokal sesuai prefix.
     */
    public static function delete(?string $storedPath): void
    {
        if (empty($storedPath)) {
            return;
        }

        if (str_starts_with($storedPath, self::R2_PREFIX)) {
            $key = substr($storedPath, strlen(self::R2_PREFIX));
            try {
                Storage::disk('r2')->delete($key);
            } catch (\Throwable $e) {
                Log::warning('[HybridStorageService] Gagal menghapus objek R2: ' . $e->getMessage());
            }
            return;
        }

        if (Storage::disk('public')->exists($storedPath)) {
            Storage::disk('public')->delete($storedPath);
        }
    }
}
