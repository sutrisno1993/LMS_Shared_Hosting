# Implementation Plan — Perangkat Pembelajaran Sederhana CP–TP

Status: rancangan untuk ditinjau, belum implementasi.

## 1. Tujuan dan keputusan yang sudah disepakati

- Guru mengelola perangkat pembelajaran sederhana berbasis CP (Capaian Pembelajaran) dan TP (Tujuan Pembelajaran).
- Satu CP dapat memiliki beberapa materi dan beberapa TP.
- Setiap TP memiliki jumlah penilaian yang ditentukan guru, ditampilkan sebagai Tugas 1, Tugas 2, dan seterusnya.
- Siswa wajib mengumpulkan Tugas 1 sebelum dapat mengerjakan Tugas 2. Tugas berikutnya terbuka setelah tugas sebelumnya dikumpulkan, tidak perlu menunggu nilai guru atau ketuntasan.
- ATP, Bab, Submateri, Aktivitas, dan Rencana Penilaian bertingkat tidak lagi menjadi model/form yang harus diisi guru pada alur baru.
- Penyederhanaan tidak berarti langsung menghapus tabel/data lama. Migrasi dan pemetaan data harus diselesaikan lebih dahulu.

## 2. Pemahaman konteks implementasi sekarang

Kode saat ini memiliki `LearningElement` dengan relasi TP dan ATP; `LearningObjective` terhubung ke elemen, ATP, Bab, topik, kelas, serta asesmen. Asesmen dan TP menggunakan relasi many-to-many melalui `assessment_tp`. Tugas upload sudah tersedia melalui `Assignment`/`AssignmentSubmission`, tetapi tugas saat ini ditautkan ke sesi KBM.

Karena itu, menambah formulir CP/TP saja belum cukup. Perubahan harus menyelaraskan halaman perangkat, tugas siswa, sesi KBM, dan sumber nilai agar tidak ada dua penilaian berbeda untuk tugas yang sama.

## 3. Struktur yang diusulkan

```text
Guru + Mata Pelajaran + Tahun Ajaran/Semester
└── CP A: uraian capaian pembelajaran
    ├── Materi CP
    │   ├── Materi A1: judul + isi/tautan/lampiran
    │   └── Materi A2: judul + isi/tautan/lampiran
    ├── TP 1: tujuan pembelajaran
    │   ├── Tugas 1
    │   ├── Tugas 2 — terbuka setelah Tugas 1 dikumpulkan
    │   └── Tugas 3 — terbuka setelah Tugas 2 dikumpulkan
    └── TP 2: tujuan pembelajaran
        ├── Tugas 1
        └── Tugas 2
```

Materi melekat ke CP, bukan wajib melalui Bab/ATP. Sebuah TP boleh mereferensikan satu atau beberapa materi dari CP yang sama agar hubungan materi dan tujuan tetap jelas tanpa hierarki tambahan.

Usulan cakupan: perangkat disusun guru per mapel/semester, kemudian ditugaskan ke kelas yang diampu. Ketentuan berbagi perangkat lintas guru dan lintas semester perlu dikonfirmasi sebelum pembangunan.

## 4. Alur guru

1. Buka menu **Perangkat Pembelajaran** sebagai pengganti alur pemetaan kompleks.
2. Pilih mapel, kelas sasaran, tahun ajaran dan semester.
3. Tambah CP: kode/judul ringkas dan uraian capaian.
4. Tambahkan materi pada CP sebanyak diperlukan.
5. Tambahkan TP di bawah CP dan pilih materi terkait bila diperlukan.
6. Isi **Jumlah Penilaian**, misalnya 3. Sistem membuat tiga slot draft, bukan tiga nilai siswa.
7. Lengkapi tiap slot: judul default Tugas 1/2/3, instruksi, deadline jika diperlukan, jenis/ukuran file yang diizinkan, dan publikasi.
8. Pratinjau tampilan siswa dan publikasikan setelah seluruh slot yang diperlukan siap.
9. Pantau pengumpulan, beri nilai dan feedback menggunakan alur tugas yang sama, tanpa mengisi nilai duplikat pada formulir asesmen lain.
10. Tinjau nilai per tugas dan rekap per TP.

