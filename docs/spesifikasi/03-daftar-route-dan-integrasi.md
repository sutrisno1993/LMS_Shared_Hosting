# 03. Daftar Route Utama & Konfigurasi Integrasi

## 1. Route Publik (Tanpa Login)
- `GET /` — Halaman Portal (`Welcome.vue`)
- `GET /pantau-kelas/{token}` — Portal Live Wali Murid (Read-Only)
- `GET /evaluasi-walas/{token}/{id_kelas}` & `POST` — Form Evaluasi Wali Kelas oleh Orang Tua

## 2. Route Admin (`/admin/...`, Middleware: `auth`, `role:ADMIN`)
- **Utama & Master:** `/dashboard`, `/guru` (+ `/guru/import`), `/kelas`, `/mapel`, `/siswa`, `/wali-kelas`, `/users`
- **Kurikulum & Jadwal:** `/kurikulum-kelas` (+ `POST /kurikulum-kelas/handover`), `/kurikulum-setting` (+ `POST /kurikulum-setting/mode`), `/timetable`, `/jadwal-jp`, `/grade-config`, `/tahun-ajaran` (+ `/promotion-preview`, `/promotion-apply`), `/monitoring-pembelajaran`
- **Operasional:** `/piket`, `/events`, `/timeline`, `/kuesioner` (+ `/{id}/report`), `/izin-guru` (+ `/{id}/approve`, `/{id}/reject`), `/reset-requests`
- **Laporan:** `/laporan-performa`, `/jurnal`, `/monitoring-nilai`, `/rapor` (Leger STS/SAS), `/laporan-kehadiran` (`?tab=HARIAN|SESI|ANOMALI|KELEWAT`), `/laporan-kasus-siswa`

## 3. Route Guru & Wali Kelas (`auth`, `role:TEACHER`)
- **Guru (`/guru/...`):** `/dashboard`, `/sesi-kbm/{id}`, `/perangkat-pembelajaran`, `/nilai-akhir`, `/izin-sakit`, `/penilaian-sejawat`, `/tugas-piket`, `/riwayat-jurnal`, `/jadwal`
- **Wali Kelas (`/walikelas/...`):** `/dashboard`, `/absen-harian` (+ `/toggle-backfill`, `/reset-link`, `/link-setting`), `/petugas-absen`, `/monitoring-pembelajaran`, `/pembinaan`, `/tugas`

## 4. Route Siswa (`/siswa/...`, `auth`, `role:STUDENT`)
- `/dashboard`, `/absen-harian` (khusus Petugas Absen Kelas), `/scan-qr`, `/tugas`, `/nilai`, `/ujian-live`, `/kuesioner`, `/jadwal`, `/materi`

## 5. Variabel `.env` Penting
```env
APP_ENV=production
DB_DATABASE=smkmaret_bks_lms

# Storage Modular: 'public' (lokal) atau 'r2' (Cloudflare R2)
MEDIA_STORAGE_DISK=public
R2_ACCESS_KEY_ID=
R2_SECRET_ACCESS_KEY=
R2_DEFAULT_REGION=auto
R2_BUCKET=
R2_ENDPOINT=
R2_PUBLIC_URL=
```
