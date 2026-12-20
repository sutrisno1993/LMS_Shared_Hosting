# Checklist Logic Audit LMS

## A. Filter konteks akademik (sumber bug paling sering di project ini)
- [ ] Setiap query CP/TP, tugas, nilai, absensi, SesiKBM difilter tahun ajaran **dan** semester aktif.
- [ ] Apa yang terjadi saat pergantian semester/tahun ajaran? Data lama tetap terbaca? Data baru ikut semester lama?
- [ ] Reminder semester vs kalender: batas tanggal (Jan/Jul) — off-by-one hari/bulan, timezone (`Asia/Jakarta` vs UTC).
- [ ] Filter tenant ikut di semua query (termasuk command/queue/scheduled di `app/Console`).

## B. Kondisi & perbandingan
- [ ] Operator terbalik / salah: `>` vs `>=`, `&&` vs `||`, `!` yang hilang.
- [ ] `==` longgar pada string angka/null (`"0" == false`, `null == 0`), `in_array` tanpa strict.
- [ ] `empty()` pada nilai `0` (nilai siswa 0 dianggap kosong!).
- [ ] `->first()` bisa `null` lalu dipakai tanpa cek.
- [ ] `whereNull`/`orWhere` tanpa closure → `orWhere` membatalkan filter lain (kebocoran data).
- [ ] Early `return` yang melewatkan langkah penting (mis. simpan tanpa hitung ulang rapor).

## C. Perhitungan nilai & rapor
- [ ] Bobot formatif/sumatif/STS/SAS sesuai dokumen dan totalnya 100%.
- [ ] Pembagian dengan nol bila belum ada nilai; rata-rata dari data kosong.
- [ ] Pembulatan (`round`, `floor`, `intval`) konsisten dengan aturan rapor; float comparison.
- [ ] Nilai di luar 0–100 ditolak.
- [ ] Siswa pindah kelas / mutasi di tengah semester; mapel produktif vs umum.
- [ ] Team teaching: nilai dari 2 guru tidak dobel / tidak saling menimpa; lock CP berjalan benar.

## D. KBM, jadwal, absensi
- [ ] `EnsureDailyKbmGenerated`: generate dobel jika request paralel? Hari libur / minggu efektif?
- [ ] Hitungan "jumlah diajarkan" dan "terakhir diajarkan" TP: termasuk sesi batal/terhapus?
- [ ] Absensi via QR: scan dua kali, scan di luar jam, scan untuk kelas lain.
- [ ] Handover / serah terima guru: data tetap tersambung ke guru baru.

## E. Concurrency & integritas
- [ ] Operasi read-then-write tanpa `DB::transaction` / `lockForUpdate` / unique index.
- [ ] Duplikasi data saat double-submit (form Vue tanpa disable tombol + backend tanpa unique).
- [ ] Delete cascade: hapus master (mapel/kelas/TP) meninggalkan orphan atau menghapus nilai.

## F. Edge case yang wajib dites
- Data kosong (kelas tanpa siswa, mapel tanpa TP).
- Batas tanggal: hari pertama/terakhir semester, 29 Feb, pergantian tahun.
- User dengan banyak role (guru sekaligus wali kelas).
- Tenant kedua dengan data identik (ID sama).
