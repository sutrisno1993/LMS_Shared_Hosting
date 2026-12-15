# Restrukturisasi LMS Mode Sederhana: Fokus Administrasi Pembelajaran & Asesmen Penilaian

Dokumen ini merumuskan arsitektur dan alur kerja **LMS Mode Sederhana (`SIMPLE`)** agar berfokus penuh pada **Administrasi Pembelajaran** dan **Asesmen / Penilaian Kurikulum Merdeka**, tanpa membebani guru dengan ketatnya jadwal jam pelajaran.

---

## 1. Prinsip Dasar Mode Sederhana
1. **Bebas Jadwal, Terikat Pemetaan:** Guru cukup memilih **Kelas** dan **Mata Pelajaran** yang diampu (`class_subjects`), tanpa harus menunggu slot jam pelajaran tertentu.
2. **Tanpa Penalti Alfa Sesi Guru:** Guru tidak dihitung Alfa per sesi apabila tidak membuka kelas pada jam tertentu; rekap mengajar dihitung dari sesi KBM yang benar-benar berjalan.
3. **Fokus Utama:**
   - Kelengkapan **Administrasi Pembelajaran** (CP, Materi Ajar, TP, Jurnal KBM, Kehadiran 2 Lapis).
   - Ketertiban **Asesmen & Penilaian** (Formatif, Sumatif Tugas/UH Berurutan, STS/Rapor Bayangan, SAS/Rapor Akhir, Leger).

---

## 2. Pilar 1 — Administrasi Pembelajaran
1. **Arsitektur 2 Lapis Perangkat Pembelajaran (`Kerangka Global vs Materi/Tugas Personal`):**
   - **Lapis 1 — Kerangka Kurikulum Global (`CP Fase → Banyak Elemen → Banyak TP`):**
     - **1 CP Umum Fase** per mata pelajaran/fase (tampil ringkas sebagai header mapel), yang di dalamnya terdiri dari **banyak Elemen** (`Bilangan`, `Aljabar`, `Proses Bisnis`, `Perkembangan Teknologi`, dll.) beserta rumusan CP masing-masing elemen dan daftar **Tujuan Pembelajaran (TP)**.
     - Disusun berdasarkan **`id_mapel + academic_year + semester`** (menjadi standar baku bersama untuk seluruh guru pengampu mata pelajaran yang sama, misalnya seluruh guru Matematika).
     - **Kontrol Momen Khusus oleh Admin (`app_settings.allow_global_cp_tp_edit`):**
       - **Saat Momen DIBUKA:** Guru pengampu mapel (tim MGMP internal) dapat berkolaborasi mengisi dan menyusun CP Fase, Elemen, dan TP bersama-sama (termasuk via Import Excel).
       - **Saat Momen DITUTUP:** Kerangka CP Fase, Elemen, & TP otomatis **terkunci (Read-Only)** bagi guru agar standar kurikulum sekolah tetap konsisten (hanya Admin yang dapat membuka kembali jika ada revisi).
   - **Lapis 2 — Materi & Tugas Personal (Per Guru & Kelas saat KBM):**
     - Setiap guru otomatis mewarisi/melihat kerangka **CP Fase → Elemen → TP Global** yang sudah disusun.
     - **Materi Ajar (`cp_materials`)** dan **Tugas / Ulangan (`assignments` / `assessments`)** tetap dikelola secara **personal per guru & kelas**, sehingga setiap guru bebas menyesuaikan bahan ajar dan tugasnya masing-masing, baik dari menu Perangkat Pembelajaran maupun langsung saat **Sesi KBM Aktif**.
2. **Sesi KBM & Jurnal Mengajar:**
   - Guru membuka kelas → menautkan **CP / TP / Materi / Tugas Fokus** yang dibahas → mengisi ringkasan materi → menyimpan presensi.
   - **Auto-Fill Absensi Harian:** Jika kelas belum mengisi absensi harian hari itu, presensi sesi guru otomatis mengisi catatan harian siswa (`recorded_by_role = 'GURU'`) tanpa menimpa Piket/Wali Kelas.
3. **Kehadiran 2 Lapis & Audit:**
   - **Lapis 1 (Harian):** Diisi 1–2 Petugas Absen Kelas (wajib foto selfie kelas + share narasi WA rinci + 1 link dinamis `/pantau-kelas/{token}`).
   - **Lapis 2 (Per Sesi):** Diisi guru saat KBM; deteksi otomatis anomali bolos sesi jika hadir pagi namun Alfa di sesi berikutnya.
   - **Audit Kelewat:** Admin memantau kelas yang belum mengisi absen harian pada hari efektif (Senin–Jumat, non-libur `events`).

---

