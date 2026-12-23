# Panduan Integrasi SI-Absensi → LMS (Jakarta & Bekasi)

Dokumen ini menjadi acuan langkah demi langkah untuk menyatukan data absensi dari **SI-Absensi** ke **LMS** dengan **LMS sebagai Master Data Utama**, dipisahkan per cabang (**Jakarta** dan **Bekasi**).

---

## 1. Pemisahan Cabang (Jakarta vs Bekasi)

Di LMS, Jakarta dan Bekasi memakai database terpisah. Karena itu proses export, matching siswa, dan integrasi API **wajib dijalankan terpisah per cabang** (tidak boleh dicampur):

| Cabang | Database LMS | Domain / Endpoint LMS | Konfigurasi Token |
|---|---|---|---|
| **Jakarta** | DB LMS Jakarta (`.env` Jakarta) | `https://jakarta.<domain-lms>/api/v1/...` | `SITAB_API_KEY` / `sitab_api_key` di `app_settings` Jakarta |
| **Bekasi** | DB LMS Bekasi (`lms_bekasi` / `.env` Bekasi) | `https://bekasi.<domain-lms>/api/v1/...` | `SITAB_API_KEY` / `sitab_api_key` di `app_settings` Bekasi |

---

## 2. Masalah Umum: Data Siswa & NIS/NISN Berbeda (Khususnya Bekasi)

Jika data siswa di SI-Absensi Bekasi NIS/NISN-nya masih acak atau belum selesai saat import dulu:
- **Jangan langsung import absensi mentah-mentah**, karena absen bisa salah masuk ke siswa lain atau gagal dicocokkan.
- **Sumber kebenaran siswa = LMS** (`tabel students`).

### Urutan Penyelesaian Sebelum Import Absensi:
1. **Export Master Siswa Resmi dari LMS** per cabang (`id_siswa`, `nis`, `nisn`, `nama_siswa`, `nama_kelas`, `status_siswa = AKTIF`).
2. **Cocokkan dengan data SI-Absensi** (lihat panduan pencocokan di `SI-Absensi/INTEGRASI_LMS.md`):
   - Cocokkan otomatis lewat `nisn` (jika ada), lalu fallback lewat `nama_siswa` + `nama_kelas`.
   - Siswa yang tidak cocok / ragu dicetak ke daftar selisih (CSV) untuk dicek manual.
   - Update `nisn` di SI-Absensi agar **100% sama dengan LMS**.
3. Setelah `nisn` bersih, baru lanjut ke import riwayat absensi.

---

## 3. Langkah Integrasi di Sisi LMS

### Langkah A — Siapkan Endpoint API di LMS
1. **Export Master untuk SI-Absensi (`GET /api/v1/master-attendance`)**
   - Dilindungi Bearer Token (`sitab_api_key`).
   - Mengembalikan daftar kelas aktif, guru aktif (`id_guru`, `nama_guru`, `no_wa`), dan siswa aktif (`id_siswa`, `nis`, `nisn`, `nama_siswa`, `nama_kelas`).
2. **Penerima Absensi Harian (`POST /api/v1/sync-attendance`)**
   - Dilindungi Bearer Token.
   - Menerima array `{ nisn, tanggal, status, keterangan, is_terlambat, waktu_datang, recorded_by_role }`.
   - Mencari `Student` berdasarkan `nisn` (atau `nis` sebagai cadangan), lalu `updateOrCreate` ke `student_daily_attendances`.
   - Mapping status: `H -> HADIR`, `S -> SAKIT`, `I -> IZIN`, `A -> ALPA`, `P -> IZIN` (keterangan `PKL`, atau status `PKL` sesuai kesepakatan).
   - Hormati kunci wali kelas (`is_locked_walas = true` tidak ditimpa kecuali ada flag `force`).

### Langkah B — Import Riwayat Absensi Lama (Sekali Jalan)
Jalankan terpisah untuk **Jakarta** dan **Bekasi** (backup DB terlebih dahulu):
1. Export SQL/CSV dari SI-Absensi cabang terkait (`siswa` + `absensi` + `keterlambatan_siswa`).
2. Jalankan command import di LMS dalam mode uji coba dulu (`--dry-run`) untuk melihat berapa baris yang cocok dan berapa siswa yang `nisn`-nya belum ketemu.
3. Setelah hasil `--dry-run` 100% bersih (atau siswa selisih sudah dibereskan), jalankan import asli ke DB cabang terkait.

---

## 4. Checklist Verifikasi per Cabang

Lakukan terpisah untuk **Jakarta** dan lalu **Bekasi**:
- [ ] Backup database LMS dan SI-Absensi sebelum mulai.
- [ ] Semua siswa aktif di SI-Absensi sudah punya `nisn` yang cocok dengan `students.nisn` di LMS.
- [ ] Hasil `--dry-run` import riwayat menunjukkan 0 error fatal.
- [ ] Test kirim 1 data absen dari SI-Absensi → cek di halaman Sesi KBM & Wali Kelas LMS bahwa status muncul benar.
- [ ] Test ubah/naik kelas di LMS → tarik master di SI-Absensi → kelas siswa di SI-Absensi ikut terupdate.
