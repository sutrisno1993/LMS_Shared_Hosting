# 02 — Panduan Admin: Timeline Penilaian, Monitoring & Ekspor Leger Rapor

Panduan ini digunakan Admin Kurikulum selama semester berjalan hingga masa cetak rapor.

---

## 1. Mengatur Kebijakan Nilai & Timeline PTS / PAS
- **Kebijakan Nilai & Rapor** (`/admin/grade-config`):
  - **Formasi Rapor Bayangan (STS):** `10% Absensi Sesi + 60% NH + 30% PTS`.
  - **Formasi Rapor Akhir (SAS):** `60% NH + 15% PTS + 25% PAS`.
  - **Kebijakan Remedial:** Pilih `BATAS_KKTP`, `NILAI_TERAKHIR`, atau `RATA_RATA`.
- **Timeline Akademik** (`/admin/timeline`):
  - Atur **Tanggal Mulai & Selesai Input Nilai PTS** dan **PAS**, serta batas KBM efektif kelas XII semester 6.
  - Guru yang menginput di luar rentang tanggal akan menerima peringatan timeline.

## 2. Mengelola Perangkat Pembelajaran (Admin)
Menu: **Kurikulum & Pengaturan → Perangkat Pembelajaran** (`/admin/perangkat-pembelajaran`)
- Admin dapat menambah, mengedit, atau mengimpor Excel **CP Umum Fase → Elemen → TP** untuk semua mapel **kapan saja**, walaupun akses edit guru sudah dikunci.
- Tersedia tombol **📄 Download Format Excel** (*merged cells* siap pakai) dan **📥 Import Excel CP–TP**.

## 3. Monitoring Progres Guru
Menu: **Laporan → Monitoring CP–TP & Nilai** (`/admin/monitoring-pembelajaran`)
- Memantau kelengkapan CP, Elemen, TP, Materi, Tugas, dan persentase siswa yang sudah dinilai di setiap kelas dan mapel.

## 4. Ekspor Leger & Penguncian Rapor
Menu: **Laporan → Ekspor Rapor** (`/admin/rapor`)
1. Pilih **Kelas** dan jenis rapor (**STS** untuk Rapor Bayangan atau **SAS** untuk Rapor Akhir).
2. Kolom mata pelajaran otomatis memakai **Nama Resmi Rapor**.
3. Jika ada sub-mapel yang memakai **Grup Rapor Produktif** sama, sistem menggabungkannya menjadi **1 Nilai Produktif** (dengan pengaman `NULL` tidak dihitung `0` dan indikator kelengkapan e.g. `2/3`).
4. Klik **Unduh Excel Leger** untuk mengarsipkan leger kelas.
5. Gunakan fitur **Kunci Rapor** bila masa input nilai sudah ditutup agar guru tidak mengubah nilai lagi.
