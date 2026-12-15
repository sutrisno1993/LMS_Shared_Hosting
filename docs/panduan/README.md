# Panduan Penggunaan LMS SMK 11 Maret (Mode Sederhana & Mode Pro)

Dokumentasi operasional ini disusun per role sesuai pembaruan terbaru sistem (fokus pada **Mode Sederhana: Administrasi Pembelajaran & Asesmen Penilaian**, **CP Umum Fase → Elemen → TP**, **Multi-Guru Mapel Produktif**, dan **Link Pengisian Bersama**).

---

## Daftar Panduan

| No | File | Sasaran | Isi Utama |
|---|---|---|---|
| 1 | [01-admin-setup-master.md](01-admin-setup-master.md) | **Admin / Kurikulum** | Urutan wajib setup Data Master, Multi-Guru Produktif, Mode Sederhana, & Link Pengisian Bersama |
| 2 | [02-admin-operasional-laporan.md](02-admin-operasional-laporan.md) | **Admin / Kurikulum** | Timeline PTS/PAS, Monitoring CP–TP, Ekspor Leger Rapor (1 Nilai Produktif), & Kunci Rapor |
| 3 | [03-guru-mapel-piket.md](03-guru-mapel-piket.md) | **Guru Mata Pelajaran** | Pengisian Bersama, Perangkat (CP→Elemen→TP), Materi Personal, Sesi KBM, Tugas, & Nilai Rapor |
| 4 | [04-wali-kelas.md](04-wali-kelas.md) | **Wali Kelas** | Monitoring nilai kelas, petugas absen harian, jurnal kelas, & pembinaan siswa |
| 5 | [05-siswa-dan-wali-murid.md](05-siswa-dan-wali-murid.md) | **Siswa & Orang Tua** | Alur Belajar & Tugas berurutan, remedial, Nilai Saya, & Pantau Kelas Orang Tua |
| 6 | [06-panduan-cepat-share-wa.md](06-panduan-cepat-share-wa.md) | **Semua Role (Ringkas)** | Template pesan siap salin ke grup WhatsApp untuk pengisian bersama & KBM |
| 7 | [07-panduan-link-pengisian-bersama.md](07-panduan-link-pengisian-bersama.md) | **Admin & Guru (Acara Bersama)** | Panduan detail langkah demi langkah penggunaan Link Pengisian Bersama |

---

## Ringkasan Alur Besar Sistem

1. **Persiapan Master (Admin):** Tahun Ajaran/Semester → Data Guru (No. WA) → Data Kelas → Data Mapel (`1 Mapel Produktif/jurusan/tingkat` & `Mapel Umum/tingkat`) → Alokasi Mengajar (`multi-guru` untuk Produktif) → Data Siswa.
2. **Penyusunan Kerangka Global (Admin + Guru Bersama):**
   - Admin membuka **🔓 Penyusunan Global** di `/admin/kurikulum-setting` dan membagikan **🔗 Link Pengisian Bersama** (`/pengisian-bersama/{token}`).
   - Guru/Admin mengisi **1 CP Umum Fase → Elemen → TP** per mapel (atau impor Excel yang mendukung *merged cells*).
   - Setelah progres **100%**, Admin mengklik **🔒 Tutup & Kunci CP–TP**.
3. **Pelaksanaan KBM & Penilaian (Guru):**
   - Guru mengunggah **Materi Ajar personal**, membuat **Tugas/Ulangan berurutan** per TP, menjalankan sesi KBM (*Mulai Mengajar*), lalu menginput nilai **PTS** & **PAS**.
4. **Rapor & Leger (Wali Kelas & Admin):**
   - **Rapor Bayangan (STS):** `10% Absensi Sesi + 60% NH + 30% PTS`.
   - **Rapor Akhir (SAS):** `60% NH + 15% PTS + 25% PAS`.