Usulan: jumlah penilaian minimal 1 untuk TP yang dipublikasikan. Draft boleh belum lengkap. Perubahan jumlah tugas yang sudah memiliki pengumpulan harus dibatasi, bukan menghapus pekerjaan siswa.

## 5. Alur siswa dan kunci urutan

1. Buka daftar CP mapel/kelas, baca materi yang disediakan.
2. Buka TP; sistem menampilkan semua tugas beserta status dan alasan penguncian.
3. Tugas 1 dapat dikerjakan jika sudah dipublikasikan dan masih menerima pengumpulan.
4. Tugas 2 hanya dapat dikerjakan setelah pengumpulan Tugas 1 berhasil tersimpan di server.
5. Setelah Tugas 2 dikumpulkan, Tugas 3 terbuka, dan seterusnya dalam TP yang sama.
6. Penilaian/feedback guru tampil pada masing-masing tugas.

Urutan berlaku per siswa dan per TP dalam konteks kelas/semester. Urutan ini tidak otomatis mewajibkan seluruh TP 1 selesai sebelum TP 2; penguncian lintas TP tidak diminta.

### Aturan backend wajib

- Mengunggah/memilih file di browser belum dihitung sebagai pengumpulan.
- Setiap GET detail dan POST submit harus memeriksa hak akses serta prasyarat dari server; menonaktifkan tombol di Vue saja tidak cukup.
- Tugas berikutnya tetap terkunci jika tugas sebelumnya masih draft/belum dipublikasikan, atau belum ada bukti pengumpulan sah.
- Pengiriman langsung melalui API/URL tidak boleh melewati urutan.
- Gunakan transaksi dan unique constraint untuk mencegah pengumpulan ganda akibat klik ulang/request paralel.

### Keputusan teknis yang diusulkan untuk ditinjau

- Bukti pembuka adalah pengumpulan sah pertama (`first_submitted_at`), bukan status nilai saat ini. Jika guru kemudian menolak tugas sebelumnya, tugas berikutnya tidak otomatis dikunci ulang dan pengumpulan yang sudah ada tidak dihapus.
- Tugas yang ditolak dapat dikirim ulang mengikuti aturan deadline; kebijakan dispensasi/perpanjangan deadline memerlukan keputusan tambahan.
- Materi CP dapat dibaca tanpa harus menyelesaikan tugas. Penjadwalan/penguncian materi bukan bagian kebutuhan awal.

## 6. Rencana data

Nama tabel baru berikut bersifat usulan; audit schema aktual dilakukan sebelum migration.

| Komponen | Rencana |
| --- | --- |
| CP | Entitas eksplisit: pemilik guru, mapel, periode, kode, uraian, urutan, status draft/publikasi |
| TP | Relasi CP, uraian, urutan, target jumlah penilaian; pertahankan ID TP lama jika pemetaan aman |
| Materi CP | Relasi CP, judul, isi/tautan/lampiran, urutan; gunakan ulang fasilitas penyimpanan materi bila sesuai |
| TP–Materi | Relasi opsional untuk memilih materi dari CP yang sama |
| Slot tugas TP | TP, nomor urut, judul, instruksi; unique `(tp_id, sequence)` |
| Tugas kelas | Penugasan slot ke kelas/periode dengan deadline/status publikasi; sesi KBM menjadi tautan opsional |
| Pengumpulan | Pertahankan model submission; tambah jejak pengumpulan sah pertama bila dibutuhkan |
| Nilai | Nilai dan feedback pada submission; proyeksi rekap TP tanpa input ganda |

Pilih satu sumber kebenaran tugas. Slot template dan publikasi kelas dipisah bila satu perangkat dipakai beberapa kelas; jangan membuat urutan global antarkelas atau memakai satu deadline untuk semua kelas tanpa sengaja.

