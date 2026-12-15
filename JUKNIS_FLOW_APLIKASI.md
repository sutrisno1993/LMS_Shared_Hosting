# Petunjuk Teknis dan Alur Aplikasi LMS

Repository: https://github.com/sutrisno1993/LMS_TERBARU

Dokumen ini mencakup dua status: bagian 1–16 mendokumentasikan kode/alur lama saat audit, sedangkan bagian 17 menetapkan flow target CP–TP yang disepakati untuk pengembangan berikutnya. Untuk desain perangkat pembelajaran dan penilaian baru, bagian 17 menjadi acuan utama dan menggantikan rancangan alur lama pada bagian 5–10 sejauh berkaitan dengan perangkat/penilaian. Bagian 17 belum berarti fitur sudah tersedia di aplikasi. Keberadaan fitur dalam kode bukan jaminan seluruh alurnya sudah lulus pengujian end-to-end. Nama menu dapat berbeda mengikuti mode operasional dan hak akses.

## 1. Tujuan dan stack

LMS digunakan untuk mengelola kegiatan belajar mengajar, presensi, materi, tugas, ujian, penilaian, serta pemantauan kelas.

| Lapisan | Teknologi |
| --- | --- |
| Backend | Laravel 12, PHP 8.3 pada lingkungan lokal |
| Frontend | Vue 3, Inertia.js |
| Tampilan | Tailwind CSS 4 |
| Build | Vite 7 dan npm |
| Database lokal | MariaDB 10.4.32 / koneksi MySQL |
| Dependensi backend | Composer |
| Pengujian | PHPUnit melalui `php artisan test` |

Arsitektur aplikasi adalah monolith Laravel + Inertia + Vue. Laravel menangani autentikasi, otorisasi, validasi, dan database; Inertia mengirim data halaman ke Vue tanpa memerlukan proyek frontend terpisah.

## 2. Peran pengguna

| Peran | Jalur login | Fungsi utama |
| --- | --- | --- |
| Admin (`ADMIN`) | `/login/admin` | Master data, mode sistem, kurikulum, jadwal, monitoring, persetujuan reset password guru |
| Guru (`TEACHER`) | `/login/guru` | KBM, materi, tugas, asesmen, nilai, bank soal dan ujian |
| Wali kelas | Login guru | Menu perwalian sesuai penugasan kelas; presensi, pembinaan, rekap tugas, reset password siswa |
| Guru piket | Login guru | Menu tugas piket sesuai penugasan; pencatatan kehadiran dan keterlambatan |
| Siswa (`STUDENT`) | `/login/siswa` | Presensi sesuai kewenangan, scan QR, materi, tugas, ujian, nilai dan kuesioner |
| Wali murid/pemegang tautan | `/pantau-kelas/{token}` | Pemantauan baca-saja melalui tautan bertoken yang dikelola sekolah |

Wali kelas dan guru piket bukan role login terpisah dari guru. Jangan membagikan akun admin atau mencantumkan password/token dalam dokumentasi publik.

## 3. Diagram alur utama

```mermaid
flowchart TD
    A[Admin menyiapkan sekolah dan tahun ajaran] --> B[Master guru, siswa, kelas, mapel]
    B --> C[Alokasi guru - kelas - mapel dan wali kelas]
    C --> D{Mode operasional}
    D -->|Sederhana| E[Guru membuka kelas dari alokasi]
    D -->|Pro| F[Admin menyiapkan timetable dan jam pelajaran]
    F --> G[Guru membuka sesi sesuai jadwal]
    E --> H[KBM dan presensi per sesi]
    G --> H
    H --> I[Materi, tugas atau ujian]
    I --> J[Siswa membaca, mengumpulkan atau menjawab]
    J --> K[Guru menilai dan memberi umpan balik]
    K --> L[Rekap guru, wali kelas dan admin]
    L --> M[Backup dan evaluasi]
```

Presensi harian sekolah dan presensi per sesi KBM merupakan dua alur berbeda. Jangan menganggap pengisian salah satunya selalu menggantikan yang lain.

## 4. Persiapan awal oleh admin

Urutan yang disarankan:

1. Login melalui `/login/admin`.
2. Buka **Mode & Kurikulum** (`/admin/kurikulum-setting`), tentukan identitas sekolah, profil kurikulum, dan mode operasional.
3. Periksa tahun ajaran dan semester pada `/admin/tahun-ajaran`.
4. Siapkan master guru (`/admin/guru`), kelas (`/admin/kelas`), mata pelajaran (`/admin/mapel`), dan siswa (`/admin/siswa`).
5. Pastikan siswa terhubung dengan kelas yang benar dan akun pengguna terhubung dengan data guru/siswa yang sesuai.
6. Atur penugasan wali kelas pada `/admin/wali-kelas` dan guru piket pada `/admin/piket`.
7. Atur hubungan guru–kelas–mapel melalui **Alokasi Mengajar** (`/admin/kurikulum-kelas`).
8. Jika menggunakan mode Pro, lengkapi timetable (`/admin/timetable`) dan jam pelajaran (`/admin/jadwal-jp`).
9. Atur bobot penilaian pada `/admin/grade-config` sebelum pengolahan nilai.
10. Lakukan simulasi dengan akun guru dan siswa sebelum penggunaan luas.

### Integrasi SITAB

