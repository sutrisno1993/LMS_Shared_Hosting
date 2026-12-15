# 07 — Panduan Lengkap & Detail: Link Pengisian Bersama Perangkat Pembelajaran

Panduan ini khusus membahas alur teknis dari awal hingga selesai untuk **acara pengisian bersama kerangka Perangkat Pembelajaran (CP Umum Fase → Elemen → TP)** menggunakan **Link Pengisian Bersama** (`/pengisian-bersama/{token}`).

> **Prinsip Utama:**
> - **CP Umum Fase, Elemen, dan TP** diisi bersama dan berlaku **1 kerangka untuk semua guru pengampu** mapel tersebut.
> - **Materi Ajar (`cp_materials`), Tugas, dan Penilaian** tetap diisi **masing-masing guru** di akun LMS guru saat KBM berjalan.

---

## Bagian 1 — Persiapan & Pembukaan Link oleh Admin Kurikulum

1. Login sebagai **Admin**, lalu buka menu **Kurikulum & Pengaturan → Mode & Kurikulum** (`/admin/kurikulum-setting`).
2. Gulir ke kartu **📚 Momen Penyusunan Kerangka CP, Elemen & TP Global**.
3. *(Opsional)* Isi **Rentang Tanggal (`Tanggal Mulai` s.d. `Tanggal Selesai`)** lalu klik **Simpan Tanggal**. Jika diisi, link pengisian bersama otomatis hanya aktif pada rentang tanggal tersebut (di luar tanggal itu, halaman otomatis terkunci).
4. Klik tombol **🔓 Buka Penyusunan Global**.
   - Status akan berubah menjadi **`🔓 SEDANG DIBUKA BERSAMA`**.
5. Di bawah kartu tersebut akan tampil kotak **🔗 Link Pengisian Bersama**:
   - Klik **📋 Salin Link** untuk menyalin tautan (format: `https://domain-sekolah/pengisian-bersama/{token}`).
   - *(Opsional)* Jika sewaktu-waktu ingin mengganti token lama, klik **🔄 Ganti Link**.
6. Bagikan link tersebut ke grup WhatsApp guru (template pesan siap kirim ada di [06-panduan-cepat-share-wa.md](06-panduan-cepat-share-wa.md)).

---

## Bagian 2 — Langkah Detail Pengisian oleh Guru (Tanpa Login)

### Langkah A — Membuka Halaman & Membaca Progres Mapel
1. Buka **Link Pengisian Bersama** di browser HP atau Laptop (disarankan Laptop/PC agar lebih leluasa mengetik atau mengunggah Excel).
2. Di bagian paling atas halaman terdapat:
   - **Progres Kelengkapan Mapel:** Contoh `12 / 36 (33%)` beserta *progress bar* hijau.
   - Sebuah mapel dihitung **Lengkap (`✓ Lengkap`)** jika sudah memiliki:
     1. **CP Umum Fase** terisi, **dan**
     2. Minimal **1 Elemen** beserta **1 TP**.
3. Di bawahnya terdapat **📋 Daftar Progres Seluruh Mata Pelajaran**:
   - Gunakan kotak **Cari mapel...**, filter **Tingkat (`Kelas X` / `Kelas XI` / `Kelas XII`)**, dan filter **Status (`Belum Lengkap` / `Sudah Lengkap`)**.
   - Perhatikan kolom:
     - **CP Fase:** `✓ Ada` atau `Belum`.
     - **Semester Ganjil:** jumlah Elemen & TP (`X El • Y TP`).
     - **Semester Genap:** jumlah Elemen & TP (`X El • Y TP`).
4. Cari mata pelajaran yang Anda ampu, lalu klik tombol **✏️ Isi / Edit** di sebelah kanan.

---

### Langkah B — Memilih Semester & Nama Pengisi
Setelah memilih mapel, halaman akan memuat **Panel Editor** di bagian bawah:
1. Pastikan **Mapel Aktif** sudah sesuai.
2. Pilih **Semester Pengisian**:
   - Mulailah dari **Semester Ganjil**, lalu setelah selesai pindah ke **Semester Genap** jika materi/TP Genap ingin langsung diisi sekalian.
3. Pilih nama Anda pada dropdown **Nama Guru Pengisi (Opsional)** agar sistem mencatat siapa pengisi/pembaru terakhir.

---

### Langkah C — Langkah 1: Mengisi CP Umum Fase (1 per Mapel)
1. Lihat kotak **1️⃣ Capaian Pembelajaran (CP) Umum Fase**.
2. Jika statusnya masih **`Isi CP dulu`**, tempel/ketik rumusan CP besar mata pelajaran pada fase tersebut (Fase E untuk Kelas X, Fase F untuk Kelas XI/XII).
3. Klik tombol **Simpan CP**.
4. Pastikan badge berubah menjadi **`✓ Terisi`**. *(Jika rekan guru satu mapel sudah mengisi CP Umum Fase ini sebelumnya, Anda cukup mengeceknya tanpa perlu mengetik ulang.)*

---

### Langkah D — Langkah 2 & 3: Mengisi Elemen & TP

Anda bisa memilih **Cara Manual** di layar atau **Cara Cepat Import Excel**:

