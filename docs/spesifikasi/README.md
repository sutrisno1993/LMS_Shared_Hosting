# Spesifikasi Lengkap Sistem — LMS SMK 11 Maret

Dokumen ini memuat spesifikasi teknis, arsitektur database, aturan bisnis, dan daftar endpoint lengkap untuk **LMS SMK 11 Maret** (mendukung cabang **Jakarta**, **Bekasi**, dan **Lokal**).

## Daftar Dokumen Spesifikasi
1. **[01. Arsitektur Database & Model](01-arsitektur-database-dan-model.md)**
   Struktur tabel inti, kolom kunci, relasi antar entitas, dan tabel riwayat.
2. **[02. Spesifikasi Fitur & Aturan Bisnis](02-spesifikasi-fitur-dan-aturan-bisnis.md)**
   Aturan operasional Mode Sederhana vs Pro, Kehadiran 2 Lapis, Penilaian Kurikulum Merdeka, Kuesioner & Peer Assessment, Minggu Efektif Otomatis, Hak Akses Granular, dan Storage Modular R2/Lokal.
3. **[03. Daftar Route & Konfigurasi Integrasi](03-daftar-route-dan-integrasi.md)**
   Daftar route per role (`Public`, `ADMIN`, `TEACHER`, `STUDENT`, `Wali Kelas`) dan variabel `.env`.

## Stack Teknologi
- **Backend:** Laravel 12 (PHP 8.2+), Inertia.js Server
- **Frontend:** Vue 3 (`<script setup>`), Tailwind CSS 4, Vite 7, SheetJS (`xlsx`)
- **Database:** MySQL / MariaDB (Production & Lokal), SQLite `:memory:` (Automated Testing)
- **Storage:** Modular (`MediaStorageService`: Cloudflare R2 via S3 driver atau Disk Lokal `public` dengan fallback otomatis)
- **Deteksi Cabang Otomatis (`HandleInertiaRequests`):**
  - `jkt.smk11maret.id` → `LMS SMK 11 Maret Jakarta` (`JKT`)
  - `bks.smk11maret.id` → `LMS SMK 11 Maret Bekasi` (`BKS`)
  - `localhost` / `127.0.0.1` / `APP_ENV=local` → `LMS SMK 11 Maret (Lokal)` (`LOCAL`)
