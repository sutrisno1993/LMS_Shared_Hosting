---
name: laravel-security-audit
description: >-
  Audits the LMS_Shared_Hosting Laravel 12 + Inertia/Vue app for security
  vulnerabilities (OWASP Top 10, IDOR, broken role/tenant isolation, mass
  assignment, SQL injection, XSS, file upload, secret leakage, vulnerable
  dependencies). Use when the user asks to "cek vulnerable", "audit keamanan",
  "security check", "pentest", or to review a module/controller/route for
  security issues.
---

# Laravel Security Audit (LMS)

## Konteks project
- Laravel 12, Inertia v3 + Vue 3, Sanctum (API mobile di `routes/api.php`).
- Role: admin, guru, siswa, wali kelas → `app/Http/Middleware/RoleMiddleware.php`.
- Multi-tenant per database → `app/Http/Middleware/TenantDatabaseMiddleware.php`
  (kebocoran data antar sekolah/tenant = severity CRITICAL).
- PHP: `C:\xampp\php\php.exe` (tidak ada di PATH). Gunakan path lengkap.

## Langkah

1. **Tentukan scope.** Seluruh app, atau modul tertentu (mis. SesiKBM, Nilai &
   Rapor, CP-TP, Absensi). Jika tidak disebut, mulai dari `routes/web.php` dan
   `routes/api.php`.

2. **Jalankan scanner otomatis** (pattern grep + dependency audit):
   ```powershell
   powershell -ExecutionPolicy Bypass -File .agents/skills/laravel-security-audit/scripts/scan.ps1
   ```
   Hasilnya adalah *kandidat*, bukan temuan final. Setiap hit wajib dibaca
   konteksnya sebelum dilaporkan.

3. **Review manual per route** memakai checklist di
   [references/checklist.md](references/checklist.md). Prioritas urutan:
   1. Tenant isolation & otorisasi (IDOR, role bypass)
   2. Injection (SQL raw, command, path traversal)
   3. Mass assignment & validasi input
   4. Upload file, XSS (`v-html`, `{!! !!}`)
   5. Konfigurasi & secret leakage

4. **Buktikan temuan** High/Critical dengan feature test PHPUnit di
   `tests/Feature/Security/<Nama>Test.php` (contoh: guru A mengakses nilai kelas
   guru B → harus 403/404). Jalankan:
   ```powershell
   C:\xampp\php\php.exe artisan test --filter=<Nama>Test
   ```
   Test yang *gagal* = vulnerability terkonfirmasi.

5. **Jangan perbaiki kode tanpa persetujuan user.** Laporkan dulu.

6. **Laporan** ke artifact `security_audit_<tanggal>.md` dengan format:

   | # | Severity | Lokasi (file:line) | Masalah | Bukti/Test | Rekomendasi fix |
   |---|---|---|---|---|---|

   Severity: CRITICAL (data antar tenant / akun lain bisa diambil-alih),
   HIGH (IDOR, privilege escalation, SQLi), MEDIUM (XSS, mass assignment
   terbatas), LOW (hardening/config).

## Validasi selesai
- Semua hit scanner sudah diklasifikasi (valid / false positive).
- Setiap temuan HIGH+ punya test yang mereproduksi.
- `artisan test` untuk suite lama tetap dijalankan agar baseline diketahui.