Halaman pengaturan menyediakan konfigurasi token dan impor SITAB. Konfigurasikan endpoint/kredensial sesuai lingkungan sekolah, lakukan backup sebelum sinkronisasi, lalu periksa hasil/log pembaruan. Jangan menganggap sinkronisasi sudah aktif hanya karena tombol tersedia; keberhasilannya bergantung pada konfigurasi dan layanan sumber.

### Perubahan tahun ajaran

Backup lebih dahulu, tinjau parameter dan konsekuensi di halaman tahun ajaran, kemudian jalankan proses sesuai persetujuan operator. Jangan menjalankan pergantian tahun ajaran sebagai percobaan pada data aktif.

## 5. Mode Sederhana dan Pro

| Aspek | Sederhana | Pro / Expert |
| --- | --- | --- |
| Acuan mengajar | Alokasi guru–kelas–mapel | Jadwal mingguan dan jam pelajaran |
| Pembukaan kelas | Guru memilih alokasi dan membuka kelas | Guru mengikuti sesi/jadwal yang disediakan |
| Jadwal | Fleksibel, tidak bergantung timetable | Timetable dan JP harus benar |
| Rekap | Berdasarkan sesi kelas yang berlangsung | Berdasarkan alur sesi terjadwal |

Mode dipilih pada **Mode & Kurikulum**. Mengubah mode operasional berbeda dengan mengubah tema tampilan. Jangan berpindah mode di tengah aktivitas tanpa koordinasi dan pengecekan sesi aktif.

Admin juga memiliki endpoint pembukaan sesi guru pengganti. Gunakan sesuai kebutuhan operasional dan periksa guru, kelas, mapel, serta sesi terkait sebelum menyimpan.

## 6. Alur guru: kegiatan belajar mengajar

1. Login sebagai guru dan buka dashboard (`/guru/dashboard`).
2. Periksa kelas, mata pelajaran, dan sesi yang menjadi tanggung jawab.
3. Pada mode Sederhana, gunakan pembukaan kelas berdasarkan alokasi. Pada mode Pro, pilih sesi yang tersedia sesuai jadwal.
4. Buka detail sesi (`/guru/sesi-kbm/{id}`).
5. Jalankan tahapan mulai sesi, unggah selfie jika diminta, dan presensi sesuai tampilan serta status sesi.
6. Laksanakan pembelajaran; gunakan materi, tugas, atau ujian sesuai kebutuhan.
7. Tinjau presensi dan isi data penutupan/jurnal yang diminta.
8. Selesaikan sesi dan pastikan status/riwayat tersimpan.
9. Periksa kembali melalui **Riwayat Jurnal** (`/guru/riwayat-jurnal`).

Jangan menyelesaikan sesi sebelum memastikan data yang diperlukan sudah benar. Akses sesi harus menggunakan guru yang berwenang, bukan sekadar mengganti ID pada URL.

### Materi dan pemetaan pembelajaran

- Bahan ajar dikelola melalui `/guru/materi` dan tersedia bagi siswa melalui `/siswa/materi` sesuai cakupan akses.
- Pemetaan kurikulum tersedia pada `/guru/pemetaan-materi`, mencakup ATP, bab, submateri, aktivitas, dan hubungan tujuan pembelajaran sesuai formulir.
- Rencana penilaian, asesmen, nilai sumatif, dan nilai akhir digunakan sesuai profil kurikulum serta bobot sekolah.

## 7. Alur presensi dua lapis

### A. Presensi harian sekolah

1. Wali kelas memeriksa kelas perwalian dan penugasan petugas absen.
2. Pengguna yang diberi kewenangan mengisi presensi harian/foto pagi pada menu yang tersedia.
3. Guru piket mencatat kehadiran, keterlambatan, atau absensi kelas sesuai tugasnya.
4. Wali kelas meninjau data dan menangani anomali melalui menu perwalian.
5. Admin memantau rekap pada `/admin/laporan-kehadiran` dan `/admin/kehadiran-guru` sesuai jenis laporan.

Tidak semua siswa otomatis berwenang mengubah presensi kelas atau foto pagi. Gunakan penugasan yang ditentukan sekolah dan pemeriksaan akses pada aplikasi.

### B. Presensi per sesi KBM

1. Guru membuka sesi yang valid.
2. Jika alur QR digunakan, siswa membuka `/siswa/scan-qr` dan memindai QR sesi.
3. Guru meninjau serta menyimpan presensi sesi.
4. Tinjau perbedaan dengan presensi harian dan selesaikan anomali, bukan langsung menganggap salah satu catatan pasti benar.

Kamera pada browser dapat membutuhkan HTTPS atau localhost serta izin pengguna. Kegagalan kamera bukan otomatis kegagalan database.

## 8. Alur tugas / assignment

```mermaid
flowchart LR
    A[Guru membuat tugas di sesi KBM] --> B[Tugas AKTIF]
    B --> C[Siswa unggah sebelum deadline]
    C --> D[TERKIRIM]
    D --> E[Guru memeriksa dan menilai]
    E --> F[Nilai dan feedback]
    E --> G[DITOLAK / perlu perbaikan]
    G -->|Masih aktif dan belum deadline| C
    F --> H[Wali kelas memantau rekap]
```

### Guru

