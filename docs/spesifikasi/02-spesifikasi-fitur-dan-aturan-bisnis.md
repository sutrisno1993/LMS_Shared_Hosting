# 02. Spesifikasi Fitur & Aturan Bisnis

## 1. Mode Operasional & Validasi Kehadiran Guru
- **Mode Sederhana (`SIMPLE`):** Guru memilih kelas dan mapel yang diampu secara bebas tanpa terikat jam jadwal. Guru tidak dihitung Alfa per sesi apabila tidak membuka sesi.
- **Mode Pro / Expert (`PRO`):** Terikat jadwal JP & Timetable.
- **Toggle Scan QR (`app_settings.require_student_qr_validation`):**
  - Jika `true` (default): `mulaiKbm()` masuk status `SCANNING` dan menunggu siswa scan QR agar guru tercatat `HADIR`.
  - Jika `false`: `mulaiKbm()` langsung mengubah sesi menjadi `AKTIF` dan guru tercatat `HADIR`.

## 2. Sistem Kehadiran Siswa 2 Lapis & Audit Kelewat
- **Lapis 1 (Harian):** Diinput oleh 1–2 siswa **Petugas Absen Kelas** yang ditunjuk Wali Kelas.
  - **Wajib Selfie:** Pengisian hari ini wajib mengunggah minimal 1 foto selfie kelas (`class_daily_links.foto_kegiatan_pagi`).
  - **Template WA Otomatis:** Menghasilkan rekap angka + daftar nama siswa Sakit, Izin, Alfa, Terlambat + 1 tautan dinamis `/pantau-kelas/{token}`.
  - **Piket Auto-Flip:** Jika Piket mencatat siswa terlambat, status `ALPA` otomatis berubah menjadi `HADIR` (`is_terlambat = true`).
  - **Kunci Wali Kelas:** Koreksi Wali Kelas mengunci baris dari overwrite siswa.
  - **Akses Susulan:** Default tertutup (`403` untuk tanggal lampau); dapat dibuka/tutup sementara oleh Wali Kelas (`classes.allow_student_backfill_attendance`).
- **Auto-Fill Guru:** Saat guru menyimpan presensi sesi (`GuruController::simpanPresensi`), siswa yang belum memiliki catatan harian pada tanggal tersebut otomatis diisi ke `student_daily_attendances` (`recorded_by_role = 'GURU'`) tanpa menimpa catatan Piket/Walas/Petugas.
- **Audit Absensi Kelewat (`MissedAttendanceAuditService`):** Menghitung hari efektif Senin–Jumat dikurangi hari libur penuh `events`, menampilkan status live hari ini dan rekap bulanan per kelas.

## 3. Penilaian Kurikulum Merdeka & Leger STS/SAS
- Tugas & ulangan dalam 1 TP mendukung **Sequential Locking** (tugas berikutnya terkunci sampai tugas sebelumnya dikumpulkan, kecuali diberi dispensasi guru).
- Penilaian dipisah antara **Formatif** (umpan balik) dan **Sumatif TP / Cross-TP / STS / SAS**.
- **Formasi Nilai Resmi Sekolah (`GradingService::calculateOfficialMidAndFinal`):**
  - **Mid Semester (Rapor Bayangan):** `(10% × Absensi Sesi) + (60% × NH) + (30% × PTS)`. Nilai Absensi Sesi dihitung dari `student_attendances` dengan aturan hanya `HADIR = 100%` (`SAKIT`/`IZIN`/`ALPA` = `0%`).
  - **Akhir Semester (PAS/SAS):** `(60% × NH) + (15% × PTS) + (25% × PAS)`.
  - **Timeline PTS/PAS (`pts_input_start/end`, `pas_input_start/end`):** Menampilkan peringatan di halaman Nilai Akhir Guru jika di luar rentang tanggal, namun guru tetap dapat menyimpan nilai.
- **Leger Nilai Akhir (`/admin/rapor`):** Menghasilkan matriks Siswa × Mapel untuk periode **STS** dan **SAS**, menggunakan `nama_resmi_rapor ?: nama_mapel`, lengkap dengan jumlah & rata-rata serta ekspor Excel.

## 4. Kuesioner Kinerja & Penilaian Rekan Sejawat
- **`GURU_MAPEL`:** Dinilai oleh siswa yang diajar (mengambil guru dari `ClassSubject` & `Timetable`). Guru **Struktural Level 1** dikecualikan.
- **`WALI_KELAS`:** Dinilai oleh **Murid** (via akun siswa) dan **Orang Tua** (via link publik `/evaluasi-walas/{token}/{id_kelas}` tanpa login, 1 anak 1 respon). Laporan Admin menampilkan breakdown skor Murid vs Orang Tua + Export Excel.
- **`REKAN_SEJAWAT`:** Sistem otomatis memasangkan **3 rekan** secara deterministik & merata dalam kelompok yang sama: **Struktural Lv.2 ↔ Struktural Lv.2**, **Honorer ↔ Honorer**, **Reguler ↔ Reguler**. Struktural Level 1 dikecualikan.

## 5. Izin/Sakit Guru, Minggu Efektif, & Serah Terima Guru
- **Izin/Sakit Guru:** Guru mengajukan dengan foto bukti (`PENDING`). Saat di-ACC Admin Kurikulum, `teacher_attendances` diisi `SAKIT`/`IZIN` dan `kbm_sessions` yang `ALPA`/`PENDING` otomatis diubah ke `DISPENSASI`.
- **Minggu Efektif Otomatis (`EffectiveWeekService`):** Dihitung dari hari kerja Senin–Jumat dikurangi libur penuh `events` (serta dibatasi `kelas_xii_end_date` untuk Tingkat XII Semester Genap).
- **Serah Terima Guru (`handoverTeacher`):** Mencatat riwayat ke `class_subject_teacher_histories`, mengganti pengampu di `class_subjects`, dan memindahkan kepemilikan CP–TP ke guru baru.

## 6. Hak Akses Granular & Storage Modular
- **Manajemen User (`/admin/users`):** Hak akses per bidang (`master_data`, `kurikulum`, `operasional`, `laporan`, `user_management`) dengan level `none`, `read`, atau `write`.
- **Storage Modular (`MediaStorageService`):** Switch `MEDIA_STORAGE_DISK=r2` atau `public` di `.env`, dengan fallback otomatis ke lokal `public` jika R2 gagal.