Tidak menetapkan bahwa `LearningElement` otomatis sama dengan CP. Periksa apakah kolom/deskripsinya benar-benar menyimpan CP atau hanya nama elemen; migrasi harus mempertahankan makna data.

## 7. Integrasi sesi KBM dan nilai

- Guru dapat memilih materi/TP/tugas yang sudah disusun ketika membuka sesi KBM.
- Satu tugas tidak dibuat ulang hanya karena dipakai pada sesi lain.
- Daftar tugas siswa menampilkan tugas perangkat yang dipublikasikan untuk kelasnya, tidak bergantung semata pada sesi aktif.
- Rekap menampilkan tugas ke-1, ke-2, dan seterusnya di bawah masing-masing TP.
- Keputusan: nilai TP menggunakan rata-rata aritmetika nilai penilaian SUMATIF yang memetakan TP tersebut, tanpa bobot berbeda antar-penilaian. Tugas latihan FORMATIF dipantau terpisah dan tidak menjadi pembilang maupun penyebut nilai rapor. Tidak ada formulir pengaturan bobot tugas dalam alur baru.
- Rata-rata sementara TP = jumlah nilai tugas yang sudah dinilai / jumlah tugas yang sudah dinilai. Nilai 0 yang benar-benar diberikan guru ikut dihitung; nilai kosong tidak dianggap 0. Jika belum ada nilai, tampilkan `Belum dinilai`, bukan angka 0.
- Nilai TP berstatus final jika seluruh tugas wajib yang dipublikasikan untuk TP tersebut sudah dinilai; sebelum itu tampilkan label `Sementara` dan kelengkapan penilaian. Target slot yang belum dipublikasikan tetap ditandai sebagai perangkat belum lengkap, tidak disembunyikan dari monitoring.
- Usulan rekap CP menggunakan rata-rata nilai TP; rekap mapel menggunakan rata-rata nilai TP dalam kelas/periode (bukan rata-rata CP, agar CP dengan jumlah TP berbeda tidak mengubah bobot TP secara tidak sengaja). Semua TP berbobot sama. Cakupan rekap ini bukan keputusan menghapus komponen rapor lain yang sudah ada.
- Aturan remedial dan kontribusi rekap ini ke nilai akhir/rapor yang sudah ada masih perlu disepakati sebelum mengganti `GradingService`.
- Ujian live/bank soal tidak dihapus otomatis. Jika ingin dipakai sebagai salah satu jenis penilaian TP, perlu pemetaan tambahan; rilis awal dapat berfokus pada tugas upload yang sudah ada.

### 7.1 Monitoring progres nilai wali kelas dan admin kurikulum

Kebutuhan disepakati: wali kelas dan admin kurikulum dapat memonitor progres pengumpulan serta penilaian melalui akun masing-masing, tanpa mengambil alih kewenangan penilaian guru mapel.

**Wali kelas:** menu `Monitoring Pembelajaran & Nilai` untuk kelas perwaliannya saja. Dapat melihat semua mapel pada kelas tersebut, lalu menelusuri CP → TP → tugas → siswa, termasuk siswa yang belum mengumpulkan dan tugas yang sudah dikumpulkan tetapi belum dinilai.

**Admin kurikulum:** monitoring lintas kelas/mapel/guru pada periode yang menjadi kewenangannya. Filter tahun ajaran, semester, kelas, mapel, guru, CP, TP, dan status kelengkapan. Akun admin yang diberi kewenangan kurikulum menggunakan permission server-side; jangan menganggap semua admin atau semua guru otomatis berhak mengakses monitoring seluruh sekolah. Kode saat ini hanya memiliki role utama ADMIN/TEACHER/STUDENT, sehingga pemetaan kewenangan admin kurikulum perlu ditambahkan atau diintegrasikan ke mekanisme otorisasi yang tersedia.

**Informasi pada dashboard:**