1. Buka sesi KBM, lalu menu tugas: `/guru/sesi-kbm/{session}/tugas`.
2. Isi judul, instruksi, batas pengumpulan, jenis/ukuran file dan pengaturan lain yang disediakan.
3. Pastikan status tugas aktif agar dapat dikumpulkan.
4. Buka detail tugas dan daftar pengumpulan.
5. Periksa berkas siswa, beri nilai dan feedback, atau tolak untuk perbaikan sesuai pilihan pada formulir.
6. Tinjau status tugas dan hasil penilaian setelah penyimpanan.

### Siswa

1. Buka `/siswa/tugas` dan pilih tugas dari kelasnya.
2. Baca instruksi, deadline, jenis berkas, dan batas ukuran.
3. Unggah berkas serta catatan bila diperlukan.
4. Pastikan pengiriman berhasil dan status menjadi `TERKIRIM`; memilih file saja belum berarti tersimpan.
5. Pengiriman ulang pada kode saat ini hanya diizinkan jika pengumpulan berstatus `DITOLAK`, tugas masih `AKTIF`, dan deadline belum lewat.
6. Tinjau nilai dan feedback pada detail tugas.

### Wali kelas

Buka `/walikelas/tugas`, pilih detail tugas, pantau pengumpulan siswa kelas perwalian dan gunakan export rekap bila diperlukan. Rekap bukan kewenangan untuk menggantikan penilaian guru mapel.

### Batasan yang perlu diperiksa operator/pengembang

- Urutan route `/siswa/tugas/{assignment}` saat ini berada sebelum `/siswa/tugas/riwayat`. Ada potensi URL `riwayat` tertangkap sebagai ID tugas; akses riwayat perlu diuji dan route statis perlu diprioritaskan bila terbukti bermasalah.
- Pada controller submit siswa, validator dibuat tetapi belum terlihat pemanggilan `validate()`/penanganan kegagalan sebelum file dipakai. Validasi berkas kosong, ukuran berlebih dan request tidak valid perlu diuji/diperbaiki; jangan menganggap batas ukuran sudah terjamin di server.

## 9. Ujian, asesmen dan nilai

1. Guru menyiapkan bank soal pada `/guru/bank-soal`.
2. Guru meluncurkan ujian melalui fasilitas yang tersedia dalam alur bank soal/sesi.
3. Siswa membuka `/siswa/ujian-live` dan mengerjakan ujian yang tersedia baginya.
4. Guru memantau ujian, menutup ujian bila selesai, dan memeriksa laporan diagnostik.
5. Guru mengolah asesmen, nilai sumatif dan nilai akhir melalui menu terkait.
6. Siswa melihat hasil yang tersedia di `/siswa/nilai`.
7. Admin memeriksa `/admin/monitoring-nilai`; pratinjau rapor guru tersedia pada `/guru/rapor-preview`.

Rumus dan komponen nilai mengikuti konfigurasi sekolah dan implementasi layanan penilaian. Dokumen ini tidak menetapkan rumus baru atau menjamin nilai ujian/tugas langsung masuk semua komponen rapor tanpa pemeriksaan.

## 10. Wali kelas, pembinaan, dan wali murid

- Dashboard perwalian: `/walikelas/dashboard`.
- Presensi harian: `/walikelas/absen-harian`.
- Jurnal kelas: `/walikelas/jurnal`.
- Pembinaan siswa: `/walikelas/pembinaan`.
- Penilaian P5: `/walikelas/p5-assessment` jika relevan dengan kurikulum.
- Persetujuan permintaan reset password siswa: `/walikelas/reset-requests`.
- Tautan pantau kelas dikelola melalui pengaturan tautan harian dan reset token pada halaman perwalian. Bagikan hanya kepada penerima yang berhak.

Portal `/pantau-kelas/{token}` dirancang sebagai baca-saja. Token tetap merupakan akses terhadap informasi kelas; jangan menaruhnya di repository publik, dan reset jika tersebar.

## 11. Tema terang dan gelap

Pilihan tersedia pada tombol pojok kanan bawah dan bagian **Pengaturan Tampilan** di **Mode & Kurikulum** untuk admin.

- **Terang**: latar terang, teks gelap.
- **Gelap**: latar gelap, teks terang.
- Berlaku langsung dan disimpan dalam `localStorage` dengan kunci `lms-theme`.
- Bawaan adalah terang; pilihan berlaku pada browser/origin tersebut, bukan pengaturan global sekolah.
- Mengubah tema tidak mengubah mode Sederhana/Pro, nilai, jadwal, atau data siswa.
- Menghapus data browser dapat mengembalikan pilihan bawaan.

## 12. Lupa password dan kendala akses

1. Gunakan fasilitas permintaan reset di halaman awal/login.
2. Permintaan guru ditinjau admin pada `/admin/reset-requests`.
3. Permintaan siswa ditinjau wali kelas sesuai akses pada `/walikelas/reset-requests`.
4. Jangan mengubah role atau password langsung di database tanpa prosedur operator.

Jika menu tidak muncul, periksa role, hubungan akun dengan guru/siswa, alokasi kelas/mapel, mode operasional, dan penugasan wali kelas/piket.

## 13. Operasional teknis dan instalasi ringkas

### Persiapan lingkungan baru

```bash
composer install
npm ci
```

Salin `.env.example` menjadi `.env`, isi konfigurasi lokal termasuk database dan URL aplikasi, lalu buat kunci aplikasi untuk instalasi baru:

```bash
php artisan key:generate
```

