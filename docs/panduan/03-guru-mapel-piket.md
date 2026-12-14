# 03. Panduan Guru Mapel & Guru Piket

---

## A. Alur Mengajar Guru Mapel

### 1. Memulai Sesi KBM (`/guru/dashboard`)
- **Mode Sederhana:** Pilih **Kelas** dan **Mata Pelajaran** yang Anda ampu pada hari itu, lalu klik **Masuk Kelas**.
- **Mode Pro / Expert:** Klik tombol **Mulai Mengajar** pada jadwal sesi hari ini.
  - Jika admin mengaktifkan **Wajib Scan QR Siswa**, sistem menampilkan QR Code untuk di-scan oleh siswa agar status guru menjadi `HADIR`.
  - Jika admin mematikan fitur Scan QR, sesi langsung **AKTIF** dan Anda otomatis tercatat **HADIR**.

### 2. Mengisi Presensi & Jurnal KBM
1. Di halaman **Sesi KBM Aktif**, pilih CP/TP/Materi atau Tugas Fokus yang sedang dibahas.
2. Periksa daftar kehadiran siswa (otomatis mewarisi status Absensi Harian pagi seperti Sakit/Izin/Terlambat). Ubah hanya siswa yang statusnya berbeda.
3. Isi **Ringkasan Materi / Catatan KBM**, lalu klik **💾 Simpan Presensi & Jurnal**.
   - **Auto-Fill Absen Harian:** Jika kelas belum mengisi absensi harian hari itu, sistem otomatis mengisikan absensi harian siswa berdasarkan presensi sesi Anda (tanpa menimpa catatan Piket/Wali Kelas jika sudah ada).
4. Jika kelas selesai, klik **Akhiri Sesi KBM (Selesai)** agar kunci navigasi samping terbuka kembali.

---

## B. Perangkat Pembelajaran & Penilaian (`/guru/perangkat-pembelajaran` & `/guru/nilai-akhir`)
1. **Susun CP, Materi, & TP:** Buat Capaian Pembelajaran (CP), unggah materi ajar, lalu buat Tujuan Pembelajaran (TP) beserta slot tugas/ulangannya.
2. **Tugas Berurutan & Deadline:** Tugas/Ulangan yang dipublikasikan akan muncul di dashboard siswa. Anda dapat memilih deadline: *Hari Ini*, *Tanggal Tertentu*, atau *Tanpa Batas*.
3. **Penilaian & Nilai Akhir (`/guru/nilai-akhir`):**
   - Nilai PTS dan PAS diinput manual oleh guru mapel (perhatikan banner peringatan jika di luar timeline pengisian dari Kurikulum).
   - Formasi otomatis: **Rapor Bayangan** (`10% Absensi Sesi + 60% NH + 30% PTS`) dan **Rapor Akhir** (`60% NH + 15% PTS + 25% PAS`).
   - Klik tombol **📥 Rapor Bayangan** atau **📥 Rapor Akhir** di pojok kanan atas untuk mengunduh format Excel resmi sekolah.

---

## C. Pengajuan Sakit / Izin Guru (`/guru/izin-sakit`)
1. Buka menu **Pengajuan Sakit / Izin**.
2. Pilih jenis (**Sakit** atau **Izin**), tentukan rentang tanggal, tulis alasan, dan **wajib unggah foto bukti** (surat dokter/keterangan).
3. Setelah dikirim (`PENDING`), tunggu persetujuan Admin Kurikulum. Jika disetujui, sesi KBM Anda yang terlewat pada tanggal tersebut otomatis berubah dari `ALPA` menjadi `DISPENSASI`.

---

## D. Penilaian Rekan Sejawat (`/guru/penilaian-sejawat`)
1. Saat periode kuesioner **Rekan Sejawat** dibuka oleh Admin, buka menu **Penilaian Rekan Sejawat**.
2. Anda akan melihat daftar rekan sejawat sesuai kelompok Anda (**Struktural Lv.2**, **Honorer**, atau **Reguler**).
3. Pilih dan nilai maksimal **3 rekan sejawat** (rating bintang 1–5 + komentar opsional).

---

## E. Tugas Guru Piket (`/guru/tugas-piket`)
- **Catat Siswa Terlambat:** Pilih siswa yang datang terlambat, isi alasan dan tindakan. Jika siswa tersebut sebelumnya ditandai **ALPA** di absensi harian kelas, sistem otomatis mengubahnya menjadi **HADIR (Terlambat)** dan mencatat jam datangnya.
- **Absensi Guru Harian:** Mencatat kehadiran guru di sekolah sesuai shift piket.
