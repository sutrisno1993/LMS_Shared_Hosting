# 01. Panduan Admin: Setup Data Master & Pengaturan Awal

> **Penting:** Pengisian Data Master **tidak boleh acak urutan**. Ikuti **Step 1 sampai Step 6** secara berurutan agar relasi antara Mapel, Guru, Kelas, Siswa, dan Jadwal tidak bentrok atau kosong.

---

## Step 1 — Master Mapel & KKM (`/admin/mapel`)
1. Buka menu **Data Master → Master Mapel & KKM**.
2. Klik **+ Tambah Mapel**, lalu isi:
   - **Nama Mata Pelajaran:** Gunakan nama ringkas yang mudah dibaca di jadwal & KBM (contoh: `PKK`, `MTK`, `B.ING`).
   - **Nama Resmi Rapor (Opsional):** Isi nama lengkap resmi sesuai struktur kurikulum untuk dicetak pada Leger/Rapor (contoh: `Produk Kreatif dan Kewirausahaan`). Jika dikosongkan, rapor otomatis memakai Nama Mapel.
   - **Kategori, Tingkat, Jurusan, & KKM.**
3. Simpan.

---

## Step 2 — Master Guru (`/admin/guru`)
1. Buka menu **Data Master → Master Guru**.
2. Anda bisa menambah guru satu per satu atau lewat **Import Excel**.
3. **Pengaturan Penting pada Data Guru:**
   - **Nomor WhatsApp:** Digunakan sebagai identitas login guru.
   - **Shift & Hari Tersedia:** Centang `Shift Pagi` dan/atau `Shift Siang`, lalu pilih hari tersedia **secara terpisah** untuk Shift Pagi dan Shift Siang.
   - **Mata Pelajaran yang Diampu:** Centang semua mapel yang diajarkan guru tersebut (mendukung *many-to-many*).
   - **Status Kepegawaian & Jabatan:**
     - **Guru Honorer:** Centang jika berstatus honorer (memengaruhi kelompok Penilaian Rekan Sejawat).
     - **Guru Struktural:** Centang jika menjabat struktural, lalu pilih **Level**:
       - **Level 1 (Pimpinan Puncak, misal Kepala Sekolah):** Otomatis **tidak diikutkan** ke dalam kuesioner siswa maupun rekan sejawat.
       - **Level 2 (Waka / Kaprog):** Ikut dalam kuesioner sesuai kelompok Struktural.
     - **Jabatan Struktural:** Isi nama jabatan (misal `Waka Kurikulum`).

---

## Step 3 — Master Kelas & Wali Kelas (`/admin/kelas` & `/admin/wali-kelas`)
1. Buka **Data Master → Master Kelas**, tambahkan seluruh rombel aktif beserta **Tingkat** (`X`, `XI`, `XII`) dan **Shift Operasional** (`PAGI` / `SIANG`).
2. Buka **Data Master → Wali Kelas & CCTV**, tetapkan **Wali Kelas** untuk masing-masing kelas (serta URL CCTV jika tersedia).

---

## Step 4 — Alokasi Mengajar (`/admin/kurikulum-kelas`)
1. Buka **Kurikulum & Jadwal → Alokasi Mengajar & Kelas**.
2. Petakan **Guru → Mata Pelajaran → Kelas** beserta jumlah JP per minggu.
3. **Jika Terjadi Pergantian Guru di Tengah Semester:**
   - Gunakan fitur **Serah Terima Guru Pengampu** (`handover`): pilih guru baru, tanggal efektif, dan centang opsi **Serah-terimakan CP & TP** agar perangkat ajar, tugas, dan nilai siswa langsung dilanjutkan oleh guru pengganti.

---

## Step 5 — Data Siswa (`/admin/siswa`)
1. Buka **Data Master → Data Siswa**.
2. Tambah siswa atau gunakan **Import Excel** (kolom wajib: `NIS`, `NISN`, `Nama Siswa`, `Nama Kelas`).
3. **Mutasi / Keluar / Mengundurkan Diri:** Catat melalui menu aksi siswa beserta alasan dan dokumen/surat pindah/pengunduran diri agar rekap masuk-keluar bulanan tercatat rapi.

---

## Step 6 — Jadwal JP & Timetable (`/admin/jadwal-jp` & `/admin/timetable`)
1. **Jadwal Jam (JP) (`/admin/jadwal-jp`):**
   - Atur jam masuk & selesai per shift (`PAGI` / `SIANG`) dan per hari.
   - Untuk kegiatan non-pelajaran (misal **Senin Pagi Jam 1 = Upacara Bendera**, **Sabtu Siang Jam 7 = Penurunan Bendera Upacara**, atau **Istirahat**), set `is_kbm = Non-KBM` dan isi keterangannya.
2. **Penyusun Jadwal Pelajaran (`/admin/timetable`):**
   - Pilih kelas, lalu klik `+ Isi Jadwal` pada slot yang tersedia. Slot Non-KBM otomatis terkunci.
   - Perhatikan **2 Kartu Peringatan di atas tabel**:
     - **Jadwal Guru Bentrok:** Mendeteksi 1 guru mengajar lebih dari 1 kelas pada **shift, hari, dan jam ke- yang sama** (kelas Pagi dan Siang tidak dianggap bentrok).
     - **Slot Kosong Per Kelas:** Menampilkan kelas mana saja yang masih memiliki jam KBM kosong. Klik kelasnya untuk langsung mengisi.

---

## Pengaturan Tambahan Admin
- **Manajemen User & Hak Akses (`/admin/users`):** Buat akun staf/admin dan atur hak akses per bidang (**Tidak Ada**, **Read-Only**, atau **Read & Write**), atau centang **Full Access (Super Admin)**.
- **Mode & Kurikulum (`/admin/kurikulum-setting`):**
  - Pilih **Mode Sederhana** (guru bebas memilih kelas & mapel yang dipetakan tanpa terikat jam jadwal) atau **Mode Pro / Expert** (terikat jadwal).
  - Nyalakan/matikan **Wajib Scan QR Siswa untuk Validasi Guru Hadir di Kelas** sesuai kebutuhan sekolah.
- **Pergantian Tahun Ajaran (`/admin/tahun-ajaran`):**
  - Download template Excel `NIS` + `Kelas_Status`.
  - Isi kelas tujuan (contoh `XI TKJ 3`) atau `LULUS` / `TINGGAL`.
  - Upload untuk **Preview (Dry-Run)** terlebih dahulu, lalu klik **Terapkan**. Riwayat kelas lama otomatis tersimpan di `student_class_histories` sehingga *track record* nilai dan rapor tetap utuh.