## 3. Pilar 2 — Asesmen & Penilaian
1. **Tugas & Ulangan Berurutan (*Sequential Locking*):**
   - Tugas/Ulangan dalam 1 TP dibuka berurutan (tugas berikutnya terbuka setelah tugas sebelumnya dikumpulkan, kecuali diberi dispensasi guru).
   - Mendukung **3 Preset Deadline**: *Hari Ini*, *Tanggal Tertentu*, atau *Tanpa Batas*.
2. **Pemisahan Formatif & Sumatif:**
   - **Formatif:** Sebagai umpan balik proses belajar (tidak langsung merusak nilai rapor jika diatur murni sumatif).
   - **Sumatif (NH):** Rata-rata nilai tugas/ulangan wajib per TP.
3. **Formasi Nilai Resmi Sekolah:**
   - **Mid Semester (Rapor Bayangan / PTS):** `(10% × Absensi Sesi) + (60% × NH) + (30% × PTS)`.
     *(Nilai Absensi Sesi: hanya `HADIR` = 100%; `SAKIT`/`IZIN`/`ALPA` = 0%.)*
   - **Akhir Semester (PAS / SAS):** `(60% × NH) + (15% × PTS) + (25% × PAS)`.
   - **Timeline Pengisian:** Kurikulum mengatur jadwal pengisian PTS & PAS (peringatan muncul jika di luar jadwal).
4. **Remedial & Penguncian Rapor:**
   - Kebijakan remedial mengikuti konfigurasi Kurikulum (`BATAS_KKTP`, `NILAI_TERAKHIR`, atau `RATA_RATA`).
   - Guru bebas mengedit nilai selama rapor belum **DIKUNCI** oleh Admin Kurikulum.
5. **Penggabungan 1 Nilai Rapor untuk Mata Pelajaran Produktif (Konsentrasi / Dasar Keahlian):**
   - Dalam Kurikulum Merdeka SMK, satu mata pelajaran produktif resmi di rapor (misalnya *Dasar-Dasar Program Keahlian* atau *Konsentrasi Keahlian*) terdiri dari beberapa **CP / Elemen** atau sub-mapel yang dapat diampu oleh **beberapa guru produktif berbeda**.
   - **Saat KBM & Penilaian:** Masing-masing guru produktif **mengisi materi, tugas, NH, PTS, dan PAS pada sub-mapel yang diampunya sendiri** (misal Pak Sutrisno mengisi sub-mapel *Bisnis TI* & *Teknologi Jaringan*; guru lain mengisi sub-mapel *Pemrograman* / *ASJ*).
   - **Saat Generate Rapor & Leger Akhir:** Sistem otomatis merata-ratakan nilai akhir seluruh sub-mapel yang tergabung dalam satu `grup_rapor_produktif` menjadi **1 Nilai Produktif** beserta deskripsi capaian kompetensinya secara utuh.
   - **Pengaman Teknis (`NULL` vs `0`):** Nilai sub-mapel atau komponen (PTS/PAS) yang belum diisi (`NULL`) **tidak boleh dihitung sebagai `0`** agar tidak menurunkan rata-rata grup secara diam-diam. Leger & Preview Rapor wajib menampilkan status kelengkapan sub-mapel (misal: *"2/3 sub-mapel lengkap"*), sehingga guru/wali kelas tahu jika masih ada guru sub-mapel yang belum menyelesaikan input nilai.
6. **Leger & Ekspor:**
   - Guru dapat mengunduh **Daftar Nilai Rapor Bayangan** dan **Rapor Akhir** (`.xlsx`).
   - Admin Kurikulum dapat mengunduh **Leger Nilai Akhir STS/SAS** per kelas dengan **Nama Resmi Rapor** (`nama_resmi_rapor`), termasuk nilai produktif yang sudah tergabung menjadi 1 nilai resmi.


---

## 4. Rencana Eksekusi Teknis (Langkah Implementasi)

### Langkah 1 — Perubahan Database (Migration)
1. **`app_settings`:**
   - `allow_global_cp_tp_edit` (`boolean`, default `false`) — kontrol momen penyusunan Kerangka CP–TP Global oleh Admin.
   - `global_cp_tp_deadline` (`date`, nullable) — batas tanggal opsional momen penyusunan.
2. **`curriculum_cps` & `learning_objectives`:**
   - `curriculum_cps.elemen` (`string(150)`, nullable) — nama Elemen di bawah CP Fase mapel (1 CP Fase dapat terdiri dari banyak Elemen).
   - `subjects.cp_fase_umum` (`text`, nullable) — rumusan CP Umum Fase per mata pelajaran (header di atas daftar Elemen).
   - `is_global` (`boolean`, default `true`) — menandai kerangka standar mapel yang dibaca bersama oleh seluruh guru pengampu `id_mapel`.
   - `updated_by` (`unsignedBigInteger`, nullable) — mencatat guru terakhir yang memperbarui.
