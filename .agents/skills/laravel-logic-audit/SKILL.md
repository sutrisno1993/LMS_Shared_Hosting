---
name: laravel-logic-audit
description: >-
  Finds and proves logical errors ("logical false", bug logika) in the
  LMS_Shared_Hosting Laravel app: wrong conditions, missing academic-year /
  semester / tenant filters, grade & report-card calculation mistakes,
  attendance/KBM scheduling errors, race conditions, and edge cases. Writes
  PHPUnit tests that reproduce each bug. Use when the user asks to "cek logika",
  "logical false", "bug logika", "testing logika", or to verify a module behaves
  according to the JUKNIS/flow documents.
---

# Laravel Logic Audit (LMS)

## Sumber kebenaran (baca dulu bagian yang relevan)
- `JUKNIS_FLOW_APLIKASI.md`, `flow_aplikasi.md` — alur bisnis.
- `IMPLEMENTATION_PLAN_PERANGKAT_PEMBELAJARAN.md` — CP/TP, perangkat ajar.
- `Restrukturisasi_lms_mode_sederhana_...md` — mode sederhana / penilaian.
- Test yang sudah ada di `tests/Feature/` — jangan duplikasi, perluas.

Kode yang tidak sesuai dokumen = bug kandidat. Jika dokumen ambigu, tanya user.

## Langkah

1. **Baseline.** Jalankan seluruh test lebih dulu dan catat hasilnya:
   ```powershell
   C:\xampp\php\php.exe artisan test
   ```

2. **Pilih modul** (dari user, atau berdasarkan `git log` perubahan terbaru).
   Petakan: route → controller → service (`app/Services`) → model → halaman Vue.

3. **Telusuri logika** dengan checklist di
   [references/checklist.md](references/checklist.md). Untuk tiap fungsi,
   tuliskan: *input → ekspektasi menurut dokumen → perilaku aktual kode*.

4. **Reproduksi dengan test.** Untuk setiap kandidat bug, buat test di
   `tests/Feature/Logic/<Modul>LogicTest.php`:
   - Arrange data minimal dengan factory/seeder (tahun ajaran, semester, kelas,
     guru, siswa, mapel).
   - Assert perilaku yang BENAR menurut dokumen.
   - Jalankan: `C:\xampp\php\php.exe artisan test --filter=<Modul>LogicTest`
   - Test merah = bug terkonfirmasi. Test hijau = bukan bug (hapus atau simpan
     sebagai regression test, tanyakan user).

5. **Jangan ubah kode aplikasi tanpa persetujuan.** Setelah user setuju, perbaiki
   lalu pastikan test baru hijau DAN seluruh suite tidak regresi.

6. **Laporan** ke artifact `logic_audit_<tanggal>.md`:

   | # | Modul | Lokasi (file:line) | Ekspektasi (sumber dokumen) | Aktual | Test | Dampak |
   |---|---|---|---|---|---|---|

## Validasi selesai
- Setiap temuan punya test yang merah sebelum fix.
- Suite penuh dijalankan dan dibandingkan dengan baseline langkah 1.
