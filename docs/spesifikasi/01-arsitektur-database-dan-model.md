# 01. Spesifikasi Arsitektur Database & Model

## 1. Data Master & Pengguna
- **`users`**: `id`, `name`, `email`, `password`, `role` (`ADMIN`, `TEACHER`, `STUDENT`), `id_guru`, `id_siswa`, `can_monitor_curriculum` (boolean), `monitoring_class_ids` (JSON), `permissions` (JSON nullable: `none` / `read` / `write` per modul; `null` = Super Admin).
- **`teachers`**: `id_guru`, `nama_guru`, `kode_guru`, `no_wa`, `shift_pagi`, `shift_siang`, `hari_tersedia`, `hari_tersedia_pagi` (JSON), `hari_tersedia_siang` (JSON), `min_jp`, `max_jp`, `piket_pagi`, `piket_siang`, `is_active`, `is_honorer` (boolean), `is_struktural` (boolean), `struktural_level` (`1` = Pimpinan non-kuesioner, `2` = Waka/Kaprog), `jabatan_struktural`.
- **`subjects`**: `id_mapel`, `nama_mapel` (singkat untuk UI harian), `nama_resmi_rapor` (lengkap untuk Leger/Rapor), `kategori_mapel`, `tingkat`, `jurusan`, `kkm`, `is_active`.
- **`classes`**: `id_kelas`, `nama_kelas`, `tingkat` (`X`/`XI`/`XII`), `shift_operasional` (`PAGI`/`SIANG`), `id_guru_wali`, `cctv_url`, `allow_student_backfill_attendance` (boolean), `is_active`.
- **`students`**: `id_siswa`, `nis`, `nisn`, `nama_siswa`, `id_kelas`, `status_siswa` (`AKTIF`, `PINDAH`, `MENGUNDURKAN_DIRI`, `DIKELUARKAN`, `LULUS`), `is_petugas_absen` (boolean), `tanggal_masuk`, `tanggal_keluar`, `alasan_keluar`, `nomor_surat_mutasi`.
- **`student_class_histories`**: `id_siswa`, `id_kelas`, `nama_kelas_snapshot`, `academic_year`, `status` (`AKTIF`, `NAIK_KELAS`, `TINGGAL_KELAS`, `LULUS`), `catatan`, `recorded_by`.

## 2. Alokasi, Jadwal, & Pengaturan
- **`class_subjects`**: `id_class_subject`, `id_kelas`, `id_mapel`, `durasi_jp`, `id_guru_mutlak`.
- **`class_subject_teacher_histories`**: `id_class_subject`, `id_guru_lama`, `id_guru_baru`, `tanggal_efektif`, `alasan`, `handover_cp_tp`, `recorded_by`.
- **`jp_schedules`**: `shift`, `hari`, `jam_ke`, `waktu_mulai`, `waktu_selesai`, `is_kbm` (boolean), `keterangan`.
- **`timetable`**: `id_class_subject`, `id_guru`, `hari`, `jam_ke`, `is_fallback`.
- **`app_settings`**: `operation_mode` (`SIMPLE`/`PRO`), `require_student_qr_validation` (boolean), `academic_year`, `active_semester` (`GANJIL`/`GENAP`), `kelas_xii_end_date` (date nullable), `sitab_api_key`, `default_sync_mode`.
- **`events`**: `nama_event`, `tanggal`, `target_shift`, `jam_ke` (JSON), `target_kelas` (JSON).

## 3. KBM, Kehadiran, & Izin Guru
- **`kbm_sessions`**: `tanggal`, `id_kelas`, `id_mapel`, `id_timetable`, `id_guru_terjadwal`, `id_guru_aktual`, `jam_ke`, `mode_sesi` (`SIMPLE`/`PRO`), `status_sesi` (`PENDING`, `SCANNING`, `AKTIF`, `SELESAI`), `status_guru` (`PENDING`, `HADIR`, `TERLAMBAT`, `ALPA`, `DISPENSASI`), `materi_log`, `id_cp`, `id_tp`, `id_cp_material`, `id_tugas_fokus`.
- **`student_daily_attendances`**: `id_siswa`, `id_kelas`, `tanggal`, `status` (`HADIR`, `SAKIT`, `IZIN`, `ALPA`), `is_terlambat`, `waktu_datang`, `keterangan`, `recorded_by_role` (`PETUGAS_SISWA`, `WALI_KELAS`, `PIKET`, `GURU`), `is_locked_walas`.
- **`student_attendances`**: `id_kbm_session`, `id_siswa`, `status`, `metode` (`SYSTEM`, `SCAN_QR`, `MANUAL_GURU`).
- **`attendance_anomalies`**: Deteksi siswa `HADIR` di absen harian/sesi awal namun `ALPA` di sesi berikutnya (`BOLOS_SESI`).
- **`class_daily_links`**: `id_kelas`, `tanggal`, `share_token`, `foto_kegiatan_pagi` (JSON), `catatan_pagi`, `is_active`, `show_ranking`.
- **`teacher_leave_requests`**: `id_guru`, `jenis` (`SAKIT`/`IZIN`), `tanggal_mulai`, `tanggal_selesai`, `alasan`, `foto_bukti`, `status` (`PENDING`, `APPROVED`, `REJECTED`), `catatan_kurikulum`, `approved_by`, `approved_at`.

## 4. Kurikulum CP–TP, Tugas, Nilai, & Kuesioner
- **`curriculum_cps`**, **`cp_materials`**, **`learning_objectives`**, **`tp_assessment_slots`**.
- **`assignments`**, **`assignment_submissions`**, **`assignment_submission_histories`**, **`assignment_unlock_dispensations`**, **`submission_tp_scores`**.
- **`assessments`**, **`student_assessment_scores`**, **`report_cards`**, **`school_grading_configs`**.
- **`questionnaires`** (`tipe`: `GURU_MAPEL`, `WALI_KELAS`, `REKAN_SEJAWAT`; `public_token`), **`questionnaire_questions`**, **`questionnaire_responses`** (`respondent_type`: `SISWA`/`ORANG_TUA`, `parent_name`), **`peer_assessment_responses`**.