3. **`cp_materials`:**
   - `id_guru` (`unsignedBigInteger`, nullable) — membedakan materi ajar personal milik masing-masing guru.
   - `id_kelas` (`unsignedBigInteger`, nullable) — opsional jika materi khusus kelas tertentu.
4. **`subjects`:**
   - `grup_rapor_produktif` (`string(150)`, nullable) — nama mata pelajaran induk gabungan di rapor/leger (misal `Dasar-Dasar TJKT` atau `Konsentrasi Keahlian TKJ`).

### Langkah 2 — Backend
1. **Kontrol Momen di Admin (`AdminCurriculumController`):**
   - Toggle `allow_global_cp_tp_edit` & `global_cp_tp_deadline` pada menu **Mode & Kurikulum**.
   - Ringkasan jumlah mapel yang sudah/belum memiliki CP–TP global.
2. **Perangkat Pembelajaran (`PerangkatPembelajaranController`):**
   - Query CP & TP berdasarkan `id_mapel + academic_year + semester` (shared untuk semua guru pengampu mapel tersebut).
   - Otorisasi edit CP & TP: diizinkan jika `allow_global_cp_tp_edit = true` (mencatat `updated_by`); jika `false`, kembalikan `403` untuk edit CP/TP, sementara tambah/hapus **Materi (`cp_materials`)** dan **Tugas/Ulangan** tetap aktif penuh.
   - Endpoint **Import Excel CP–TP** (`POST /guru/perangkat-pembelajaran/import-cp-tp`) untuk impor massal CP, TP, & Semester.
   - Filter materi (`cp_materials`) per `id_guru` yang login agar tetap personal.
3. **Penggabungan 1 Nilai Produktif (`AdminMasterController` & `AdminConfigController::rapor`):**
   - Simpan `grup_rapor_produktif` pada Master Mapel.
   - Saat generate Leger STS/SAS di `/admin/rapor`, gabungkan mapel yang memiliki `grup_rapor_produktif` sama menjadi **1 Nilai Produktif** (rata-rata nilai aktif sub-mapel terkait).

### Langkah 3 — Frontend (Vue)
1. **`Admin/KurikulumSetting.vue`:** Kartu toggle **🔓 Momen Penyusunan Kerangka CP–TP Global** + tanggal batas + ringkasan kelengkapan mapel.
2. **`Admin/Mapel.vue`:** Input **Grup Rapor Produktif (Opsional)** pada modal Tambah/Edit Mapel.
3. **`Guru/PerangkatPembelajaran.vue`:** Banner status momen penyusunan global, tombol **📥 Import Excel CP–TP** (aktif saat momen dibuka), dan penguncian tombol edit/hapus CP–TP saat momen ditutup (Materi & Tugas tetap aktif).

### Langkah 4 — Verifikasi & Build
1. Buat `tests/Feature/GlobalCpTpAndProduktifGradingTest.php` (uji shared CP–TP antar guru, lock/unlock toggle Admin, materi personal, & penggabungan 1 nilai produktif di Leger).
2. Jalankan `php artisan test` dan `npm.cmd run build`.


---

## 5. Penyederhanaan UI Guru Mode Sederhana (Tanpa Menghilangkan Fungsi)

1. **Penggabungan Menu Sidebar Guru (Ringkas & Kontekstual):**
   - **🏠 Mulai Mengajar (Dashboard):** Berisi pemilih Kelas & Mapel untuk masuk kelas, sekaligus akses cepat **Riwayat Jurnal Mengajar**.
   - **📚 Perangkat, Materi & Tugas:** Menggabungkan *Materi Pembelajaran* dan *Perangkat Pembelajaran* menjadi **1 pintu** (Tab Kerangka CP Fase/Elemen/TP Global + Tab Materi, Tugas & Nilai TP).
   - **📊 Nilai & Rapor:** Menggabungkan *Kelola Nilai & Rapor* dan *Rapor Preview* menjadi **1 halaman** (input PTS/PAS, Rapor Bayangan 10/60/30, Rapor Akhir 60/15/25, Download Excel, dan Ajukan Rapor).
   - **📝 Bank Soal & Ujian Live:** Tetap tersedia untuk CBT.
   - **Menu Kontekstual:** *Tugas Piket* hanya tampil bagi guru yang memiliki jadwal piket; *Penilaian Rekan Sejawat* & *Pengajuan Sakit/Izin* diakses ringkas lewat menu administrasi / banner Dashboard saat aktif.