- Kelengkapan perangkat: jumlah CP/TP/materi, target slot penilaian, slot yang sudah dilengkapi dan dipublikasikan.
- Progres per siswa per TP: jumlah tugas wajib, sudah dikumpulkan, belum dikumpulkan, perlu perbaikan, sudah dinilai, dan menunggu penilaian.
- Progres pengumpulan = jumlah tugas berbeda yang pernah memiliki pengumpulan sah / jumlah tugas wajib yang dipublikasikan untuk siswa tersebut. Kirim ulang tidak menambah hitungan.
- Progres penilaian = jumlah tugas wajib dengan nilai aktif / jumlah tugas wajib yang dipublikasikan. Nilai 0 termasuk sudah dinilai; pengumpulan yang perlu perbaikan ditandai terpisah.
- Rata-rata TP beserta label sementara/final dan kelengkapan nilai; hindari kesan bahwa rata-rata tinggi berarti seluruh tugas sudah selesai.
- Jika belum ada tugas dipublikasikan, tampilkan `Belum ada tugas`, bukan persentase 0/100 yang menyesatkan.
- Ringkasan kelas/mapel/guru memakai pasangan siswa–tugas wajib sebagai denominator, bukan rata-rata persentase baris dengan jumlah tugas berbeda. Tampilkan total pembilang/penyebut agar dapat diaudit.
- Drill-down tabel siswa × tugas, nilai tiap tugas, rata-rata TP, status, serta waktu pembaruan terakhir.
- Export rekap sesuai filter dan cakupan akses; gunakan aturan hitung yang sama dengan layar.

**Alur pembaruan:** guru mempublikasikan tugas → siswa mengumpulkan → progres pengumpulan diperbarui → guru memberi/merevisi nilai → rata-rata serta progres penilaian diperbarui → wali kelas/admin kurikulum melihat data terbaru saat refresh/polling. Gunakan satu layanan agregasi backend dan invalidasi cache setelah perubahan; jangan menjanjikan WebSocket/realtime tanpa implementasi.

**Batas akses:** monitoring bersifat baca-saja. Wali kelas/admin kurikulum tidak boleh mengubah nilai guru melalui endpoint monitoring. Filter URL, API, export, dan unduhan lampiran harus mematuhi policy yang sama; akses lampiran tidak otomatis dibuka hanya karena pengguna boleh melihat rekap. Simpan histori perubahan nilai (penilai, waktu, nilai sebelum/sesudah) untuk penelusuran.

## 8. Penyederhanaan menu dan transisi data

### Dihapus dari alur pengisian baru

- Wizard/form ATP → Bab → Submateri → Aktivitas.
- Rencana penilaian bertingkat yang menggandakan slot tugas TP.
- Pemilihan model perangkat berbeda yang membuat guru harus mempelajari beberapa alur.

### Tetap dipertahankan

- Master guru, kelas, mapel; mode operasional KBM Sederhana/Pro; presensi; perwalian; laporan yang tidak bergantung pada model perangkat lama.
- Data historis, materi, pengumpulan, nilai, dan laporan lama sampai migrasi terverifikasi.
- Tema terang/gelap tidak terkait perubahan ini.

### Migrasi aman

1. Backup SQL dan berkas upload, uji pada salinan database.
2. Inventarisasi CP/elemen, TP, ATP, Bab, topik, materi, asesmen, nilai, dan tugas lama beserta jumlah serta relasinya.
3. Buat pemetaan CP–TP–materi; tandai data ambigu untuk ditinjau guru/admin, jangan menebak hubungan berdasarkan urutan ID.
4. Tambahkan schema baru secara additive dan skrip migrasi yang dapat dijalankan ulang secara aman.
5. Data tugas lama tanpa urutan tetap tersedia sebagai arsip atau tugas legacy; jangan memaksakan prasyarat baru secara retroaktif.
6. Rekonsiliasi jumlah data, kepemilikan, berkas dan nilai sebelum cutover.
7. Alihkan UI/route ke alur baru. Buat endpoint tulis lama read-only/nonaktif setelah dependensinya dipindahkan.
8. Hapus tabel/model lama hanya pada tahap pembersihan terpisah setelah persetujuan dan arsip/rollback tersedia.