Pilih salah satu jalur database:

- **Instalasi kosong**: tinjau migration dan kebutuhan data awal, lalu jalankan migration pada database baru yang memang diperuntukkan instalasi tersebut.
- **Pemulihan snapshot SQL**: gunakan database/instance terpisah terlebih dahulu dan impor `database/backups/lms_shared_hosting.sql`. Dump menggunakan deklarasi nama database; tinjau isinya sebelum impor agar tidak menimpa data aktif.

Jangan menjalankan `migrate:fresh`, seeder yang mereset data, atau impor SQL pada database produksi tanpa backup dan persetujuan.

```bash
php artisan storage:link
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

`artisan serve` hanya untuk pengembangan lokal. Produksi memerlukan web server dengan document root ke direktori `public`, konfigurasi HTTPS, izin storage, serta pengamanan environment. Aktifkan `APP_DEBUG=false` dan hindari environment local/development agar route utilitas pengembangan tidak terbuka.

File SQL tidak memuat berkas upload fisik. Backup `storage/app/public` dan/atau lokasi upload yang dipakai aplikasi secara terpisah. Foto pengguna dan `.env` tidak disertakan pada snapshot kode yang dipublikasikan.

### Sesudah pembaruan

Backup kode dan database, pasang dependensi sesuai lockfile, tinjau migration, build frontend, lalu uji halaman penting. Tekan `Ctrl+F5` jika browser masih menampilkan aset lama.

## 14. Backup, pemulihan, dan keamanan

1. Backup database sebelum migration, impor, perubahan tahun ajaran, atau pemulihan.
2. Simpan salinan di luar direktori instalasi XAMPP dan uji restore pada database terpisah.
3. Jika MariaDB crash, hentikan percobaan berulang, baca error log, dan buat salinan dingin saat server mati.
4. Jangan menghapus `ibdata1`/redo log secara coba-coba. Recovery mode adalah penyelamatan, bukan perbaikan permanen.
5. Database LMS saat pemulihan sebelumnya diekspor, diimpor ke instance bersih, dan diperiksa tanpa recovery. Hal tersebut tidak menjamin seluruh transaksi terakhir sebelum kerusakan terselamatkan.
6. SQL lengkap pada repository saat ini memuat data aktual dan repository bersifat publik. Pertimbangkan memindahkannya ke penyimpanan privat, menghapus data sensitif dari riwayat bila diperlukan, serta merotasi kredensial/token terdampak. Menghapus file dari commit terbaru saja tidak menghapusnya dari riwayat Git.

## 15. Checklist sebelum dipakai sekolah

- [ ] Akun dan hak akses admin/guru/siswa sesuai.
- [ ] Tahun ajaran, semester dan zona waktu sesuai.
- [ ] Master kelas, siswa, guru, mapel dan alokasi benar.
- [ ] Penugasan wali kelas, piket dan petugas absen benar.
- [ ] Mode Sederhana/Pro sudah disepakati dan jadwal Pro lengkap bila digunakan.
- [ ] Simulasi mulai/selesai KBM dan presensi berhasil.
- [ ] Upload tugas, penolakan, kirim ulang, nilai dan rekap diuji.
- [ ] Ujian, pengolahan nilai dan pratinjau rapor diperiksa.
- [ ] Tema diperiksa pada desktop dan ponsel.
- [ ] Tautan pemantauan hanya dibagikan kepada pihak berhak.
- [ ] Backup database dan berkas upload tersedia serta restore diuji.
- [ ] HTTPS, APP_DEBUG, environment dan keamanan repository ditinjau.

## 16. Status verifikasi dan rujukan kode

Pada pemeriksaan terakhir, build frontend berhasil. Halaman awal dan tiga halaman login diperiksa pada mode terang/gelap dan lebar desktop/ponsel tanpa horizontal overflow. Pengujian dashboard terautentikasi belum selesai karena login browser belum tersedia.

Suite backend menghasilkan 2 tes lolos dan 11 gagal karena tabel belum tersedia dalam SQLite `:memory:`. Sejumlah feature test menggunakan `DatabaseTransactions` tanpa persiapan schema pada database kosong; perbaiki setup tes terisolasi sebelum menarik kesimpulan tentang perilaku fitur. Jangan mengarahkan pengujian ke database utama untuk mengatasi error tersebut.

Rujukan utama:

- `routes/web.php`: jalur login dan fitur per role.
- `resources/js/Layouts/AppLayout.vue`: navigasi berdasarkan role/mode.
- `resources/js/Pages/Admin/KurikulumSetting.vue`: mode sistem dan pengaturan tampilan.
- `resources/js/Components/ThemeToggle.vue`: penyimpanan dan pergantian tema.
- `app/Http/Controllers/GuruController.php`, `SiswaController.php`, `WaliKelasController.php`: alur KBM dan peran.
- `app/Http/Controllers/Guru/AssignmentController.php`, `Siswa/AssignmentController.php`, `WaliKelas/AssignmentController.php`: tugas, pengumpulan dan rekap.
- `phpunit.xml` dan `tests/Feature`: konfigurasi dan skenario pengujian.

Perbarui juknis ini saat route, validasi, hak akses, status tugas, atau mekanisme penilaian berubah.

## 17. Flow target baru — Perangkat CP–TP dan penilaian

**Status: diterapkan pada rancangan/dokumentasi, belum pada kode atau database.** Acuan detail teknis: `IMPLEMENTATION_PLAN_PERANGKAT_PEMBELAJARAN.md`, khususnya bagian 13. Route baru belum ditetapkan; nama menu di bawah merupakan rancangan.

### 17.1 Prinsip dan struktur

Perangkat yang diisi guru disederhanakan menjadi CP dan TP, dengan materi, kriteria keberhasilan dan kegiatan penilaian yang melekat. Guru tidak lagi diwajibkan mengisi hierarki ATP → Bab → Submateri → Aktivitas atau memilih beberapa model perangkat.

```text
Mapel + Fase + Lingkup Tahun Ajaran/Semester
└── CP (acuan capaian akhir fase, disertai sumber/versi)
    ├── Materi A, Materi B, Materi C
    ├── TP 1 + kriteria keberhasilan/KKTP
    │   ├── Latihan formatif (bila diperlukan)
    │   ├── Penilaian/Tugas 1
    │   ├── Penilaian/Tugas 2
    │   └── Penilaian/Tugas 3
    └── TP 2 + kriteria keberhasilan/KKTP
        ├── Penilaian/Tugas 1
        └── Penilaian/Tugas 2