2. **Alur 1–2–3 di Layar Sesi KBM Aktif:**
   - **Langkah 1:** Pilih Elemen/TP & isi catatan materi.
   - **Langkah 2:** Cek kehadiran siswa (default Hadir, ubah hanya S/I/A).
   - **Langkah 3:** Simpan Presensi & Akhiri Sesi (opsi *Tambah Tugas / Materi / Foto* tersedia sebagai tombol opsional agar layar utama tetap bersih).


---

## 6. Penyederhanaan UI Siswa & Aturan Belajar Bertahap (Anti Macet)

1. **Menu Utama Siswa yang Ringkas (1 Pintu Materi & Tugas):**
   - **🏠 Beranda:** Ringkasan tugas yang belum dikerjakan & informasi aktivitas kelas hari ini.
   - **📖 Materi & Tugas (1 Pintu):** Menggabungkan menu *Materi* dan *Tugas* menjadi satu alur belajar bertahap per Mapel → Elemen/CP → TP (**Materi → Tugas 1 → Tugas 2 → Ulangan**).
   - **📊 Nilai Saya:** Rekap nilai tugas, STS, PAS, dan status ketuntasan KKM.
   - **Menu Kontekstual:** *Scan QR / Ujian Live* saat aktif, dan *Absen Harian Kelas* khusus untuk 1–2 Petugas Absen yang ditunjuk Wali Kelas.
2. **Aturan Kunci Bertahap (Tetap Urut Tanpa Menghambat KBM):**
   - **Standar Default (Berbasis Pengumpulan):** Tugas berikutnya langsung terbuka begitu tugas sebelumnya sudah dikumpulkan (`SUBMITTED`), tanpa harus menunggu koreksi nilai guru (agar kelas tidak macet). Jika nilai di bawah KKM, siswa mendapat status **`Perlu Remedial`** + tombol **Kirim Perbaikan**.
   - **Opsi Khusus Prasyarat KKM (`wajib_tuntas_kkm`, default `false`):** Guru dapat mencentang opsi ini pada tugas tertentu yang krusial (misal praktik K3LH); sistem akan menahan tugas berikutnya sampai nilainya >= KKM, dengan tombol **🔓 Dispensasi** oleh guru jika dibutuhkan.

---

## 7. Penyesuaian Menu Admin untuk Mode Sederhana

Saat **Mode Sederhana** diaktifkan, sidebar Admin Kurikulum diringkas agar fokus pada 4 kelompok inti saja, sementara modul operasional non-inti tidak mengganggu tampilan utama:

1. **📊 Ringkasan & Kontrol Mode (Dashboard + Pengaturan Mode):**
   - Statistik progres pengisian perangkat (CP/Elemen/TP) per mapel dan progres input nilai guru (NH, PTS, PAS).
   - **Sakelar Utama Admin:**
     - Toggle **Mode Sederhana** (Aktif / Mode Lengkap).
     - Toggle **Momen Pengisian Perangkat Global (CP/Elemen/TP)** *(Buka / Tutup akses edit kerangka global bersama)*.
     - Toggle **Scan Validasi QR Kelas** *(On/Off sesuai kebijakan sekolah)*.
2. **🗂️ Data Master Inti:**
   - Master Guru, Master Kelas, Master Siswa, Wali Kelas, dan **Master Mapel & KKM** (termasuk pengaturan `nama_resmi_rapor` dan pengelompokan `grup_rapor_produktif` untuk penggabungan 1 Nilai Produktif).
3. **📅 Kalender, Timeline & Jadwal:**
   - Pengaturan Tahun Ajaran/Semester aktif, Kalender Akademik (minggu efektif & kelas XII semester 6), **Timeline Pengisian PTS & PAS**, serta Pengaturan Jadwal Mengajar (beserta deteksi bentrok & slot kosong).
4. **📑 Monitoring Akademik & Leger Rapor:**
   - Monitoring kelengkapan Perangkat Pembelajaran (CP/TP/Materi) seluruh guru.
   - **Leger Nilai Akhir & Penguncian Rapor** (menampilkan 1 Nilai Produktif beserta indikator kelengkapan sub-mapel, cetak Leger STS/SAS, dan tombol **Kunci Rapor**).
5. **📦 Fitur Tambahan (Tersembunyi / Dilipat di Mode Sederhana):**
   - Menu operasional harian di luar fokus administrasi pembelajaran & asesmen—seperti *Guru Piket*, *Kuesioner & Penilaian Rekan Sejawat*, *Pembinaan / SP Siswa*, dan *Monitoring CCTV/Piket*—**disembunyikan** dari menu utama (atau dilipat dalam grup *"Mode Lengkap / Fitur Tambahan"*) agar Admin Kurikulum tetap fokus tanpa distraksi menu yang jarang dipakai.
