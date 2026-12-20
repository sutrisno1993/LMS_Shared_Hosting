# Checklist Security Audit LMS

## A. Otorisasi & Tenant Isolation (paling penting)
- [ ] Setiap route di `routes/web.php`/`api.php` berada di group `auth` + `role:` yang benar.
- [ ] Route yang menerima `{id}` / model binding: apakah ada cek kepemilikan?
      (guru hanya kelas/mapel yang diampu, siswa hanya datanya sendiri,
      wali kelas hanya kelas perwaliannya).
- [ ] Query memakai `Model::find($request->id)` tanpa scope user → kandidat IDOR.
- [ ] `TenantDatabaseMiddleware`: tenant ditentukan dari mana? (subdomain/session/header).
      Bisakah user mengganti tenant via input request? Apakah dipasang di semua route termasuk API & queue job?
- [ ] Token Sanctum: apakah token tenant A bisa dipakai di tenant B?
- [ ] Aksi admin (hapus data running, ganti semester/tahun ajaran, backup/restore) hanya untuk admin.
- [ ] Policy/Gate dipakai (`authorize()`, `can`), bukan hanya disembunyikan di UI Vue.

## B. Injection
- [ ] `DB::raw`, `whereRaw`, `selectRaw`, `orderByRaw`, `havingRaw`, `DB::statement`, `DB::select` dengan interpolasi `$var` / `"{$x}"`.
- [ ] `orderBy($request->sort)` / `->{$request->column}` → column injection.
- [ ] `exec`, `shell_exec`, `system`, `passthru`, `proc_open` (mis. untuk backup mysqldump) dengan input user.
- [ ] Path dari input: `Storage::download($request->path)`, `file_get_contents`, `unlink` → path traversal.
- [ ] Import Excel/CSV: formula injection pada export (`=`, `+`, `-`, `@` di awal sel).

## C. Mass Assignment & Validasi
- [ ] `Model::create($request->all())` / `->update($request->all())` / `fill($request->input())`.
- [ ] Model dengan `$guarded = []` → field sensitif (`role`, `tenant_id`, `is_admin`, `password`, `nilai`) bisa diisi?
- [ ] Setiap store/update punya `$request->validate()` atau FormRequest; batas numerik nilai (0–100).

## D. XSS & Output
- [ ] Vue: `v-html` dengan data dari user (deskripsi tugas, materi, komentar).
- [ ] Blade: `{!! $var !!}`.
- [ ] Inertia shared props (`HandleInertiaRequests::share`) tidak membocorkan data sensitif (password hash, token, data user lain).

## E. Upload File
- [ ] Validasi `mimes`/`mimetypes` dan `max` size.
- [ ] File disimpan di `storage` (bukan langsung `public/uploads` dengan nama asli).
- [ ] Ekstensi `.php`, `.phtml`, `.svg` (XSS) ditolak; nama file di-random.
- [ ] Download file dicek otorisasinya.

## F. Autentikasi & Session
- [ ] Rate limit login (`throttle`) web & API.
- [ ] Reset/ganti password memverifikasi password lama; admin reset password tercatat.
- [ ] Login via QR (`qrcode.vue`, `vue-qrcode-reader`): token QR sekali pakai & kadaluarsa?
- [ ] Logout menghapus token Sanctum.

## G. Konfigurasi & Secret
- [ ] `APP_DEBUG=false` dan `APP_ENV=production` di server.
- [ ] File di-track git yang tidak boleh: `.env_server`, `*.sql` dump, `hash.php`, `test_db.php`, `test_pdo.php`, `temp_tinker.php` (`git ls-files`).
- [ ] File debug di root/`public` bisa diakses via browser di shared hosting?
- [ ] Kredensial hardcoded (`password`, `secret`, `api_key`, `token`) di kode/Makefile/docs.
- [ ] CORS (`config/cors.php`) tidak `*` dengan credentials.
- [ ] CSRF: route yang di-exclude di `bootstrap/app.php`.

## H. Dependency
- [ ] `composer audit`
- [ ] `npm audit --omit=dev` (catatan: `xlsx@0.18.5` dari npm punya advisory prototype pollution/ReDoS — cek).
