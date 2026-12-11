# Petunjuk Teknis dan Alur Aplikasi LMS

Repository: https://github.com/sutrisno1993/LMS_TERBARU

Dokumen ini menjelaskan penggunaan aplikasi berdasarkan route, controller, dan komponen pada kode saat penyusunan. Keberadaan fitur dalam kode bukan jaminan seluruh alurnya sudah lulus pengujian end-to-end. Nama menu dapat berbeda mengikuti mode operasional dan hak akses.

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
