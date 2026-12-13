<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Layanan penyimpanan media modular (Mendukung R2 / S3 maupun Lokal 'public').
 * Cukup ubah MEDIA_STORAGE_DISK=r2 atau MEDIA_STORAGE_DISK=public di .env.
 * Jika R2 gagal/error saat upload, otomatis fallback ke disk lokal 'public' agar proses upload tidak terhenti.
 */
class MediaStorageService
{
    public static function activeDisk(): string
    {
        $disk = (string) env('MEDIA_STORAGE_DISK', config('filesystems.default', 'public'));
        return $disk === 'local' ? 'public' : $disk;
    }

    /**
     * Simpan UploadedFile ke disk aktif (dengan fallback otomatis ke 'public' jika disk remote error).
     * Mengembalikan URL publik yang siap disimpan ke database.
     */
    public static function storeUploadedFile(UploadedFile $file, string $directory): string
    {
        $disk = self::activeDisk();

        if ($disk === 'r2' && self::isR2Configured()) {
            try {
                $path = $file->store($directory, 'r2');
                if ($path) {
                    return Storage::disk('r2')->url($path);
                }
            } catch (\Throwable $e) {
                Log::warning("Upload ke R2 gagal, fallback ke penyimpanan lokal: " . $e->getMessage());
            }
        }

        $localPath = $file->store($directory, 'public');
        return '/storage/' . ltrim($localPath, '/');
    }

    /**
     * Simpan konten mentah (misal hasil decode base64) ke disk aktif dengan fallback otomatis ke lokal.
     */
    public static function storeRaw(string $contents, string $directory, string $extension = 'jpg'): string
    {
        $disk = self::activeDisk();
        $filename = trim($directory, '/') . '/' . Str::uuid() . '.' . ltrim($extension, '.');

        if ($disk === 'r2' && self::isR2Configured()) {
            try {
                if (Storage::disk('r2')->put($filename, $contents, 'public')) {
                    return Storage::disk('r2')->url($filename);
                }
            } catch (\Throwable $e) {
                Log::warning("Put ke R2 gagal, fallback ke penyimpanan lokal: " . $e->getMessage());
            }
        }

        Storage::disk('public')->put($filename, $contents);
        return '/storage/' . $filename;
    }

    protected static function isR2Configured(): bool
    {
        return !empty(config('filesystems.disks.r2.key'))
            && !empty(config('filesystems.disks.r2.secret'))
            && !empty(config('filesystems.disks.r2.bucket'))
            && !empty(config('filesystems.disks.r2.endpoint'));
    }
}