## 9. Tahapan implementasi

### Tahap A — Audit dan kontrak perilaku

- Audit schema, alur tugas, penilaian dan semua dependensi model perangkat lama.
- Sepakati agregasi nilai, jenis jawaban, cakupan kelas/periode dan aturan penolakan/deadline.
- Perbaiki database testing terisolasi: suite saat ini gagal karena schema SQLite belum disiapkan.
- Tambahkan tes gagal untuk urutan tugas sebelum implementasi fitur.

### Tahap B — Backend additive

- Migration, model/relasi, policy kepemilikan guru dan akses siswa kelas.
- CRUD CP, materi, TP dan slot penilaian.
- Layanan publish kelas dan pemeriksaan prerequisite terpusat.
- Integrasikan pengumpulan/penilaian yang ada, validasi upload dan transaksi.

### Tahap C — UI guru dan siswa

- Halaman perangkat ringkas berbasis kartu/daftar CP → materi/TP → tugas.
- Pembentukan slot dari jumlah penilaian, edit draft, publikasi, pratinjau siswa.
- Badge terkunci/tersedia/terkirim/dinilai/perlu perbaikan dengan alasan jelas.
- Tampilan mobile serta tema terang/gelap.

### Tahap D — Rekap, migrasi dan cutover

- Hubungkan sesi KBM serta dashboard monitoring wali kelas dan admin kurikulum sesuai bagian 7.1.
- Implementasikan layanan agregasi rata-rata tanpa bobot, progres pengumpulan/penilaian, drill-down, filter, export, histori revisi dan pembatasan akses server-side.
- Integrasikan nilai berdasarkan aturan yang disepakati.
- Jalankan migrasi salinan, rekonsiliasi dan uji penerimaan guru.
- Deploy setelah backup; pantau error; sediakan rollback aplikasi beserta pemetaan data baru.

### Tahap E — Pembersihan

- Hilangkan menu dan endpoint tulis perangkat lama.
- Arsipkan struktur lama sebelum penghapusan permanen.
- Perbarui juknis serta panduan guru.

## 10. Skenario pengujian dan kriteria selesai

- CP memiliki beberapa materi dan beberapa TP; hanya guru pemilik/yang berwenang boleh mengubahnya.
- TP dengan jumlah 3 menghasilkan tepat 3 slot berurutan tanpa duplikasi.
- Siswa A tidak bisa membuka/mengirim Tugas 2 sebelum mengumpulkan Tugas 1, termasuk melalui request manual.
- Setelah pengumpulan Tugas 1 berhasil, Tugas 2 terbuka tanpa menunggu nilai.
- Pengumpulan siswa A tidak membuka tugas siswa B; tugas kelas lain/semester lain tetap terlindungi.
- Tugas draft, file hilang, ekstensi salah, ukuran berlebih, deadline lewat dan request paralel ditangani tanpa error 500 atau bypass.
- Nilai kosong berbeda dari nilai 0; penilaian ulang tidak menggandakan hasil.
- Rata-rata tanpa bobot dihitung konsisten; kondisi tanpa nilai tidak membagi dengan nol; rata-rata belum lengkap berlabel sementara.
- Wali kelas hanya dapat memonitor kelas perwaliannya; admin kurikulum hanya cakupan yang diizinkan, termasuk endpoint API dan export.
- Publikasi, pengumpulan, penolakan, kirim ulang dan revisi nilai memperbarui progres tanpa hitungan ganda; nilai nol masuk progres sudah dinilai.
- Angka dashboard, drill-down dan export cocok; kelompok dengan jumlah tugas berbeda menggunakan denominator pasangan siswa–tugas wajib.
- Monitoring tidak memberikan hak edit nilai atau akses berkas di luar izin pengguna.
- Pengurangan jumlah slot tidak menghapus pengumpulan/nilai; pengubahan urutan setelah publikasi dibatasi.
- Data legacy tetap terbaca dan total rekonsiliasi sesuai sebelum/sesudah migrasi.
- Alur guru → publikasi → siswa mengumpulkan berurutan → guru menilai → rekap diuji end-to-end.
- Build dan tes lulus pada database terisolasi, termasuk mobile serta dua tema.

