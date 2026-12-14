# 05. Panduan Siswa, Petugas Absen Kelas, & Wali Murid

---

## A. Panduan Siswa (`/siswa/...`)
1. **Login:** Masuk melalui jalur **Siswa** menggunakan **NIS** dan password Anda.
2. **Alur Belajar & Tugas (`/siswa/tugas`):**
   - Buka mata pelajaran untuk melihat **CP, Materi Ajar, dan Daftar Tugas / Ulangan**.
   - Tugas berurutan mengharuskan Anda menyelesaikan tugas/slot sebelumnya sebelum tugas berikutnya terbuka.
   - Unggah file sesuai format yang diizinkan (PDF, DOC, JPG, PNG, dll.) sebelum batas waktu (*deadline*).
3. **Scan QR KBM (`/siswa/scan-qr`):** Jika fitur Scan QR diaktifkan sekolah, scan QR yang ditampilkan guru di kelas saat sesi KBM dimulai.
4. **Kuesioner Evaluasi (`/siswa/kuesioner`):** Saat kuesioner **Guru Mapel** atau **Wali Kelas** aktif, berikan penilaian bintang (1–5) dan masukan yang membangun.

---

## B. Panduan Khusus Petugas Absen Kelas (`/siswa/absen-harian`)
*(Hanya tampil bagi 1–2 siswa yang ditunjuk oleh Wali Kelas.)*

1. **Wajib Foto Selfie Kelas (Hari Ini):**
   - Sebelum menyimpan absensi hari ini, klik **🤳 Ambil / Unggah Foto Selfie Kelas** bersama teman sekelas (maksimal 3 foto) dan isi keterangan kegiatan pagi jika perlu.
   - Tombol **Simpan Absen** baru aktif setelah minimal 1 foto selfie terunggah.
2. **Input Kehadiran:**
   - Seluruh teman sekelas otomatis berstatus **HADIR**. Cukup ubah siswa yang tidak hadir menjadi **SAKIT**, **IZIN**, atau **ALPA**.
   - Status siswa yang sudah dikoreksi Wali Kelas atau dicatat Terlambat oleh Piket otomatis terkunci (`🔒`) dan tidak dapat diubah.
3. **Bagikan ke Grup WA Wali Murid:**
   - Setelah menyimpan absensi, klik **💬 Share ke Grup WA Wali Murid**.
   - Pesan WhatsApp otomatis terisi lengkap dengan **rekap angka, daftar nama siswa Sakit/Izin/Alfa/Terlambat, serta 1 tautan dinamis** (`/pantau-kelas/{token}`).
4. **Absensi Susulan:** Jika Wali Kelas membuka akses susulan sementara, akan muncul pilihan **Tanggal Kelewat** di bagian atas halaman untuk dilengkapi.

---

## C. Panduan Wali Murid (Tanpa Login)
1. **Portal Live Pantau Kelas (`/pantau-kelas/{token}`):**
   - Cukup klik tautan yang dibagikan di grup WA kelas.
   - Orang tua dapat melihat foto kegiatan kelas, daftar kehadiran & keterlambatan hari itu, sesi KBM guru yang sedang berjalan, serta memantau nilai & peringkat (jika diaktifkan Wali Kelas) secara **Read-Only**.
2. **Evaluasi Wali Kelas (`/evaluasi-walas/{token}/{id_kelas}`):**
   - Saat kuesioner **Wali Kelas** dibuka, klik tautan evaluasi kelas dari grup WA, pilih nama putra/putri Anda, isi nama orang tua/wali, berikan rating bintang (1–5), dan kirim masukan.
