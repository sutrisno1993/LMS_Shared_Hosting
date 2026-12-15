# 01 — Panduan Admin: Setup Data Master & Pengisian Bersama

> **Aturan Penting:** Pengisian data master harus dilakukan **berurutan dari Langkah 1 sampai Langkah 6** agar relasi guru, kelas, mapel, dan siswa tidak saling silang.

---

## Langkah 1 — Pengaturan Tahun Ajaran, Semester & KKM
Menu: **Kurikulum & Pengaturan → Mode & Kurikulum** (`/admin/kurikulum-setting`)
1. Atur **Tahun Ajaran** (misal `2026/2027`), **Semester Aktif** (`GANJIL`/`GENAP`), dan **KKM Default** (`75`).
2. Atur toggle **Scan QR Siswa** sesuai kebijakan sekolah (dapat dimatikan agar saat guru klik *Mulai Mengajar* otomatis tercatat `HADIR`).

## Langkah 2 — Master Guru
Menu: **Data Master → Master Guru** (`/admin/guru`)
- Pastikan setiap guru memiliki **Nama Lengkap** dan **No. HP / WhatsApp** yang valid (dipakai untuk login guru).
- Tandai status **Honorer** / **Struktural (Level 1 / Level 2)** sesuai jabatan guru bila diperlukan untuk rekap data guru.

## Langkah 3 — Master Kelas
Menu: **Data Master → Master Kelas** (`/admin/kelas`)
- Tambahkan seluruh rombel kelas (`X`, `XI`, `XII`), jurusan (`TKJ`, `AKL`, `MP`/`OTKP`, `TBSM`, `TKRO`, dll.), dan **Shift (`PAGI` / `SIANG`)**.

## Langkah 4 — Master Mapel & KKM
Menu: **Data Master → Master Mapel & KKM** (`/admin/mapel`)
- **Mapel Produktif / Kejuruan:** Cukup buat **1 mapel produktif per tingkat & jurusan** (contoh: `Dasar-Dasar TJKT (X)`, `Konsentrasi Keahlian TKJ (XI)`).
- **Mapel Umum:** Pisahkan per tingkat (`Matematika (X)`, `Matematika (XI)`, `Matematika (XII)`) agar CP–Elemen–TP per jenjang tidak tercampur.
- **Nama Resmi Rapor:** Isi nama resmi tanpa label tingkat (misal `Matematika`, `Dasar-Dasar Teknik Jaringan Komputer dan Telekomunikasi`) agar cetak Leger & Rapor tetap rapi.
- *(Opsional)* Jika ada beberapa sub-mapel yang harus digabung menjadi 1 nilai di Leger, samakan isian **Grup Rapor Produktif / 1 Nilai Rapor**.

## Langkah 5 — Alokasi Mengajar (Multi-Guru Produktif)
Menu: **Kurikulum & Pengaturan → Alokasi Mengajar** (`/admin/kurikulum-kelas`)
1. Pilih **Guru** → pilih **Mapel** → centang **Kelas** yang diajar → isi **Durasi JP** → Simpan.
2. **Khusus Mapel Produktif / Kejuruan:** Satu mapel di kelas yang sama **bisa diisi lebih dari 1 guru** (sistem menampilkan label `👥 Juga diampu: <Nama Guru>` tanpa saling menimpa).
3. **Mapel Umum:** Tetap 1 guru per kelas per mapel (jika memilih guru baru, otomatis menggantikan guru sebelumnya).

## Langkah 6 — Data Siswa & Wali Kelas
- **Data Siswa** (`/admin/siswa`): Import atau tambah siswa ke kelas masing-masing (NIS dipakai untuk login siswa).
- **Wali Kelas** (`/admin/wali-kelas`): Tetapkan 1 Wali Kelas untuk setiap rombel dan generate token **Pantau Kelas Orang Tua** bila diperlukan.

---

## Langkah 7 — Membuka Sesi Pengisian Bersama (CP → Elemen → TP)
Menu: **Kurikulum & Pengaturan → Mode & Kurikulum** (`/admin/kurikulum-setting`)
1. Pada kartu **📚 Momen Penyusunan Kerangka CP, Elemen & TP Global**, atur **rentang tanggal (`Tanggal Mulai` s.d. `Tanggal Selesai`)** lalu klik **Simpan Tanggal** (opsional — jika diisi, link otomatis hanya terbuka pada rentang tanggal tersebut).
2. Klik **🔓 Buka Penyusunan Global**.
2. Salin **🔗 Link Pengisian Bersama** (`/pengisian-bersama/{token}`) dengan tombol **📋 Salin Link** dan bagikan ke grup guru.
3. Guru dapat mengisi langsung tanpa login, atau Admin juga dapat mengisi/mengedit kapan saja lewat menu **🧭 Perangkat Pembelajaran** (`/admin/perangkat-pembelajaran`).
4. Setelah progres mencapai **100%**, klik **🔒 Tutup & Kunci CP–TP** agar kerangka baku terkunci aman.