## 11. Batasan dan masalah kode saat ini yang terkait

- `Siswa/AssignmentController::submit` membuat validator tetapi belum terlihat menjalankan validasi sebelum membaca file. Perbaiki sebelum menambahkan prerequisite.
- Route statis `/siswa/tugas/riwayat` dideklarasikan setelah `/{assignment}`; perlu tes dan urutan route yang aman.
- Pengujian end-to-end terautentikasi belum tuntas pada audit sebelumnya. Jangan menyebut rancangan ini sudah siap produksi.

## 12. Keputusan yang masih diperlukan

1. Sudah diputuskan: nilai TP memakai rata-rata tanpa bobot tugas. Yang masih perlu ditetapkan adalah aturan remedial dan kontribusinya ke rapor lama.
2. Rilis awal cukup upload file, atau perlu jawaban teks/tautan dan input nilai manual guru?
3. Apakah perangkat dapat dipakai lintas kelas yang diampu guru, dengan deadline per kelas?
4. Setujukah tugas berikutnya tetap terbuka jika tugas sebelumnya kemudian ditolak?
5. Apakah penilaian TP hanya tugas, atau ujian live juga perlu masuk pada rilis awal?

## 13. Penyempurnaan profesional mengacu pada panduan asesmen

Bagian ini merupakan revisi rancangan berdasarkan permintaan penyempurnaan. Jika istilah `tugas` pada bagian sebelumnya ambigu, aturan di bagian ini menjadi acuan: tugas adalah bentuk kegiatan, sedangkan formatif/sumatif adalah fungsi asesmen. Keputusan rata-rata tetap dipertahankan khusus untuk bukti sumatif. Tidak semua unggahan siswa otomatis dihitung sebagai nilai rapor.

### Rujukan dan batas klaim

Panduan Pembelajaran dan Asesmen edisi revisi 2025, BSKAP Kemendikdasmen:
https://kurikulum.kemendikdasmen.go.id/file/1755668120_manage_file.pdf

Dokumen rujukan Ruang GTK:
https://guru.kemendikdasmen.go.id/dokumen/P3J9R5eDYQ?parentCategory=Pengelolaan+Pembelajaran

Panduan menjelaskan fungsi formatif sebagai umpan balik, pemisahan formatif dari sumatif untuk nilai akhir, asesmen sumatif untuk satu atau beberapa TP, keluwesan pengolahan hasil, serta asesmen akhir semester yang bersifat pilihan berdasarkan kecukupan bukti. Rata-rata bukan satu-satunya metode resmi; pilihan rata-rata di aplikasi merupakan kebijakan rancangan sesuai kebutuhan pengguna dan perlu divalidasi tim kurikulum terhadap karakter mapel/TP. Urutan upload bukan bukti penguasaan kompetensi. Rancangan ini tidak mengklaim sertifikasi atau kepatuhan menyeluruh terhadap seluruh kebijakan pendidikan.

### A. Struktur CP–TP tetap sederhana

- Guru memilih mapel, fase dan periode. CP merupakan acuan capaian akhir fase, bukan daftar target tugas harian atau target yang otomatis harus selesai satu semester.
- Simpan teks CP dan sumber/versi acuannya. Sekolah/guru dapat memasukkan acuan yang tepat; jangan membuat klaim CP resmi melalui generasi otomatis yang tidak diverifikasi.
- Satu CP memiliki materi dan TP; setiap TP memuat uraian serta kriteria keberhasilan yang ringkas (KKTP).
- Hilangkan kewajiban mengisi model/form ATP/Bab/Submateri berlapis. Tetap sediakan urutan TP sebagai alur pembelajaran tanpa mewajibkan dokumen ATP terpisah.
- Bedakan `jumlah penilaian sumatif` dari `latihan formatif tambahan`. Sistem membuat slot sumatif sesuai jumlah yang diisi guru; latihan tidak mengubah target penilaian sumatif.

