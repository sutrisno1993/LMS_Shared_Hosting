# IMPLEMENTATION PLAN: Integrasi SI-Absensi ↔ LMS (Jakarta & Bekasi)

> **Catatan untuk Agent (Antigravity Desktop):**  
> Dokumen ini adalah spesifikasi eksekusi lengkap untuk mengintegrasikan **SI-Absensi** (`C:\Users\sutrisnopc\Documents\SI-Absensi`, CodeIgniter 4) dengan **LMS_Shared_Hosting** (`C:\Users\sutrisnopc\Documents\LMS_Shared_Hosting`, Laravel 12).  
> **Aturan Kerja:** Kerjakan bertahap sesuai Fase 1–4. **Commit setiap fase** agar mudah di-rollback. Jangan ubah struktur tabel inti LMS yang sudah berjalan.

---

## 1. Arsitektur & Prinsip Utama

1. **Master Data Utama = LMS** (`students`, `classes`, `teachers`).  
   Kenaikan kelas, siswa baru, mutasi/keluar tetap dikelola di LMS.
2. **Input Absen Harian = SI-Absensi** (`absensi`, `keterlambatan_siswa`).  
   User tetap memakai UI SI-Absensi (Walas, PJ Kelas, Guru Piket) tanpa perubahan alur kerja.
3. **Komunikasi Data = API Bridge (Simpan Lokal Dulu → Push ke LMS):**
   - SI-Absensi **wajib menyimpan ke DB lokal dulu**, baru mengirim ke LMS (`timeout` 5 detik). Jika LMS sedang lambat/offline, absen di SI-Absensi tetap berhasil.
   - Setiap pengiriman dicatat statusnya (`SYNCED` / `FAILED`) agar yang gagal bisa dikirim ulang lewat tombol **"Kirim Ulang yang Gagal"**.
4. **Isolasi Cabang Ketat (Jakarta ≠ Bekasi):**
   - LMS Jakarta dan LMS Bekasi memakai database & domain/subdomain terpisah (`APP_KEY` & `SITAB_API_KEY` masing-masing).
   - Setiap proses import SQL, matching NIS/NISN, dan konfigurasi `.env` **wajib dijalankan terpisah** untuk Jakarta dan Bekasi.

---

## 2. Pemetaan Skema & Aturan Keamanan Data

| Aspek | SI-Absensi (CI4) | LMS (Laravel 12) | Aturan |
|---|---|---|---|
| **Identitas Siswa** | `siswa.nis` *(baru)* & `siswa.nisn` | `students.nis` (unique) & `students.nisn` (nullable, unique) | Cocokkan: `nis` → `nisn` → `nama_siswa + nama_kelas`. |
| **Master Siswa/Kelas** | `siswa`, `kelas`, `guru` | `students`, `classes`, `teachers` | **Wajib Upsert, dilarang `DELETE`** di SI-Absensi karena FK memakai `ON DELETE CASCADE` (bisa menghapus riwayat `absensi`). Siswa keluar cukup diubah `status = 'Nonaktif'`. |
| **Absensi Harian** | `absensi` (`H`, `S`, `I`, `A`, `P`) | `student_daily_attendances` (`HADIR`, `SAKIT`, `IZIN`, `ALPA`) | Mapping: `H→HADIR`, `S→SAKIT`, `I→IZIN`, `A→ALPA`, `P→IZIN` (keterangan `PKL`). |
| **Keterlambatan** | `keterlambatan_siswa` | `student_daily_attendances` (`is_terlambat`, `waktu_datang`) | Set `is_terlambat = true` & `waktu_datang` pada `(id_siswa, tanggal)`. |
| **Kunci Walas** | — | `is_locked_walas` | Jika `true`, push dari `PETUGAS_SISWA` tidak menimpa (kecuali `WALI_KELAS` / `force = true`). |

---

## 3. Rincian Fase Implementasi

### Fase 1 — Tambah Kolom `nis` & Log Sinkronisasi di `SI-Absensi`
- **Target Repo:** `SI-Absensi`
- **Tugas:**
  1. Buat migrasi CI4 di `app/Database/Migrations/` untuk menambah:
     - `siswa.nis` (`VARCHAR(20) NULL UNIQUE AFTER id`).
     - Tabel `lms_sync_logs` (`id`, `tanggal`, `tipe` (`ATTENDANCE`|`LATE`|`MASTER`), `payload_json`, `status` (`PENDING`|`SYNCED`|`FAILED`), `response_message`, `attempts`, `synced_at`, `created_at`, `updated_at`).
  2. Update `app/Models/SiswaModel.php` (`$allowedFields` tambah `'nis'`).
  3. Update form/import/tampilan siswa di `AdminController` & view terkait agar menampilkan/menerima `nis`.
- **Verifikasi:** Jalankan `php spark migrate` di lokal; pastikan CRUD siswa tanpa `nis` maupun dengan `nis` tetap berjalan.
- **Commit:** `feat(db): add nis column to siswa and lms_sync_logs table`

