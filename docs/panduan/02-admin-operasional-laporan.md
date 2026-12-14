# 02. Panduan Admin: Operasional Harian, Kuesioner, & Laporan

---

## 1. Dashboard Admin (`/admin/dashboard`)
Saat login, perhatikan kartu-kartu pantauan utama:
- **Panduan Urutan Pengisian Data Master (Step 1–6):** Menunjukkan kelengkapan data master.
- **Notifikasi Izin/Sakit Guru Menunggu ACC:** Klik **Tinjau ACC →** jika ada guru yang mengajukan izin/sakit.
- **Notifikasi Kuesioner Aktif:** Menampilkan kuesioner yang sedang berjalan.
- **Audit Absensi Harian Kelas:** Menampilkan jumlah kelas yang belum mengisi absensi harian hari ini.

---

## 2. Persetujuan Sakit / Izin Guru (`/admin/izin-guru`)
1. Buka **Operasional Sekolah → Izin & Sakit Guru**.
2. Filter status `PENDING`, lalu klik **Lihat Bukti** untuk memeriksa foto surat dokter/keterangan.
3. Klik **✓ ACC** atau **✕ Tolak**.
   - Jika **di-ACC**, kehadiran harian guru otomatis tercatat `SAKIT`/`IZIN`, dan sesi KBM guru pada tanggal tersebut yang masih `ALPA`/`PENDING` otomatis diubah menjadi `DISPENSASI` (tidak dihitung Alfa).

---

## 3. Kuesioner Kinerja (`/admin/kuesioner`)
1. Buat kuesioner baru dan pilih tipenya:
   - **`GURU_MAPEL`:** Dinilai oleh siswa yang diajar (Struktural Level 1 otomatis dikecualikan).
   - **`WALI_KELAS`:** Dinilai oleh **Murid** (via akun siswa) dan **Orang Tua / Wali Murid** (via link publik per kelas).
   - **`REKAN_SEJAWAT`:** 1 guru menilai maksimal **3 rekan** di kelompok yang sama (Struktural Lv.2 ↔ Struktural Lv.2, Honorer ↔ Honorer, Reguler ↔ Reguler).
2. Aktifkan kuesioner dengan tombol toggle, lalu klik **Lihat Laporan** (`/admin/kuesioner/{id}/report`):
   - Khusus `WALI_KELAS`, salin/bagikan **Link Penilaian Wali Murid per Kelas** ke grup WA orang tua.
   - Lihat rekap rating (termasuk breakdown **Skor Murid vs Skor Orang Tua**), baca komentar, dan klik **📥 Export Excel** di pojok kanan atas untuk mengunduh laporan lengkap.

---

## 4. Audit Absensi Kelewat (`/admin/laporan-kehadiran?tab=KELEWAT`)
1. Buka **Laporan → Laporan Kehadiran Siswa**, lalu pilih tab **4. Audit Absensi Kelewat**.
2. **Panel Live Hari Ini:** Menampilkan kelas yang belum mengisi absensi harian hari ini (Senin–Jumat, otomatis mengecualikan hari libur di menu Event & Libur).
3. **Panel Rekap Bulanan:** Menampilkan tingkat kepatuhan per kelas, daftar tanggal yang terlewat, status akses susulan siswa, serta tombol **💬 WA Walas** untuk mengirim pengingat beserta daftar tanggal kelewat.

---

## 5. Monitoring Pembelajaran & Nilai (`/admin/monitoring-pembelajaran`)
- Halaman ini bersifat **Baca-Saja (Read-Only)** untuk menjaga integritas nilai guru.
- Pantau kelengkapan perangkat **CP–TP**, progres pengumpulan siswa, progres penilaian guru, dan capaian KKTP. Gunakan **Ekspor CSV/Excel** sesuai filter bila diperlukan.
- *(Pastikan kewenangan `Monitoring Kurikulum` pada akun admin sudah dicentang di menu Kebijakan Nilai & Rapor jika bukan Super Admin.)*

---

## 6. Laporan Performa & Minggu Efektif (`/admin/laporan-performa`)
- Sistem menghitung **Minggu Efektif** secara otomatis berdasarkan rentang tanggal semester dikurangi hari libur penuh pada `events` (dan mendukung batas tanggal selesai KBM khusus **Tingkat XII Semester Genap**).
- Bandingkan Target JP vs Realisasi JP seluruh guru dan ekspor ke Excel.

---

## 7. Ekspor Rapor & Download Leger STS/SAS (`/admin/rapor`)
1. Pilih **Kelas** dan periode (**STS** atau **SAS**).
2. Tabel menampilkan nilai akhir seluruh siswa × seluruh mata pelajaran di kelas tersebut (kolom otomatis memakai **Nama Resmi Rapor**).
3. Klik **📥 Download Leger (Excel)** untuk mengunduh file leger siap cetak/arsip.