### B. Dua fungsi asesmen, satu pengalaman guru

| Fungsi | Tujuan | Bentuk | Kontribusi nilai akademik |
| --- | --- | --- | --- |
| Formatif | Asesmen awal, latihan, diagnosis kebutuhan, feedback | Observasi, kuis, tugas, refleksi, praktik | Tidak masuk rata-rata nilai rapor |
| Sumatif | Bukti ketercapaian satu/beberapa TP | Tugas, tes, praktik, produk, projek, presentasi | Masuk rata-rata TP sesuai pemetaan |

Guru melihat satu daftar kegiatan per TP dengan label `Latihan` atau `Penilaian`. Fungsi harus dipilih secara sadar sebelum publikasi; jangan otomatis menganggap seluruh tugas sebagai sumatif demi memenuhi rata-rata. Setelah pengumpulan dimulai, perubahan fungsi memerlukan kontrol dan histori agar nilai tidak berubah diam-diam.

Perluas bentuk bukti secara bertahap: upload berkas, teks/tautan, dan observasi/praktik dengan rubrik serta input guru. Untuk praktik yang tidak dikirim siswa, bukti dicatat/disahkan guru; siswa tidak boleh membuka prasyarat sendiri dengan menandai selesai. Semua bentuk memakai satu sumber data asesmen, bukan dihitung kembali sebagai kategori tugas terpisah.

### C. KKTP dan rubrik sederhana

- Setiap TP mempunyai indikator yang dapat diamati dan deskripsi kriteria ketercapaian. Jangan mengganti KKM dengan satu angka bernama KKTP tanpa deskripsi kompetensi.
- Guru dapat menggunakan rubrik ringkas dan menyimpan skor serta feedback. Indikator/rubrik berkaitan dengan TP, bukan menambah hierarki perangkat baru.
- Status ketercapaian ditentukan dari bukti terhadap kriteria; keterlambatan upload atau persentase pengumpulan tidak otomatis menentukan kompetensi.
- Nilai rata-rata adalah ringkasan angka; jika ada kriteria esensial belum tercapai, informasi tersebut tetap tampil meskipun rata-rata tinggi.

### D. Pengolahan nilai tanpa hitung ganda

1. Nilai TP = rata-rata bukti SUMATIF bernilai sah yang dipetakan ke TP itu. Nilai kosong bukan nol; nol sah tetap dihitung. Tampilkan jumlah penilaian selesai dibanding target, dan label sementara sampai bukti wajib lengkap.
2. Nilai mapel periode = rata-rata nilai TP yang termasuk lingkup pelaporan, dengan status belum lengkap bila masih ada TP/bukti wajib yang belum dinilai. Jangan menerbitkan nilai final diam-diam dari subset yang menguntungkan.
3. Rekap CP adalah rata-rata TP untuk monitoring; jangan menjadikan rata-rata CP sebagai lapisan bobot tidak sengaja pada nilai mapel.
4. Simpan presisi perhitungan; pembulatan hanya pada tampilan/hasil akhir sesuai kebijakan sekolah.
5. Jika satu asesmen meliputi beberapa TP, simpan skor per TP melalui rubrik/pemetaan. Jangan menyalin satu skor total ke semua TP tanpa bukti pengukuran.
6. STS/SAS dapat digunakan jika sekolah memerlukan bukti tambahan; bukan komponen wajib aplikasi dan tidak otomatis mendapat bobot khusus. Petakan hasilnya ke TP yang diukur, tanpa penambahan ulang pada rumus rapor.
7. Kehadiran, keterlambatan, perilaku dan progres upload ditampilkan terpisah dari nilai akademik. Kokurikuler/P5 dan ekstrakurikuler tidak dicampur menjadi rata-rata intrakurikuler mapel.
8. Pada cutover model baru, rumus lama yang mencampur absensi, formatif, tugas, STS dan SAS tidak berjalan bersamaan. Pertahankan laporan historis dan versi kebijakan per periode; peralihan harus disetujui tim kurikulum.