### Fase 2 — Endpoint API Penerima & Master di `LMS_Shared_Hosting`
- **Target Repo:** `LMS_Shared_Hosting`
- **Tugas:**
  1. Tambahkan route di `routes/api.php` (Bearer Token auth memakai pola `TimetableSyncController`: `config('services.sitab.key') ?: AppSetting::current()->sitab_api_key`, dicek dengan `hash_equals`):
     - `GET /api/v1/master-attendance`  
       Mengembalikan: `{ branch, database, classes: [...], teachers: [...], students: [...] }` (hanya `AKTIF`, termasuk `nis`, `nisn`, `nama_siswa`, `id_kelas`, `nama_kelas`).
     - `POST /api/v1/sync-attendance`  
       Payload JSON:
       ```json
       {
         "branch": "BEKASI",
         "records": [
           {
             "nis": "2425001",
             "nisn": "0081234567",
             "tanggal": "2026-12-29",
             "status": "H",
             "keterangan": null,
             "is_terlambat": false,
             "waktu_datang": null,
             "recorded_by_role": "WALI_KELAS"
           }
         ]
       }
       ```
       Logika:
       - Cari `Student` via `nis` dulu, lalu `nisn`.
       - `StudentDailyAttendance::updateOrCreate(['id_siswa' => ..., 'tanggal' => ...], [...])` (idempotent).
       - Hormati `is_locked_walas` jika `recorded_by_role === 'PETUGAS_SISWA'`.
       - Kembalikan ringkasan `{ synced, skipped_locked, unmatched: [...] }`.
  2. Buat feature test PHPUnit di `tests/Feature/Api/AttendanceSyncApiTest.php` (auth gagal 401, match by `nis`, match by `nisn`, idempotent update, hormati `is_locked_walas`).
- **Verifikasi:** `C:\xampp\php\php.exe artisan test --filter=AttendanceSyncApiTest` (semua hijau).
- **Commit:** `feat(api): add master-attendance and sync-attendance endpoints with tests`

### Fase 3 — Command Import SQL Lama & Cleanup NIS/NISN di `LMS_Shared_Hosting`
- **Target Repo:** `LMS_Shared_Hosting`
- **Tugas:**
  1. Tambahkan `/storage/app/imports/` ke `.gitignore`.
  2. Buat Artisan command `php artisan lms:import-siabsen {file} --dry-run` yang:
     - Membaca file SQL export SI-Absensi (`siabsen_jakarta.sql` / `siabsen_bekasi.sql`).
     - Mencocokkan siswa: `nis` → `nisn` → normalisasi `nama_siswa + nama_kelas`.
     - Menghasilkan laporan CSV selisih di `storage/app/imports/unmatched_<cabang>.csv` untuk siswa yang tidak ketemu.
     - Jika tanpa `--dry-run`, meng-import `absensi` & `keterlambatan_siswa` ke `student_daily_attendances` dalam `DB::transaction`.
- **Verifikasi:** Test command pada sample data / `--dry-run` dengan `siabsen_jakarta.sql` dan `siabsen_bekasi.sql`.
- **Commit:** `feat(cli): add lms:import-siabsen command with dry-run and mismatch report`

### Fase 4 — Client Pengirim & Tarik Master di `SI-Absensi`
- **Target Repo:** `SI-Absensi`
- **Tugas:**
  1. Tambah konfigurasi di `.env.production.example` & `app/Config/LmsSync.php`:
     `lms.enabled`, `lms.branch` (`JAKARTA`|`BEKASI`), `lms.baseUrl`, `lms.apiToken`, `lms.timeout = 5`.
  2. Buat `app/Libraries/LmsSyncService.php`:
     - `pushAttendance(string $tanggal, array $records, string $role)` → simpan log ke `lms_sync_logs`, kirim ke `POST /api/v1/sync-attendance`.
     - `pullMaster()` → ambil `GET /api/v1/master-attendance`, upsert `kelas`, `guru`, dan `siswa` (cocokkan `nis` → `nisn` → `nama_siswa + nama_kelas`; yang tidak ada di LMS aktif diubah `status = 'Nonaktif'`, **tidak dihapus**).
     - `retryFailed()` → kirim ulang baris `lms_sync_logs` berstatus `FAILED`.
  3. Panggil `pushAttendance()` setelah simpan berhasil di:
     - `WalasController::simpanAbsen`
     - `PjKelasController::simpan`
     - `PiketController::simpanSiswaTerlambat`
  4. Tambah menu/tombol di Admin SI-Absensi: **"Sinkron Master dari LMS"** dan **"Status & Kirim Ulang Sync LMS"**.
- **Verifikasi:**
  - Matikan LMS / pasang URL salah → pastikan simpan absen di SI-Absensi **tetap sukses** dan log tercatat `FAILED`.
  - Nyalakan LMS → klik Kirim Ulang → status berubah `SYNCED` dan data muncul di LMS `student_daily_attendances`.
- **Commit:** `feat(sync): add LMS master pull and outbox-backed attendance push`