```

CP bukan target tugas harian atau otomatis selesai satu semester. TP disusun dan diurutkan sesuai lingkup pembelajaran periode. Satu CP dapat memuat beberapa materi dan TP; TP dapat mereferensikan beberapa materi pada CP yang sama.

### 17.2 Flow end-to-end yang baru

```mermaid
flowchart TD
    A[Admin menyiapkan master, periode, akses dan kebijakan] --> B[Guru memilih mapel, fase dan kelas]
    B --> C[Guru mengisi CP dan materi]
    C --> D[Guru mengisi TP dan kriteria keberhasilan]
    D --> E[Guru menentukan jumlah penilaian sumatif]
    E --> F[Melengkapi slot tugas, instruksi, bukti dan deadline]
    F --> G[Latihan formatif tambahan bila diperlukan]
    G --> H[Pratinjau lalu publikasi ke kelas]
    H --> I[Siswa membaca materi dan mengerjakan Tugas 1]
    I --> J[Pengumpulan sah tersimpan]
    J --> K[Tugas 2 terbuka tanpa menunggu nilai]
    K --> L[Urutan berlanjut per siswa dan TP]
    J --> M[Guru menilai bukti dan memberikan feedback]
    L --> M
    M --> N[Rata-rata sumatif per TP dan status capaian]
    N --> O[Wali kelas dan admin kurikulum memonitor]
    N --> P[Pendampingan, remedial atau pengayaan]
    P --> M
    N --> Q[Guru meninjau rekap dan deskripsi capaian]
    Q --> R[Peninjauan, pengesahan dan penguncian laporan]
