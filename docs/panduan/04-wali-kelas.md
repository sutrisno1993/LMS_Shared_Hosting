# 04. Panduan Wali Kelas

Menu khusus Wali Kelas tersedia di grup navigasi **Wali Kelas** (`/walikelas/...`).

---

## 1. Menunjuk Petugas Absen Kelas (`/walikelas/absen-harian`)
1. Buka menu **Absen Harian & Petugas Kelas**.
2. Pada kartu **Penunjukan Petugas Absen Kelas**, pilih maksimal **2 siswa aktif** di kelas Anda (misal Sekretaris & Ketua Kelas), lalu klik **💾 Simpan Petugas Absen**.
3. Hanya siswa yang ditunjuk ini yang dapat mengakses menu input absen harian di akun siswanya.

---

## 2. Koreksi Absensi Harian & Akses Susulan
- **Koreksi Status:** Jika orang tua mengirim surat Sakit/Izin lewat WA sementara petugas kelas terlanjur mencatat `ALPA`, ubah status siswa tersebut pada tabel dan isi keterangannya, lalu klik **💾 Simpan / Koreksi Absen Harian**. Catatan Wali Kelas otomatis terkunci agar tidak tertimpa oleh input siswa.
- **Daftar Tanggal Kelewat:** Jika ada tanggal efektif dalam 30 hari terakhir yang belum terisi, klik chip tanggalnya untuk langsung melengkapi absensi.
- **Toggle Akses Susulan Petugas:**
  - Secara default, Petugas Absen Siswa hanya bisa mengisi absensi **hari ini**.
  - Jika Anda ingin mengizinkan petugas kelas melengkapi tanggal yang kelewat, klik **🔓 Buka Akses Susulan Petugas**, lalu klik **🔒 Tutup Kembali** setelah selesai.

---

## 3. Link Dinamis Pantau Wali Murid
- Pada kartu **Link Dinamis Laporan Kelas**, Anda dapat menyalin tautan (`/pantau-kelas/{token}`), membagikannya ke grup WA Wali Murid, mengatur apakah **Peringkat Berjalan** ditampilkan, atau menekan **🔄 Reset Link** jika tautan perlu diacak ulang.

---

## 4. Menangani Notifikasi Anomali Bolos Sesi
- Jika seorang siswa tercatat **HADIR** pada absensi harian pagi (atau sesi awal), namun ditandai **ALPA** oleh guru pada sesi pelajaran berikutnya, sistem memunculkan peringatan merah di halaman Absen Harian Wali Kelas.
- Periksa siswa terkait, lalu klik **✓ Tandai Sudah Dicek** setelah ditindaklanjuti.

---

## 5. Monitoring Pembelajaran Kelas (`/walikelas/monitoring-pembelajaran`)
- Memantau progres materi, pengumpulan tugas, dan nilai seluruh siswa khusus untuk **kelas perwalian Anda** (Read-Only + Ekspor).