#### Opsi 1 — Cara Manual (Langsung di Web)
1. **Tambah Elemen:**
   - Klik tombol **+ Tambah Elemen**.
   - Isi form modal:
     - **Kode Elemen \*:** misal `EL-1`, `EL-2`
     - **Fase (Opsional):** misal `E` atau `F`
     - **Nama Elemen \*:** misal `Proses Bisnis Bidang TJKT`
     - **Uraian Capaian Elemen \*:** salin uraian capaian elemen sesuai SK BSKAP
   - Klik **Simpan Elemen**.
2. **Tambah TP di bawah Elemen:**
   - Pada kartu Elemen yang baru dibuat, klik tombol **🎯 + Tambah TP**.
   - Isi form modal:
     - **Kode TP \*:** misal `TP-1.1`, `TP-1.2`
     - **KKTP:** nilai ketuntasan minimal (default `75`)
     - **Jumlah Tugas \*:** jumlah slot tugas/ulangan yang direncanakan untuk TP ini (default `1`, bisa diubah nanti oleh tiap guru)
     - **Deskripsi TP \*:** tuliskan rumusan Tujuan Pembelajaran
   - Klik **Simpan TP**.
   - Ulangi sampai seluruh TP di Elemen tersebut selesai, lalu lanjutkan untuk Elemen berikutnya.

#### Opsi 2 — Cara Cepat (Import Excel — Mendukung Sel Gabungan / Merged Cells)
1. Klik tombol **📄 Download Format Excel** untuk mengunduh template `Format_Import_Elemen_TP.xlsx`.
2. Buka file tersebut di Excel. Struktur kolomnya adalah:
   `Kode Elemen | Fase | Nama Elemen | Uraian Capaian Elemen | Kode TP | Deskripsi TP | KKTP | Jumlah Tugas`
3. **Tips Pengisian Excel:**
   - Jika **1 Elemen punya banyak TP** (misal 4 TP), kolom `Kode Elemen`, `Fase`, `Nama Elemen`, dan `Uraian Capaian Elemen` **boleh di-merge (sel gabungan) ke bawah** ataupun dikosongkan pada baris TP ke-2, ke-3, dst. Sistem otomatis membaca dan meneruskan isian Elemen dari baris atasnya.
   - Pastikan **Semester Pengisian** di web sudah sesuai (`Semester Ganjil` atau `Semester Genap`) sebelum mengunggah file.
4. Simpan file Excel Anda, lalu klik **📥 Import Excel CP–TP** dan pilih file tersebut.
5. Seluruh Elemen dan TP pada semester terpilih akan langsung masuk dan tampil di layar.

---

### Langkah E — Mengisi Semester Genap
1. Setelah Semester Ganjil selesai, ubah dropdown **Semester Pengisian** menjadi **Semester Genap**.
2. Ulangi Langkah D (manual atau Import Excel) untuk Elemen dan TP Semester Genap.
3. Cek kembali tabel **Daftar Progres** di atas — pastikan kolom **Ganjil**, **Genap**, dan **Status (`✓ Lengkap`)** mapel Anda sudah hijau.

---

## Bagian 3 — Penutupan & Penguncian oleh Admin Kurikulum

1. Admin memantau progres melalui Link Pengisian Bersama hingga mencapai **100%** (atau lewat `/admin/kurikulum-setting`).
2. Setelah seluruh mapel lengkap, Admin masuk ke **Admin → Mode & Kurikulum** (`/admin/kurikulum-setting`).
3. Klik tombol **🔒 Tutup & Kunci CP–TP**.
4. Efek setelah dikunci:
   - Halaman Link Pengisian Bersama otomatis menampilkan layar **🔒 Sesi Pengisian Bersama Telah Ditutup** dan menolak seluruh perubahan baru.
   - Akun Guru hanya dapat **melihat** kerangka CP–Elemen–TP baku tersebut, dan tetap bebas mengunggah **Materi Ajar** serta membuat **Tugas/Penilaian** kelasnya sendiri.
   - Jika di kemudian hari ada revisi darurat, Admin dapat mengeditnya langsung melalui menu **Admin → Perangkat Pembelajaran** (`/admin/perangkat-pembelajaran`) tanpa perlu membuka link bersama lagi.

---

## Bagian 4 — Tanya Jawab & Troubleshooting Cepat

- **Bagaimana jika 1 mapel produktif diampu oleh 3 guru berbeda?**
  Cukup **1 kali pengisian** kerangka CP Fase → Elemen → TP pada mapel tersebut (atau bagi tugas per Elemen, misal Pak A isi `EL-1` & `EL-2`, Pak B isi `EL-3`). Semua guru pengampu otomatis melihat hasilnya.
- **Bagaimana jika guru salah mengetik Elemen atau TP?**
  Selama sesi masih dibuka, klik ikon **✏️** pada kartu Elemen atau baris TP untuk mengedit, atau **🗑️** untuk menghapus (jika belum ada tugas siswa).
- **Apakah guru bisa mengisi Materi (PDF/PPT/Link) di Link Pengisian Bersama?**
  Tidak. Materi dan Tugas bersifat personal per guru/kelas dan diisi setelah login ke akun masing-masing di menu **Perangkat, Materi & Tugas** (`/guru/perangkat-pembelajaran`).