```

### 17.3 Langkah admin dan admin kurikulum

1. Siapkan master, tahun ajaran/semester, alokasi mengajar dan penugasan wali kelas seperti alur dasar.
2. Tetapkan kewenangan admin kurikulum melalui otorisasi server-side, bukan sekadar menampilkan menu.
3. Bersama tim kurikulum, validasi CP/fase, KKTP, kebijakan rata-rata, remedial, pembulatan dan finalisasi laporan.
4. Tinjau kelengkapan perangkat dan keterlaksanaan penilaian lintas kelas/mapel/guru sesuai cakupan izin.
5. Pisahkan monitoring dari kewenangan mengubah nilai. Hak mengesahkan laporan diberikan terpisah sesuai kebijakan sekolah.
6. Pertahankan versi kebijakan per periode dan laporan lama saat perpindahan model; jangan menghitung data lama dengan rumus baru secara diam-diam.

### 17.4 Langkah guru mapel

1. Buka menu **Perangkat Pembelajaran**, pilih mapel, fase, periode dan kelas sasaran.
2. Pilih/masukkan CP beserta sumber/versinya, lalu tambahkan materi pada CP tersebut.
3. Tambahkan TP dan indikator/kriteria keberhasilan yang dapat diamati. KKTP tidak hanya angka batas.
4. Tentukan jumlah penilaian SUMATIF pada TP; sistem membuat slot Tugas/Penilaian 1, 2 dan seterusnya dalam status draft.
5. Lengkapi judul, instruksi, bentuk bukti, kriteria/rubrik, urutan wajib, deadline dan kelas sasaran. Latihan formatif ditambahkan terpisah jika dibutuhkan.
6. Periksa pratinjau siswa sebelum mempublikasikan. Jika memakai perangkat yang sama untuk beberapa kelas, deadline dan publikasi mengikuti kelas masing-masing.
7. Pada sesi KBM, pilih materi/TP/tugas yang sudah dibuat, bukan membuat tugas duplikat untuk sesi berikutnya.
8. Periksa hasil siswa, beri nilai dan feedback. Praktik/observasi dapat dicatat guru dengan bukti/rubrik ketika jenis bukti tersebut telah diimplementasikan.
9. Lihat rata-rata TP, ketercapaian kriteria dan pekerjaan yang belum dinilai.
10. Beri pendampingan/remedial atau pengayaan berdasarkan kebutuhan. Simpan seluruh histori percobaan dan revisi.
11. Tinjau rekap periode serta deskripsi kompetensi sebelum diajukan untuk finalisasi.

### 17.5 Langkah siswa dan urutan tugas

1. Buka materi CP dan TP untuk mapel/kelasnya.
2. Baca instruksi, kriteria, jenis bukti dan deadline.
3. Kerjakan Tugas 1. Tugas 2 masih menampilkan alasan terkunci.
4. Setelah pengumpulan Tugas 1 berhasil tersimpan pada server, Tugas 2 terbuka tanpa perlu menunggu penilaian guru.
5. Lanjutkan urutan dalam TP yang sama. Pengumpulan seorang siswa tidak membuka tugas siswa lain.
6. Baca feedback dan lakukan perbaikan sesuai ketentuan guru/deadline.

Urutan ini adalah prasyarat pengerjaan, bukan bukti bahwa kompetensi sudah dikuasai. Latihan tambahan yang tidak wajib tidak otomatis mengunci tugas. File yang baru dipilih tetapi belum berhasil dikirim tidak dianggap pengumpulan. Backend wajib menolak bypass melalui URL/API.

Usulan yang masih membutuhkan kebijakan sekolah: tugas yang sudah terbuka tidak dikunci ulang saat pengumpulan sebelumnya ditolak; dispensasi pembukaan tugas hanya oleh guru berwenang dengan alasan dan histori. Untuk praktik tanpa unggahan, bukti yang disahkan guru dapat menjadi pengganti pengumpulan sesuai aturan jenis kegiatan, bukan centang mandiri siswa.

### 17.6 Fungsi kegiatan dan perhitungan nilai

| Komponen | Tujuan | Masuk nilai akademik? |
| --- | --- | --- |
| Latihan/asesmen awal FORMATIF | Mengetahui kebutuhan belajar dan memberi feedback | Tidak |
| Penilaian SUMATIF | Bukti ketercapaian satu/beberapa TP | Ya, sesuai TP yang diukur |
| Kehadiran/keterlambatan/perilaku | Informasi operasional dan pembinaan | Tidak dicampur ke rata-rata akademik |
| Kokurikuler dan ekstrakurikuler | Pelaporan sesuai lingkup kegiatan | Terpisah dari rata-rata intrakurikuler mapel |

Rumus rancangan:

```text
Nilai TP = jumlah nilai sumatif sah pada TP / jumlah penilaian sumatif yang sudah dinilai
Nilai mapel periode = jumlah nilai TP dalam lingkup pelaporan / jumlah TP yang sudah memiliki nilai
```

Rumus kedua menghasilkan nilai SEMENTARA jika TP/bukti wajib masih belum lengkap. Laporan tidak boleh disahkan sebagai final hanya karena beberapa nilai sudah tersedia. Jika belum ada nilai, tampilkan `Belum dinilai`, bukan membagi dengan nol atau membuat nilai nol otomatis.

- Bobot antar-penilaian dalam TP sama, sesuai keputusan pengguna.
- Nilai 0 yang diberikan guru tetap sah dan dihitung; nilai kosong tidak dianggap 0.
- Simpan presisi hitungan dan bulatkan pada tahap tampilan/hasil akhir sesuai kebijakan sekolah.
- Rekap CP digunakan untuk monitoring; jangan merata-ratakan CP sebagai lapisan bobot tambahan saat menghitung mapel.
- Ketercapaian TP ditinjau dari bukti terhadap KKTP/rubrik, bukan rata-rata angka semata.
- Asesmen beberapa TP menyimpan skor per TP; tidak otomatis menyalin skor total ke semua TP.
- Tugas sumatif tidak dihitung lagi sebagai komponen tugas terpisah. Formatif tidak masuk rumus rapor.
- STS/SAS bersifat pilihan sesuai kebutuhan bukti sekolah. Jika dipakai, petakan hasilnya ke TP yang diukur; jangan menambah bobot khusus yang menghitung bukti yang sama dua kali.
- Aturan memilih bukti setelah remedial harus eksplisit dan menyimpan histori; tidak otomatis mengambil nilai tertinggi atau menimpa nilai lama.

### 17.7 Monitoring wali kelas dan admin kurikulum

Menu target: **Monitoring Pembelajaran & Nilai**.

**Wali kelas:** kelas perwaliannya saja, lintas mapel. **Admin kurikulum:** lintas kelas/mapel/guru dalam cakupan kewenangan. Monitoring bersifat baca-saja; izin melihat rekap bukan izin mengubah nilai atau mengunduh semua lampiran.

Tiga panel utama:

1. **Aktivitas siswa** — sudah/belum mengumpulkan, terlambat, perlu perbaikan.
2. **Progres penilaian guru** — target penilaian, publikasi, sudah/belum dinilai, rata-rata sementara/final.
3. **Capaian kompetensi** — TP/kriteria tercapai, perlu penguatan, belum cukup bukti, tindak lanjut/remedial.

Filter: tahun ajaran, semester, kelas, mapel, guru, CP, TP dan status. Klik ringkasan untuk melihat siswa → TP → tugas → nilai/feedback sesuai izin. Export mengikuti filter dan hak akses yang sama dengan layar.

Progres pengumpulan memakai tugas berbeda yang mempunyai bukti pengumpulan sah, bukan jumlah klik/kirim ulang. Progres penilaian memakai nilai aktif pada tugas wajib. Ringkasan lintas siswa memakai pasangan siswa–tugas wajib sebagai denominator. Jika belum ada tugas dipublikasikan, tampilkan `Belum ada tugas`. Keterlambatan, belum dinilai dan belum menguasai kompetensi harus dibedakan.

Data diperbarui setelah publikasi, pengumpulan atau perubahan nilai melalui layanan agregasi yang sama. Refresh/polling dan waktu pembaruan ditampilkan; WebSocket/realtime bukan fitur yang dianggap sudah ada.

### 17.8 Pelaporan dan transisi

- Laporan target memiliki status draft → ditinjau → disahkan → dikunci. Perubahan setelah dikunci membutuhkan izin, alasan dan audit log.
- Deskripsi capaian menyampaikan kompetensi yang dikuasai dan perlu penguatan secara positif; draft otomatis tetap ditinjau guru.
- Export menampilkan periode, kelengkapan, status finalisasi, versi kebijakan dan waktu data.
- Backup SQL dan upload sebelum migrasi, uji pada salinan, petakan data lama secara eksplisit, dan cocokkan jumlah/relasi/nilai sebelum cutover.
- Sembunyikan/nonaktifkan alur perangkat lama setelah alur baru teruji. Jangan langsung menghapus ATP/Bab/nilai historis atau menerapkan kunci urutan baru secara retroaktif pada tugas lama.
- Pengujian minimal mencakup hak akses, urutan tugas, validasi file, rata-rata, pemisahan formatif/sumatif, nilai kosong/nol, remedial, monitoring, export dan penguncian laporan.

### 17.9 Dasar rujukan dan batas penerapan

Rujukan: Panduan Pembelajaran dan Asesmen edisi revisi 2025, BSKAP Kemendikdasmen:
https://kurikulum.kemendikdasmen.go.id/file/1755668120_manage_file.pdf

Pemisahan formatif dan sumatif, bukti terhadap kriteria ketercapaian, serta pelaporan capaian mengacu pada panduan tersebut. Metode rata-rata, jumlah slot dan penguncian tugas merupakan pilihan desain/kebijakan sekolah, bukan kewajiban universal Kurikulum Merdeka. Tim kurikulum perlu memvalidasi kesesuaian dengan karakter mapel/TP sebelum penggunaan produksi.

**Batas pekerjaan revisi ini:** flow dan juknis Markdown diperbarui; fitur baru, schema, nilai aktif dan database tidak diubah. Implementasi aplikasi mengikuti rencana teknis pada dokumen pendamping.


---

## 18. Pembaruan Sistem Terkini (Desember 2026)

Seluruh fitur berikut telah diimplementasikan dan terintegrasi ke dalam alur aplikasi:

1. **Multi-Cabang Otomatis & Tema:**
   - Deteksi otomatis domain/environment: `jkt.smk11maret.id` (**LMS SMK 11 Maret Jakarta**), `bks.smk11maret.id` (**LMS SMK 11 Maret Bekasi**), dan lokal (**LMS SMK 11 Maret (Lokal)**).
   - Mendukung Mode Terang dan Mode Gelap secara konsisten di seluruh halaman termasuk Portal & Login.
2. **Data Master Terstruktur & Panduan Setup:**
   - **Dashboard Admin** menampilkan **Panduan Urutan Pengisian Data Master (Step 1–6)**: Mapel → Guru → Kelas → Alokasi Mengajar → Data Siswa → Jadwal JP & Timetable.
   - **Master Guru:** Mendukung pemisahan **Hari Tersedia Shift Pagi vs Shift Siang**, status **Guru Honorer**, serta **Guru Struktural Level 1** (Pimpinan, dikecualikan dari kuesioner) dan **Level 2** (Waka/Kaprog, ikut kuesioner), termasuk pada **Import Excel Guru**.
   - **Master Mapel:** Mendukung **Nama Resmi Rapor** (`nama_resmi_rapor`) yang otomatis dipakai pada Leger/Rapor, sementara UI harian tetap ringkas.
   - **Jadwal Pelajaran (`Timetable`):** Deteksi otomatis **Jadwal Guru Bentrok per Shift** (Pagi dan Siang tidak dianggap bentrok), daftar **Slot Kosong Per Kelas**, serta penguncian slot **Non-KBM** (seperti Senin Pagi Jam 1 = Upacara Bendera, Sabtu Siang Jam 7 = Penurunan Bendera Upacara).
3. **Kehadiran 2 Lapis, Audit Kelewat, & Izin Guru:**
   - **Petugas Absen Kelas:** Wajib mengunggah minimal 1 foto selfie kelas untuk absensi hari ini; template pesan WA otomatis merinci daftar nama Sakit/Izin/Alfa/Terlambat beserta 1 tautan dinamis `/pantau-kelas/{token}`.
   - **Auto-Fill Guru:** Guru yang menyimpan presensi sesi KBM otomatis mengisi absensi harian siswa yang belum tercatat (tanpa menimpa Piket/Wali Kelas).
   - **Akses Susulan:** Default terkunci bagi siswa; Wali Kelas dapat membuka/menutup akses susulan sementara.
   - **Audit Absensi Kelewat:** Tersedia di Dashboard Admin dan tab 4 `/admin/laporan-kehadiran?tab=KELEWAT` (mengecualikan akhir pekan & libur `events`).
   - **Toggle Scan QR Validasi Guru Hadir:** Admin dapat menyalakan/mematikan kewajiban scan QR siswa di menu **Mode & Kurikulum**.
   - **Pengajuan Sakit/Izin Guru (`/guru/izin-sakit` & `/admin/izin-guru`):** Guru mengajukan dengan foto bukti; saat di-ACC Kurikulum, kehadiran harian tercatat `SAKIT`/`IZIN` dan sesi `ALPA`/`PENDING` berubah menjadi `DISPENSASI`.
4. **Kuesioner Kinerja & Penilaian Rekan Sejawat:**
   - **Wali Kelas (`WALI_KELAS`):** Dinilai oleh Murid (akun siswa) dan Orang Tua (link publik `/evaluasi-walas/{token}/{id_kelas}` tanpa login) dengan breakdown skor terpisah dan **Export Excel**.
   - **Rekan Sejawat (`REKAN_SEJAWAT`):** Sistem otomatis memasangkan **3 rekan** per guru dalam kelompok yang sama (Struktural Lv.2 ↔ Lv.2, Honorer ↔ Honorer, Reguler ↔ Reguler).
5. **Formasi Nilai Resmi, Leger STS/SAS, Minggu Efektif, Serah Terima Guru, & Tahun Ajaran:**
   - **Formasi Nilai Mid Semester (Rapor Bayangan):** `10% Absensi Sesi (hanya HADIR=100%) + 60% NH + 30% PTS`.
   - **Formasi Nilai Akhir Semester (PAS/SAS):** `60% NH + 15% PTS + 25% PAS`.
   - **Timeline Pengisian PTS/PAS:** Diatur Admin di `app_settings`; menampilkan peringatan jika guru mengisi di luar jadwal (tetap dapat disimpan).
   - **Nilai Akhir Guru (`/guru/nilai-akhir`):** Dilengkapi tombol **Download Rapor Bayangan (Excel)** dan **Download Rapor Akhir (Excel)**.
   - **Ekspor Rapor (`/admin/rapor`):** Menampilkan & mengunduh **Leger Nilai Akhir STS/SAS (Excel)**.
   - **Laporan Performa:** Minggu Efektif dihitung otomatis dari Kalender & Event Libur (termasuk batas khusus **Tingkat XII Semester Genap**).
   - **Serah Terima Guru (`handover`):** Memindahkan pengampu kelas–mapel di tengah semester beserta kepemilikan CP–TP dan riwayatnya.
   - **Pergantian Tahun Ajaran:** Import Excel berbasis `NIS` + `Kelas_Status` (`XI TKJ 3`, `LULUS`, `TINGGAL`) dengan Preview sebelum diterapkan dan pencatatan ke `student_class_histories`.
6. **Manajemen User, Storage Modular, & Dev Tools:**
   - **Manajemen User (`/admin/users`):** Hak akses granular (`none`, `read`, `write`) per bidang.
   - **Storage Modular (`MediaStorageService`):** Mendukung Cloudflare R2 dan Disk Lokal `public` dengan fallback otomatis.
   - **Dev Clear Running Data:** Khusus mode development untuk membersihkan data transaksi simulasi tanpa menyentuh data master.
7. **Restrukturisasi Mode Sederhana, CP–Elemen–TP Global, Multi-Guru Produktif, & Link Pengisian Bersama:**
   - **Hirarki Kurikulum Merdeka (`CP Umum Fase → Elemen → TP`):** `subjects.cp_fase_umum` menyimpan CP besar per mapel/fase; `curriculum_cps` menyimpan Elemen (`elemen`, `kode_cp`, `deskripsi_cp`) beserta daftar `learning_objectives` (TP) yang dibagi bersama seluruh guru pengampu `id_mapel`.
   - **Kontrol Momen Global & Link Pengisian Bersama:** Admin membuka/mengunci akses penyusunan kerangka global melalui `allow_global_cp_tp_edit` di `/admin/kurikulum-setting` dan dapat membagikan tautan bertoken `/pengisian-bersama/{token}` (dilengkapi progres kelengkapan seluruh mapel Ganjil/Genap, Download Format Excel, dan Import Excel yang mendukung *merged cells*).
   - **Menu Khusus Admin (`/admin/perangkat-pembelajaran`):** Admin dapat mengisi/mengedit kerangka CP–Elemen–TP kapan saja meskipun akses guru dikunci.
   - **Materi Personal & Sequential Locking:** `cp_materials` tetap personal per `id_guru` dan bebas dikelola kapan saja; tugas berurutan di siswa terbuka otomatis berdasarkan status pengumpulan (`SUBMITTED`), dengan opsi `wajib_tuntas_kkm` untuk tugas prasyarat KKM.
   - **Multi-Guru Produktif & 1 Nilai Produktif:** `class_subjects` mendukung multi-guru pada kombinasi `(id_kelas, id_mapel)` khusus mapel kategori Produktif/Kejuruan; penggabungan sub-mapel via `grup_rapor_produktif` di Leger `/admin/rapor` dilengkapi pengaman `NULL` vs `0`.
   - **Penyederhanaan Sidebar Mode Sederhana:** Saat `simple_mode` (`SIMPLE`) aktif, menu Admin, Guru, dan Siswa otomatis diringkas ke menu inti administrasi pembelajaran dan asesmen penilaian.

*Dokumentasi lengkap tersedia di folder [`docs/panduan/`](docs/panduan/README.md) dan [`docs/spesifikasi/`](docs/spesifikasi/README.md).*
