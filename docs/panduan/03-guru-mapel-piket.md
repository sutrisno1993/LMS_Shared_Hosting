# 03 — Panduan Guru Mata Pelajaran

Panduan lengkap untuk Guru Mapel mulai dari sesi pengisian perangkat bersama hingga input nilai rapor.

---

## Bagian A — Sesi Pengisian Bersama (Sebelum KBM / Rapat Kurikulum)
Saat Admin membagikan **Link Pengisian Bersama** (`/pengisian-bersama/{token}`):
1. Buka link tersebut di browser HP/Laptop (tidak perlu login akun guru).
2. Di tabel atas, lihat daftar semua mapel beserta status **CP Fase**, **Semester Ganjil (`El • TP`)**, dan **Semester Genap (`El • TP`)**.
3. Klik **✏️ Isi / Edit** pada mapel Anda, pilih **Nama Guru Pengisi**, lalu isi berurutan:
   - **1️⃣ CP Umum Fase:** Isi rumusan CP besar mapel → klik **Simpan CP**.
   - **2️⃣ Elemen:** Klik **+ Tambah Elemen** (Kode `EL-1`, Fase, Nama Elemen, Uraian Capaian Elemen) **atau** gunakan **📄 Download Format Excel** → isi di Excel (boleh pakai *merged cells* / sel gabungan) → unggah lewat **📥 Import Excel CP–TP**.
   - **3️⃣ TP:** Di dalam kartu Elemen, klik **🎯 + Tambah TP** (Kode TP, Deskripsi TP, KKTP, dan Jumlah Tugas).

---

## Bagian B — Pengelolaan Materi, Tugas & Penilaian Harian
Login guru menggunakan **No. WhatsApp** & **Password/PIN**.

### 1. Perangkat, Materi & Tugas (`/guru/perangkat-pembelajaran`)
- **Kerangka CP–Elemen–TP:** Sudah tampil otomatis secara global untuk seluruh guru pengampu mapel tersebut (terkunci jika Admin sudah menutup momen penyusunan global).
- **Materi Ajar (Personal per Guru):** Klik **📖 + Materi CP** pada Elemen terkait untuk mengunggah modul PDF/PPT/dokumen atau tautan video/materi khusus kelas Anda.
- **Urutan Tugas & Ulangan per TP:** Klik **⚙️ Kelola Urutan & Publikasi** pada TP terkait untuk mengatur judul tugas, instruksi, jenis (`SUMATIF` / `FORMATIF`), dan memilih **Preset Deadline** (*Hari Ini*, *Tanggal Tertentu*, atau *Tanpa Batas*).
  - Secara default, tugas terbuka berurutan berdasarkan **pengumpulan (`SUBMITTED`)** agar kelas tidak macet.
  - Centang **Wajib Tuntas KKM** hanya jika tugas tertentu benar-benar mengharuskan nilai >= KKTP sebelum lanjut.

### 2. Menjalankan Sesi KBM (`Mulai Mengajar`)
Menu: **Mulai Mengajar / Dashboard** (`/guru/dashboard`)
1. Pilih **Kelas** & **Mata Pelajaran**, lalu klik **Mulai Mengajar**.
2. Pada layar Sesi KBM:
   - Pilih **TP / Materi** yang diajarkan dan tulis catatan ringkas.
   - Cek **Kehadiran Siswa** (default semua `HADIR`; ubah hanya siswa yang `SAKIT`, `IZIN`, atau `ALPA`).
   - Klik **Simpan Presensi & Akhiri Sesi**.

### 3. Mengoreksi Tugas & Remedial (`/guru/perangkat-pembelajaran`)
- Klik jumlah pengumpulan pada kartu tugas untuk membuka daftar jawaban siswa.
- Masukkan **Nilai (0–100)** dan catatan.
- Jika nilai di bawah KKTP, status siswa menjadi **`Perlu Remedial`**; siswa dapat mengirim perbaikan, dan guru dapat langsung memperbarui nilainya sesuai kebijakan remedial sekolah selama rapor belum dikunci.
- Gunakan tombol **🔓 Dispensasi** bila ingin membuka paksa tugas berikutnya untuk siswa tertentu.

---

## Bagian C — Input Nilai PTS, PAS & Rapor (`/guru/nilai-akhir` & `/guru/rapor-preview`)
1. **Nilai Harian (NH) & Absensi Sesi:** Terhitung otomatis oleh sistem dari tugas sumatif TP dan presensi sesi KBM.
2. **Input Manual Nilai PTS & PAS:** Masukkan nilai **PTS** (Mid Semester) dan **PAS** (Akhir Semester) sesuai **Timeline Pengisian** dari Kurikulum.
   - **Rumus Rapor Bayangan (STS):** `10% Absensi Sesi + 60% NH + 30% PTS`.
   - **Rumus Rapor Akhir (SAS):** `60% NH + 15% PTS + 25% PAS`.
3. **Ekspor & Pengajuan:** Unduh **Daftar Nilai Rapor Bayangan / Rapor Akhir (`.xlsx`)** atau ajukan rapor ke Wali Kelas/Admin.
4. *(Khusus Mode Pro)* Guru yang dijadwalkan piket memiliki menu **Tugas Piket Harian** (`/guru/tugas-piket`), dan seluruh guru mengisi **Penilaian Rekan Sejawat** (`/guru/penilaian-sejawat`) saat periode evaluasi dibuka.