### E. Tugas berurutan dan tindak lanjut

- Pertahankan keputusan pengguna: Tugas 2 terbuka setelah pengumpulan sah Tugas 1, tanpa menunggu nilai.
- Label UI menyebut ini `prasyarat pengerjaan`, bukan `sudah menguasai TP`.
- Latihan tambahan yang tidak wajib tidak boleh menyandera urutan penilaian; urutan wajib harus dinyatakan eksplisit sebelum publikasi.
- Sediakan pendampingan/remedial berdasarkan indikator yang belum tercapai dan pengayaan bagi siswa yang siap.
- Simpan setiap percobaan, feedback dan nilai sebelum/sesudah remedial. Pemilihan bukti nilai setelah remedial mengikuti kebijakan sekolah yang eksplisit; jangan otomatis mengambil nilai tertinggi atau menimpa histori.
- Usulan dispensasi pembukaan tugas oleh guru berwenang untuk kondisi khusus, dengan alasan dan audit log; bukan bypass umum siswa.

### F. Monitoring yang memisahkan aktivitas dan capaian

Wali kelas dan admin kurikulum tetap mengikuti cakupan akses bagian 7.1. Tambahkan tiga panel yang tidak digabung menjadi satu persentase:

1. Aktivitas: tugas wajib sudah/belum dikumpulkan, keterlambatan, perbaikan.
2. Penilaian: bukti sumatif sudah/belum dinilai, rata-rata sementara, kelengkapan target penilaian.
3. Kompetensi: TP/kriteria tercapai, perlu penguatan, belum cukup bukti, tindak lanjut dan perkembangan setelah remedial.

Filter dan drill-down menunjukkan guru/mapel/periode, CP, TP, bukti, rubrik dan feedback sesuai izin. Ringkasan tidak menggunakan warna merah semata untuk menghukum siswa yang belum mengumpulkan; bedakan kekurangan bukti, keterlambatan dan kesulitan kompetensi.

### G. Pelaporan profesional

- Guru mapel meninjau nilai dan deskripsi capaian yang sudah dikuasai/perlu penguatan dengan bahasa positif.
- Sistem boleh menyusun draft deskripsi dari TP/rubrik, tetapi guru wajib meninjaunya; jangan hanya menebak narasi dari angka tertinggi/terendah.
- Tambahkan alur draft → ditinjau → disahkan oleh pihak berwenang → dikunci sesuai kebijakan sekolah, berikut pembukaan kembali dengan alasan.
- Ekspor menyertakan periode, status kelengkapan, versi kebijakan dan waktu data agar laporan sementara tidak disalahartikan final.

### H. Tambahan implementasi dan tes wajib

- Tambah fungsi asesmen, jenis bukti, KKTP/rubrik, skor per TP, versi kebijakan, histori remedial/revisi dan otorisasi peninjauan.
- Buat pengujian yang membuktikan formatif/absensi tidak masuk nilai akademik dan asesmen yang sama tidak dihitung dua kali.
- Uji sumatif lintas TP, nilai nol/kosong, pembulatan, bukti tidak lengkap, remedial, finalisasi dan perubahan setelah terkunci.
- Uji bahwa hak monitoring tidak memberikan hak mengedit nilai, mengesahkan rapor, atau mengunduh semua lampiran.
- Lakukan validasi rancangan bersama tim kurikulum sekolah sebelum implementasi dan finalisasi rumus. Dokumen ini merancang aplikasi, bukan menetapkan kebijakan akademik sekolah secara sepihak.

Tidak ada perubahan schema, penghapusan model, atau migrasi database yang dijalankan saat menyusun dokumen ini.
