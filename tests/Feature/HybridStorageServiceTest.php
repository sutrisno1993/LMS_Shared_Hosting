<?php

namespace Tests\Feature;

use App\Services\HybridStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HybridStorageServiceTest extends TestCase
{
    public function test_falls_back_to_local_public_when_r2_is_not_configured(): void
    {
        Storage::fake('public');
        Config::set('filesystems.disks.r2.key', null);
        Config::set('filesystems.disks.r2.secret', null);
        Config::set('filesystems.disks.r2.bucket', null);
        Config::set('filesystems.disks.r2.endpoint', null);

        $file = UploadedFile::fake()->image('tugas1.jpg', 400, 400);
        $stored = HybridStorageService::storeUploadedFile($file, 'tugas/99');

        $this->assertStringStartsWith('tugas/99/', $stored);
        $this->assertFalse(str_starts_with($stored, HybridStorageService::R2_PREFIX));
        Storage::disk('public')->assertExists($stored);

        HybridStorageService::delete($stored);
        Storage::disk('public')->assertMissing($stored);
    }

    public function test_uses_r2_when_configured_and_falls_back_when_r2_fails(): void
    {
        Storage::fake('public');
        Storage::fake('r2');

        Config::set('services.sitab.branch', 'BEKASI');
        Config::set('filesystems.disks.r2.key', 'test-key');
        Config::set('filesystems.disks.r2.secret', 'test-secret');
        Config::set('filesystems.disks.r2.bucket', 'lms-smk11maret-media');
        Config::set('filesystems.disks.r2.endpoint', 'https://example.r2.cloudflarestorage.com');

        $file = UploadedFile::fake()->image('tugas2.jpg', 400, 400);
        $stored = HybridStorageService::storeUploadedFile($file, 'tugas/100');

        $this->assertStringStartsWith('r2:bekasi/tugas/100/', $stored);
        $key = substr($stored, strlen(HybridStorageService::R2_PREFIX));
        Storage::disk('r2')->assertExists($key);

        HybridStorageService::delete($stored);
        Storage::disk('r2')->assertMissing($key);
    }
}
