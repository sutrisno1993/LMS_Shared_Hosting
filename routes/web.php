<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GuruController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\WaliKelasController;

use Illuminate\Support\Facades\Auth;

// Root → redirect ke dashboard jika sudah login, atau ke Welcome jika belum
Route::get('/', function () {
    if (Auth::check()) {
        $role = Auth::user()->role;
        if ($role === 'ADMIN') return redirect()->route('admin.dashboard');
        if ($role === 'TEACHER') {
            return redirect()->route('guru.dashboard');
        }
        if ($role === 'STUDENT') return redirect()->route('siswa.dashboard');
    }
    return Inertia::render('Welcome');
})->name('home');



// Auth Routes
Route::get('/evaluasi-walas/{token}/{id_kelas}', [\App\Http\Controllers\PublicKuesionerController::class, 'show'])->name('evaluasi-walas.show');
Route::post('/evaluasi-walas/{token}/{id_kelas}', [\App\Http\Controllers\PublicKuesionerController::class, 'submit'])->name('evaluasi-walas.submit');

Route::middleware('guest')->group(function () {
    // Rute login utama (redirect ke Welcome agar konsisten)
    Route::get('/login', function () {
        return Inertia::render('Welcome');
    })->name('login');

    // Halaman Form Login Spesifik
    Route::get('/login/admin', function () {
        return Inertia::render('Auth/LoginAdmin');
    })->name('login.admin');
    
    Route::get('/login/guru', function () {
        return Inertia::render('Auth/LoginTeacher');
    })->name('login.guru');
    
    Route::get('/login/siswa', function () {
        return Inertia::render('Auth/LoginStudent');
    })->name('login.siswa');

    // Proses Login
    Route::post('/login/admin', [AuthController::class, 'loginAdmin']);
    Route::post('/login/guru', [AuthController::class, 'loginTeacher']);
    Route::post('/login/siswa', [AuthController::class, 'loginStudent']);

    // Guest: Request Lupa Password
    Route::post('/password/reset-request', [\App\Http\Controllers\PasswordResetController::class, 'requestReset'])->name('password.reset-request');
});

// Portal Publik Pantau Kelas Wali Murid (100% Read-Only via Token Dinamis Harian)
Route::get('/pantau-kelas/{token}', [\App\Http\Controllers\PublicClassMonitorController::class, 'show'])->name('public.pantau-kelas');

// Link Pengisian Bersama Perangkat Pembelajaran Global (Token-gated, dikontrol sakelar Admin)
Route::prefix('pengisian-bersama/{token}')->name('public.pengisian-bersama.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SharedPerangkatController::class, 'show'])->name('show');
    Route::post('/cp-fase', [\App\Http\Controllers\SharedPerangkatController::class, 'updateCpFase'])->name('cp-fase.update');
    Route::post('/import-cp-tp', [\App\Http\Controllers\SharedPerangkatController::class, 'importCpTp'])->name('import-cp-tp');
    Route::post('/cp', [\App\Http\Controllers\SharedPerangkatController::class, 'storeCp'])->name('cp.store');
    Route::put('/cp/{id_cp}', [\App\Http\Controllers\SharedPerangkatController::class, 'updateCp'])->name('cp.update');
    Route::delete('/cp/{id_cp}', [\App\Http\Controllers\SharedPerangkatController::class, 'destroyCp'])->name('cp.delete');
    Route::post('/cp/{id_cp}/tp', [\App\Http\Controllers\SharedPerangkatController::class, 'storeTp'])->name('tp.store');
    Route::put('/tp/{id_tp}', [\App\Http\Controllers\SharedPerangkatController::class, 'updateTp'])->name('tp.update');
    Route::delete('/tp/{id_tp}', [\App\Http\Controllers\SharedPerangkatController::class, 'destroyTp'])->name('tp.delete');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminMasterController;
use App\Http\Controllers\AdminCurriculumController;

// Admin routes (dilindungi auth & role ADMIN)
Route::middleware(['auth', 'role:ADMIN'])->prefix('admin')->name('admin.')->group(function () {
    Route::redirect('/', '/admin/dashboard');
    Route::redirect('', '/admin/dashboard');

    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/jadwal-jp', [AdminController::class, 'jadwalJp'])->name('jadwal-jp');
    Route::post('/jadwal-jp', [AdminController::class, 'updateJadwalJp']);
    Route::post('/jadwal-jp/slot', [AdminMasterController::class, 'storeJadwalJp'])->name('jadwal-jp.slot.store');
    Route::delete('/jadwal-jp/slot/{id}', [AdminMasterController::class, 'deleteJadwalJp'])->name('jadwal-jp.slot.delete');
    
    // Manajemen Wali Kelas
    Route::get('/wali-kelas', [AdminController::class, 'waliKelas'])->name('wali-kelas');
    Route::post('/wali-kelas', [AdminController::class, 'updateWaliKelas']);
    Route::post('/wali-kelas/reset', [AdminController::class, 'resetAllWaliKelas']);
    Route::post('/classes/cctv', [AdminController::class, 'updateClassCctv'])->name('classes.cctv');

    // Master Kelas & Rombel
    Route::get('/kelas', [AdminMasterController::class, 'kelasIndex'])->name('kelas');
    Route::post('/kelas', [AdminMasterController::class, 'storeKelas'])->name('kelas.store');
    Route::put('/kelas/{id}', [AdminMasterController::class, 'updateKelas'])->name('kelas.update');
    Route::delete('/kelas/{id}', [AdminMasterController::class, 'deleteKelas'])->name('kelas.delete');
    Route::post('/kelas/promote', [AdminMasterController::class, 'promoteKelas'])->name('kelas.promote');

    // Master Mata Pelajaran & KKM (Many-to-Many dengan Guru)
    Route::get('/mapel', [AdminMasterController::class, 'mapelIndex'])->name('mapel');
    Route::post('/mapel', [AdminMasterController::class, 'storeMapel'])->name('mapel.store');
    Route::put('/mapel/{id}', [AdminMasterController::class, 'updateMapel'])->name('mapel.update');
    Route::delete('/mapel/{id}', [AdminMasterController::class, 'deleteMapel'])->name('mapel.delete');

    // Alokasi Mengajar / Alokasi Mapel per Kelas
    Route::get('/kurikulum-kelas', [AdminMasterController::class, 'kurikulumKelasIndex'])->name('kurikulum-kelas');
    Route::post('/kurikulum-kelas', [AdminMasterController::class, 'storeClassSubject'])->name('kurikulum-kelas.store');
    Route::post('/kurikulum-kelas/sync-teacher', [AdminMasterController::class, 'syncTeacherAllocations'])->name('kurikulum-kelas.sync-teacher');
    Route::post('/kurikulum-kelas/sync-from-timetable', [AdminMasterController::class, 'syncAllocationsFromTimetable'])->name('kurikulum-kelas.sync-from-timetable');
    Route::delete('/kurikulum-kelas/{id}', [AdminMasterController::class, 'deleteClassSubject'])->name('kurikulum-kelas.delete');
    Route::post('/kurikulum-kelas/copy', [AdminMasterController::class, 'copyClassSubjects'])->name('kurikulum-kelas.copy');

    // Penyusun Jadwal Pelajaran (Timetable)
    Route::get('/timetable', [AdminMasterController::class, 'timetableIndex'])->name('timetable');
    Route::post('/timetable', [AdminMasterController::class, 'storeTimetableSlot'])->name('timetable.store');
    Route::delete('/timetable/{id}', [AdminMasterController::class, 'deleteTimetableSlot'])->name('timetable.delete');
    Route::post('/timetable/refresh-kbm', [AdminMasterController::class, 'refreshTodayKbm'])->name('timetable.refresh-kbm');

    // Pengaturan Kurikulum, Sekolah & Integrasi SITAB
    Route::get('/kurikulum-setting', [AdminCurriculumController::class, 'index'])->name('kurikulum-setting');

    // Input & Kelola Perangkat Pembelajaran Global (CP Fase, Elemen/CP, TP, Import Excel) oleh Admin
    Route::prefix('perangkat-pembelajaran')->name('perangkat-pembelajaran.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AdminPerangkatController::class, 'index'])->name('index');
        Route::post('/cp-fase', [\App\Http\Controllers\AdminPerangkatController::class, 'updateCpFase'])->name('cp-fase.update');
        Route::post('/import-cp-tp', [\App\Http\Controllers\AdminPerangkatController::class, 'importCpTp'])->name('import-cp-tp');
        Route::post('/cp', [\App\Http\Controllers\AdminPerangkatController::class, 'storeCp'])->name('cp.store');
        Route::put('/cp/{id_cp}', [\App\Http\Controllers\AdminPerangkatController::class, 'updateCp'])->name('cp.update');
        Route::post('/cp/{id_cp}/assign-teacher', [\App\Http\Controllers\AdminPerangkatController::class, 'assignCpTeacher'])->name('cp.assign-teacher');
        Route::delete('/cp/{id_cp}', [\App\Http\Controllers\AdminPerangkatController::class, 'destroyCp'])->name('cp.delete');
        Route::post('/cp/{id_cp}/tp', [\App\Http\Controllers\AdminPerangkatController::class, 'storeTp'])->name('tp.store');
        Route::put('/tp/{id_tp}', [\App\Http\Controllers\AdminPerangkatController::class, 'updateTp'])->name('tp.update');
        Route::delete('/tp/{id_tp}', [\App\Http\Controllers\AdminPerangkatController::class, 'destroyTp'])->name('tp.delete');
    });
    Route::post('/kurikulum-setting/mode', [AdminCurriculumController::class, 'updateOperationMode'])->name('kurikulum-setting.mode');
    Route::post('/kurikulum-kelas/handover', [AdminCurriculumController::class, 'handoverTeacher'])->name('kurikulum-kelas.handover');
    Route::post('/kurikulum-setting/school', [AdminCurriculumController::class, 'updateSettings'])->name('kurikulum-setting.school');
    Route::post('/kurikulum-setting/quick-semester', [AdminCurriculumController::class, 'quickSwitchSemester'])->name('kurikulum-setting.quick-semester');
    Route::post('/kurikulum-setting/profile', [AdminCurriculumController::class, 'updateCurriculumProfile'])->name('kurikulum-setting.profile');
    Route::post('/kurikulum-setting/sitab-import', [AdminCurriculumController::class, 'manualSitabImport'])->name('kurikulum-setting.sitab-import');
    Route::post('/kurikulum-setting/sitab-token', [AdminCurriculumController::class, 'updateSitabToken'])->name('kurikulum-setting.sitab-token');
    Route::post('/kurikulum-setting/report-profile', [AdminCurriculumController::class, 'updateReportSettings'])->name('kurikulum-setting.report-profile');
    Route::post('/kurikulum-setting/vocational-programs', [AdminCurriculumController::class, 'storeVocationalProgram'])->name('kurikulum-setting.vocational-programs.store');
    Route::delete('/kurikulum-setting/vocational-programs/{id}', [AdminCurriculumController::class, 'deleteVocationalProgram'])->name('kurikulum-setting.vocational-programs.delete');

    // Mode Sederhana: Buka Sesi Guru Pengganti (Inval) oleh Admin
    Route::post('/kbm/open-substitute', [AdminMasterController::class, 'openSubstituteSession'])->name('kbm.open-substitute');
    
    // Manajemen Siswa & Rekap Mutasi Masuk/Keluar
    Route::get('/siswa', [AdminController::class, 'siswaIndex'])->name('siswa');
    Route::post('/siswa', [AdminController::class, 'storeSiswa'])->name('siswa.store');
    Route::post('/siswa/bulk-move', [AdminController::class, 'bulkMoveSiswa'])->name('siswa.bulk-move');
    Route::post('/siswa/{id}/keluar', [AdminController::class, 'exitSiswa'])->name('siswa.exit');
    Route::post('/siswa/{id}/pulihkan', [AdminController::class, 'restoreSiswa'])->name('siswa.restore');
    Route::put('/siswa/{id}', [AdminController::class, 'updateSiswa'])->name('siswa.update');
    Route::delete('/siswa/{id}', [AdminController::class, 'deleteSiswa'])->name('siswa.delete');
    Route::get('/siswa/export', [AdminController::class, 'exportSiswa'])->name('siswa.export');
    Route::post('/siswa/import', [AdminController::class, 'importSiswa'])->name('siswa.import');
    Route::post('/siswa/import-confirm', [AdminController::class, 'importConfirmSiswa'])->name('siswa.import-confirm');

    // Master Guru (CRUD + Many-to-Many Mapel)
    Route::get('/guru', [AdminMasterController::class, 'guruIndex'])->name('guru');
    Route::post('/guru', [AdminMasterController::class, 'storeGuru'])->name('guru.store');
    Route::put('/guru/{id}', [AdminMasterController::class, 'updateGuru'])->name('guru.update');
    Route::delete('/guru/{id}', [AdminMasterController::class, 'deleteGuru'])->name('guru.delete');
    Route::post('/guru/import', [AdminMasterController::class, 'importGuru'])->name('guru.import');
    
    // Timeline / Kalender Akademik
    Route::get('/timeline', [AdminController::class, 'timeline'])->name('timeline');
    Route::post('/timeline', [AdminController::class, 'storeTimeline']);
    Route::delete('/timeline/{id}', [AdminController::class, 'deleteTimeline']);

    // Manajemen Event & Libur
    Route::get('/events', [AdminController::class, 'eventIndex'])->name('events.index');
    Route::post('/events', [AdminController::class, 'storeEvent'])->name('events.store');
    Route::delete('/events/{id}', [AdminController::class, 'deleteEvent'])->name('events.delete');

    // Manajemen Kuesioner
    Route::get('/kuesioner', [\App\Http\Controllers\AdminKuesionerController::class, 'index'])->name('kuesioner.index');
    Route::post('/kuesioner', [\App\Http\Controllers\AdminKuesionerController::class, 'store'])->name('kuesioner.store');
    Route::post('/kuesioner/{id}/toggle', [\App\Http\Controllers\AdminKuesionerController::class, 'toggleActive'])->name('kuesioner.toggle');
    Route::delete('/kuesioner/{id}', [\App\Http\Controllers\AdminKuesionerController::class, 'destroy'])->name('kuesioner.destroy');
    Route::get('/kuesioner/{id}/report', [\App\Http\Controllers\AdminKuesionerController::class, 'report'])->name('kuesioner.report');

    // Konfigurasi & Monitoring Pembelajaran & Nilai (Admin Kurikulum)
    Route::get('/grade-config', [\App\Http\Controllers\AdminConfigController::class, 'gradeConfigIndex'])->name('grade-config.index');
    Route::post('/grade-config', [\App\Http\Controllers\AdminConfigController::class, 'gradeConfigUpdate'])->name('grade-config.update');
    Route::post('/grade-config/curriculum-permission', [\App\Http\Controllers\AdminConfigController::class, 'updateCurriculumPermission'])->name('grade-config.curriculum-permission');
    Route::post('/rapor/approval', [\App\Http\Controllers\AdminConfigController::class, 'updateReportCardApproval'])->name('rapor.approval');
    Route::get('/rapor', [\App\Http\Controllers\AdminConfigController::class, 'rapor'])->name('rapor');
    Route::get('/rapor/kelengkapan', [\App\Http\Controllers\AdminConfigController::class, 'raporKelengkapanIndex'])->name('rapor.kelengkapan');
    Route::post('/rapor/kelengkapan/walas-note', [\App\Http\Controllers\AdminConfigController::class, 'updateWalasNoteByAdmin'])->name('rapor.kelengkapan.walas-note');
    Route::post('/rapor/kelengkapan/capaian', [\App\Http\Controllers\AdminConfigController::class, 'updateCapaianByAdmin'])->name('rapor.kelengkapan.capaian');
    Route::get('/rapor/cetak-khs', [\App\Http\Controllers\AdminConfigController::class, 'printKhsSts'])->name('rapor.cetak-khs');
    Route::get('/rapor/cetak-akhir', [\App\Http\Controllers\AdminConfigController::class, 'printRaporAkhir'])->name('rapor.cetak-akhir');
    Route::get('/monitoring-pembelajaran', [\App\Http\Controllers\MonitoringPembelajaranController::class, 'adminIndex'])->name('monitoring-pembelajaran');
    Route::get('/monitoring-pembelajaran/export', [\App\Http\Controllers\MonitoringPembelajaranController::class, 'exportAdmin'])->name('monitoring-pembelajaran.export');
    Route::get('/perkembangan-giapapp', [\App\Http\Controllers\PracticeReportController::class, 'adminIndex'])->name('giapapp.index');
    Route::get('/perkembangan-giapapp/export', [\App\Http\Controllers\PracticeReportController::class, 'exportAdmin'])->name('giapapp.export');
    Route::get('/monitoring-nilai', [\App\Http\Controllers\AdminController::class, 'monitoringNilai'])->name('monitoring-nilai');
    Route::get('/kepatuhan-guru', [\App\Http\Controllers\AdminController::class, 'kepatuhanGuru'])->name('kepatuhan-guru');
    Route::get('/laporan-performa', [\App\Http\Controllers\AdminController::class, 'laporanPerforma'])->name('laporan-performa');
    Route::get('/jurnal', [\App\Http\Controllers\AdminController::class, 'jurnalIndex'])->name('jurnal.index');
    Route::get('/laporan-kasus-siswa', [\App\Http\Controllers\AdminController::class, 'laporanKasusSiswa'])->name('laporan-kasus-siswa');
    Route::get('/laporan-kehadiran', [\App\Http\Controllers\AttendanceReportController::class, 'index'])->name('laporan-kehadiran');
    Route::post('/laporan-kehadiran/anomali/{id}/resolve', [\App\Http\Controllers\AttendanceReportController::class, 'resolveAnomaly'])->name('laporan-kehadiran.anomali.resolve');

    
    // Manajemen Guru Piket & Kehadiran Guru (Harian vs Per Sesi)
    Route::get('/piket', [\App\Http\Controllers\AdminController::class, 'piketIndex'])->name('piket.index');
    Route::post('/piket', [\App\Http\Controllers\AdminController::class, 'updatePiket'])->name('piket.update');
    Route::get('/kehadiran-guru', [\App\Http\Controllers\AdminController::class, 'kehadiranGuruIndex'])->name('kehadiran-guru.index');
    Route::post('/kehadiran-guru', [\App\Http\Controllers\AdminController::class, 'simpanKehadiranHarianGuru'])->name('kehadiran-guru.store');

    // Persetujuan Reset Password Guru
    Route::get('/reset-requests', [\App\Http\Controllers\PasswordResetController::class, 'listTeacherRequests'])->name('reset-requests.index');
    Route::post('/reset-requests/{id}/approve', [\App\Http\Controllers\PasswordResetController::class, 'approveTeacherRequest'])->name('reset-requests.approve');
    Route::post('/reset-requests/{id}/reject', [\App\Http\Controllers\PasswordResetController::class, 'rejectTeacherRequest'])->name('reset-requests.reject');

    // Manajemen User & Hak Akses
    Route::get('/users', [\App\Http\Controllers\AdminUserController::class, 'index'])->name('users.index');
    Route::post('/users', [\App\Http\Controllers\AdminUserController::class, 'store'])->name('users.store');
    Route::put('/users/{id}', [\App\Http\Controllers\AdminUserController::class, 'update'])->name('users.update');
    Route::delete('/users/{id}', [\App\Http\Controllers\AdminUserController::class, 'destroy'])->name('users.destroy');

    // Persetujuan Sakit / Izin Guru
    Route::get('/izin-guru', [\App\Http\Controllers\TeacherLeaveController::class, 'adminIndex'])->name('izin-guru.index');
    Route::post('/izin-guru/{id}/approve', [\App\Http\Controllers\TeacherLeaveController::class, 'approve'])->name('izin-guru.approve');
    Route::post('/izin-guru/{id}/reject', [\App\Http\Controllers\TeacherLeaveController::class, 'reject'])->name('izin-guru.reject');

    // Ganti Tahun Ajaran & Kenaikan Kelas
    Route::get('/tahun-ajaran', [\App\Http\Controllers\TahunAjaranController::class, 'index'])->name('tahun-ajaran');
    Route::post('/tahun-ajaran/execute', [\App\Http\Controllers\TahunAjaranController::class, 'execute'])->name('tahun-ajaran.execute');
    Route::post('/tahun-ajaran/promotion-preview', [\App\Http\Controllers\TahunAjaranController::class, 'previewPromotion'])->name('tahun-ajaran.promotion-preview');
    Route::post('/tahun-ajaran/promotion-apply', [\App\Http\Controllers\TahunAjaranController::class, 'applyPromotion'])->name('tahun-ajaran.promotion-apply');
});

// Guru routes
Route::middleware(['auth', 'role:TEACHER'])->prefix('guru')->name('guru.')->group(function () {
    Route::redirect('/', '/guru/dashboard');
    Route::redirect('', '/guru/dashboard');
    Route::post('/ganti-password', [\App\Http\Controllers\AuthController::class, 'changeOwnPassword'])->name('ganti-password');

    Route::get('/dashboard', [\App\Http\Controllers\GuruController::class, 'dashboard'])->name('dashboard');
    Route::post('/sesi-kbm/buka-kelas', [\App\Http\Controllers\GuruController::class, 'bukaKelasSimple'])->name('kbm.buka-simple');
    Route::get('/sesi-kbm/{id}', [\App\Http\Controllers\GuruController::class, 'sesiKbm'])->name('sesi-kbm');
    Route::post('/sesi-kbm/{id_sesi}/mulai', [\App\Http\Controllers\GuruController::class, 'mulaiKbm'])->name('kbm.mulai');
    Route::post('/sesi-kbm/{id_sesi}/selfie', [\App\Http\Controllers\GuruController::class, 'uploadSelfieKbm'])->name('kbm.selfie.store');
    Route::post('/sesi-kbm/{id_sesi}/selesai', [\App\Http\Controllers\GuruController::class, 'selesaiKbm'])->name('kbm.selesai');
    Route::post('/sesi-kbm/{id_sesi}/presensi', [\App\Http\Controllers\GuruController::class, 'simpanPresensi'])->name('kbm.presensi.store');
    Route::post('/sesi-kbm/{id_sesi}/tugaskan-slot', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'assignSlotFromKbm'])->name('kbm.tugaskan-slot');
    Route::post('/sesi-kbm/{id_sesi}/buat-tugas-tp', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'createAndAssignTaskFromKbm'])->name('kbm.buat-tugas-tp');
    Route::get('/riwayat-jurnal', [\App\Http\Controllers\GuruController::class, 'riwayatJurnal'])->name('riwayat-jurnal');
    Route::get('/jadwal', [\App\Http\Controllers\GuruController::class, 'jadwal'])->name('jadwal');
    Route::get('/izin-sakit', [\App\Http\Controllers\TeacherLeaveController::class, 'guruIndex'])->name('izin-sakit.index');
    Route::post('/izin-sakit', [\App\Http\Controllers\TeacherLeaveController::class, 'guruStore'])->name('izin-sakit.store');
    Route::get('/penilaian-sejawat', [\App\Http\Controllers\PeerAssessmentController::class, 'index'])->name('penilaian-sejawat.index');
    Route::post('/penilaian-sejawat', [\App\Http\Controllers\PeerAssessmentController::class, 'store'])->name('penilaian-sejawat.store');
    
    // Fitur KBM Tambahan
    Route::get('/tugas-piket', [\App\Http\Controllers\GuruPiketController::class, 'index'])->name('tugas-piket');
    Route::post('/tugas-piket/absensi', [\App\Http\Controllers\GuruPiketController::class, 'simpanAbsensiGuru'])->name('tugas-piket.absensi');
    Route::post('/tugas-piket/siswa-telat', [\App\Http\Controllers\GuruPiketController::class, 'catatSiswaTelat'])->name('tugas-piket.siswa-telat');
    Route::post('/tugas-piket/absensi-kelas', [\App\Http\Controllers\GuruPiketController::class, 'catatAbsensiKelas'])->name('tugas-piket.absensi-kelas');
    
    // Perangkat Pembelajaran Sederhana CP-TP & Tugas Berurutan (Menggantikan alur ATP/Bab berlapis)
    Route::prefix('perangkat-pembelajaran')->name('perangkat-pembelajaran.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'index'])->name('index');
        Route::post('/cp-fase', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'updateCpFase'])->name('cp-fase.update');
        Route::post('/import-cp-tp', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'importCpTp'])->name('import-cp-tp');
        Route::post('/cp', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'storeCp'])->name('cp.store');
        Route::put('/cp/{id_cp}', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'updateCp'])->name('cp.update');
        Route::post('/cp/{cp}/claim', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'claimCpForClass'])->name('cp.claim');
        Route::delete('/cp/{cp}/claim', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'releaseCpForClass'])->name('cp.release');
        Route::delete('/cp/{id_cp}', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'destroyCp'])->name('cp.delete');

        Route::post('/cp/{id_cp}/materi', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'storeCpMaterial'])->name('cp.materi.store');
        Route::delete('/materi/{id_cp_material}', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'destroyCpMaterial'])->name('cp.materi.delete');
        Route::get('/materi/{id_cp_material}/download', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'downloadCpMaterial'])->name('cp.materi.download');

        Route::post('/cp/{id_cp}/tp', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'storeTp'])->name('tp.store');
        Route::put('/tp/{id_tp}', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'updateTp'])->name('tp.update');
        Route::delete('/tp/{id_tp}', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'destroyTp'])->name('tp.delete');
        Route::post('/tp/{id_tp}/slots', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'saveTpSlots'])->name('tp.slots.save');
        Route::post('/tp/{id_tp}/quick-task', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'storeQuickTaskForTp'])->name('tp.quick-task.store');

        Route::post('/cross-tp', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'storeCrossTpAssessment'])->name('cross-tp.store');
        Route::get('/tugas/{id_tugas}/submissions', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'assignmentSubmissionsJson'])->name('tugas.submissions');
        Route::post('/tugas/{id_tugas}/grade', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'gradeStudent'])->name('tugas.grade');
        Route::post('/tugas/{id_tugas}/dispensation', [\App\Http\Controllers\Guru\PerangkatPembelajaranController::class, 'grantUnlockDispensation'])->name('tugas.dispensation');
    });

    // Monitoring Kurikulum lintas kelas bagi Guru yang diberi kewenangan Koordinator Kurikulum
    Route::get('/monitoring-kurikulum', [\App\Http\Controllers\MonitoringPembelajaranController::class, 'adminIndex'])->name('monitoring-kurikulum');
    Route::get('/monitoring-kurikulum/export', [\App\Http\Controllers\MonitoringPembelajaranController::class, 'exportAdmin'])->name('monitoring-kurikulum.export');
    Route::post('/rapor-approval', [\App\Http\Controllers\AdminConfigController::class, 'updateReportCardApproval'])->name('rapor.approval');

    // Alihkan halaman pemetaan lama ke Perangkat Pembelajaran CP-TP baru
    Route::get('/pemetaan-materi', fn () => redirect()->route('guru.perangkat-pembelajaran.index'))->name('pemetaan-materi');
    
    Route::post('/asesmen/store', [\App\Http\Controllers\GuruController::class, 'simpanAsesmen'])->name('asesmen.store');
    Route::delete('/asesmen/{id_assessment}', [\App\Http\Controllers\GuruController::class, 'hapusAsesmen'])->name('asesmen.delete');
    Route::post('/asesmen/input-nilai', [\App\Http\Controllers\GuruController::class, 'simpanNilaiAsesmen'])->name('asesmen.input-nilai');

    Route::get('/nilai-sumatif', [\App\Http\Controllers\GuruController::class, 'nilaiSumatif'])->name('nilai-sumatif');
    Route::post('/nilai-sumatif', [\App\Http\Controllers\GuruController::class, 'simpanNilaiSumatif']);
    Route::get('/nilai-akhir', [\App\Http\Controllers\GuruController::class, 'nilaiAkhir'])->name('nilai-akhir');
    Route::post('/nilai-akhir', [\App\Http\Controllers\GuruController::class, 'simpanNilaiAkhir']);
    Route::post('/nilai-akhir/import-excel', [\App\Http\Controllers\GuruController::class, 'importNilaiExcel'])->name('nilai-akhir.import-excel');
    Route::post('/nilai-akhir/rapor', [\App\Http\Controllers\GuruController::class, 'simpanRaporMapel'])->name('nilai-akhir.rapor');
    Route::get('/rapor-preview', [\App\Http\Controllers\GuruController::class, 'raporPreview'])->name('rapor-preview');
    Route::get('/kbm-status/{id}', [\App\Http\Controllers\GuruController::class, 'kbmStatus'])->name('kbm-status');

    // Bank Soal & Ujian Live
    Route::get('/bank-soal', [\App\Http\Controllers\BankSoalController::class, 'index'])->name('bank-soal.index');
    Route::get('/bank-soal/create', [\App\Http\Controllers\BankSoalController::class, 'create'])->name('bank-soal.create');
    Route::post('/bank-soal', [\App\Http\Controllers\BankSoalController::class, 'store'])->name('bank-soal.store');
    Route::post('/bank-soal/{id}/pertanyaan', [\App\Http\Controllers\BankSoalController::class, 'storePertanyaan'])->name('bank-soal.pertanyaan.store');
    Route::get('/bank-soal/{id}', [\App\Http\Controllers\BankSoalController::class, 'show'])->name('bank-soal.show');
    Route::get('/bank-soal/{id}/edit', [\App\Http\Controllers\BankSoalController::class, 'edit'])->name('bank-soal.edit');
    Route::put('/bank-soal/{id}', [\App\Http\Controllers\BankSoalController::class, 'update'])->name('bank-soal.update');
    
    // Live Exam
    Route::post('/live-exam/launch', [\App\Http\Controllers\LiveExamController::class, 'launch'])->name('live-exam.launch');
    Route::get('/live-exam/tp-list', [\App\Http\Controllers\LiveExamController::class, 'tpList'])->name('live-exam.tp-list');
    Route::get('/live-exam/{id}/monitor', [\App\Http\Controllers\LiveExamController::class, 'monitor'])->name('live-exam.monitor');
    Route::post('/live-exam/{id}/close', [\App\Http\Controllers\LiveExamController::class, 'close'])->name('live-exam.close');
    Route::get('/live-exam/{id}/laporan-diagnostik', [\App\Http\Controllers\LiveExamController::class, 'laporanDiagnostik'])->name('live-exam.laporan-diagnostik');
    Route::post('/kbm/{id_sesi}/ujian', [\App\Http\Controllers\BankSoalController::class, 'launchUjian'])->name('kbm.ujian.launch');
    Route::post('/kbm/ujian/{id}/tutup', [\App\Http\Controllers\BankSoalController::class, 'closeUjian'])->name('kbm.ujian.close');

    // Upload Materi (Bahan Ajar)
    Route::get('/materi', [\App\Http\Controllers\MaterialController::class, 'index'])->name('materi.index');
    Route::post('/materi', [\App\Http\Controllers\MaterialController::class, 'store'])->name('materi.store');
    Route::delete('/materi/{id}', [\App\Http\Controllers\MaterialController::class, 'destroy'])->name('materi.destroy');
    Route::get('/materi/{id}/download', [\App\Http\Controllers\MaterialController::class, 'download'])->name('materi.download');

    // Tugas / Assignment (dalam sesi KBM)
    Route::prefix('sesi-kbm/{session}/tugas')->name('tugas.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Guru\AssignmentController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Guru\AssignmentController::class, 'store'])->name('store');
        Route::get('/{assignment}', [\App\Http\Controllers\Guru\AssignmentController::class, 'show'])->name('show');
        Route::put('/{assignment}', [\App\Http\Controllers\Guru\AssignmentController::class, 'update'])->name('update');
        Route::delete('/{assignment}', [\App\Http\Controllers\Guru\AssignmentController::class, 'destroy'])->name('destroy');
        Route::post('/{assignment}/toggle', [\App\Http\Controllers\Guru\AssignmentController::class, 'toggleStatus'])->name('toggle');
        Route::post('/{assignment}/submissions/{submission}/grade', [\App\Http\Controllers\Guru\AssignmentController::class, 'grade'])->name('grade');
    });
});

// Siswa routes
Route::middleware(['auth', 'role:STUDENT'])->prefix('siswa')->name('siswa.')->group(function () {
    Route::redirect('/', '/siswa/dashboard');
    Route::redirect('', '/siswa/dashboard');
    Route::post('/ganti-password', [\App\Http\Controllers\AuthController::class, 'changeOwnPassword'])->name('ganti-password');

    Route::get('/dashboard', [\App\Http\Controllers\SiswaController::class, 'dashboard'])->name('dashboard');
    Route::get('/absen-harian', [\App\Http\Controllers\SiswaController::class, 'absenHarianIndex'])->name('absen-harian');
    Route::post('/absen-harian', [\App\Http\Controllers\SiswaController::class, 'simpanAbsenHarian'])->name('absen-harian.store');
    Route::post('/absen-harian/foto-pagi', [\App\Http\Controllers\SiswaController::class, 'uploadFotoPagiKelas'])->name('absen-harian.foto-pagi');
    Route::post('/absen-harian/hapus-foto', [\App\Http\Controllers\SiswaController::class, 'hapusFotoPagiKelas'])->name('absen-harian.hapus-foto');
    Route::get('/scan-qr', [\App\Http\Controllers\SiswaController::class, 'scanQr'])->name('scan-qr');
    Route::post('/scan-qr', [\App\Http\Controllers\SiswaController::class, 'processScan'])->name('process-scan');
    Route::get('/nilai', [\App\Http\Controllers\SiswaController::class, 'nilai'])->name('nilai');
    
    // Ujian Live
    Route::get('/ujian-live', [\App\Http\Controllers\SiswaController::class, 'ujianLive'])->name('ujian-live');
    Route::get('/ujian-live/fetch', [\App\Http\Controllers\SiswaController::class, 'getLiveExam']);
    Route::post('/ujian-live/submit', [\App\Http\Controllers\SiswaController::class, 'submitAnswer']);

    // Kuesioner Evaluasi
    Route::get('/kuesioner', [\App\Http\Controllers\SiswaController::class, 'kuesioner'])->name('kuesioner');
    Route::post('/kuesioner', [\App\Http\Controllers\SiswaController::class, 'submitKuesioner'])->name('kuesioner.submit');

    // Jadwal Kelas
    Route::get('/jadwal', [\App\Http\Controllers\SiswaController::class, 'jadwal'])->name('jadwal');

    // Download Materi (Bahan Ajar & Materi CP)
    Route::get('/materi', [\App\Http\Controllers\MaterialController::class, 'siswaIndex'])->name('materi.index');
    Route::get('/materi/{id}/download', [\App\Http\Controllers\MaterialController::class, 'download'])->name('materi.download');
    Route::get('/materi-cp/{id_cp_material}/download', [\App\Http\Controllers\Siswa\AssignmentController::class, 'downloadCpMaterial'])->name('materi-cp.download');

    // Tugas / Assignment & Alur Belajar CP-TP Siswa
    Route::prefix('tugas')->name('tugas.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Siswa\AssignmentController::class, 'index'])->name('index');
        Route::get('/riwayat', [\App\Http\Controllers\Siswa\AssignmentController::class, 'riwayat'])->name('riwayat');
        Route::get('/{assignment}', [\App\Http\Controllers\Siswa\AssignmentController::class, 'show'])->name('show');
        Route::post('/{assignment}/submit', [\App\Http\Controllers\Siswa\AssignmentController::class, 'submit'])->name('submit');
    });
});

// Wali Kelas routes
Route::middleware(['auth', 'role:TEACHER'])->prefix('walikelas')->name('walikelas.')->group(function () {
    Route::get('/dashboard', [WaliKelasController::class, 'dashboard'])->name('dashboard');
    Route::get('/absen-harian', [WaliKelasController::class, 'absenHarianIndex'])->name('absen-harian');
    Route::post('/absen-harian', [WaliKelasController::class, 'simpanAbsenHarian'])->name('absen-harian.store');
    Route::post('/petugas-absen', [WaliKelasController::class, 'simpanPetugasAbsen'])->name('petugas-absen.store');
    Route::post('/anomali/{id}/resolve', [WaliKelasController::class, 'resolveAnomaly'])->name('anomali.resolve');
    Route::post('/absen-harian/reset-link', [WaliKelasController::class, 'regenerateDailyLinkToken'])->name('absen-harian.reset-link');
    Route::post('/absen-harian/link-setting', [WaliKelasController::class, 'updateDailyLinkSettings'])->name('absen-harian.link-setting');
    Route::post('/absen-harian/toggle-backfill', [WaliKelasController::class, 'toggleStudentBackfill'])->name('absen-harian.toggle-backfill');
    Route::get('/p5-assessment', [WaliKelasController::class, 'p5Assessment'])->name('p5-assessment');
    Route::get('/rapor-kelengkapan', [WaliKelasController::class, 'raporKelengkapanIndex'])->name('rapor-kelengkapan');
    Route::post('/rapor-kelengkapan', [WaliKelasController::class, 'saveRaporKelengkapan'])->name('rapor-kelengkapan.store');
    Route::get('/rapor/cetak-khs/{id_siswa?}', [WaliKelasController::class, 'printKhsSts'])->name('rapor.cetak-khs');
    Route::get('/rapor/cetak-akhir/{id_siswa?}', [WaliKelasController::class, 'printRaporAkhir'])->name('rapor.cetak-akhir');
    Route::get('/jurnal', [WaliKelasController::class, 'jurnalIndex'])->name('jurnal.index');
    Route::get('/pembinaan', [WaliKelasController::class, 'pembinaanIndex'])->name('pembinaan.index');
    Route::post('/pembinaan', [WaliKelasController::class, 'simpanPembinaan'])->name('pembinaan.store');
    Route::delete('/pembinaan/{id}', [WaliKelasController::class, 'hapusPembinaan'])->name('pembinaan.delete');

    // Persetujuan Reset Password Murid
    Route::get('/reset-requests', [\App\Http\Controllers\PasswordResetController::class, 'listStudentRequests'])->name('reset-requests.index');
    Route::post('/reset-requests/{id}/approve', [\App\Http\Controllers\PasswordResetController::class, 'approveStudentRequest'])->name('reset-requests.approve');
    Route::post('/reset-requests/{id}/reject', [\App\Http\Controllers\PasswordResetController::class, 'rejectStudentRequest'])->name('reset-requests.reject');

    // Monitoring Pembelajaran & Nilai (Read-Only khusus Kelas Perwalian)
    Route::get('/monitoring-pembelajaran', [\App\Http\Controllers\MonitoringPembelajaranController::class, 'walikelasIndex'])->name('monitoring-pembelajaran');
    Route::get('/monitoring-pembelajaran/export', [\App\Http\Controllers\MonitoringPembelajaranController::class, 'exportWalikelas'])->name('monitoring-pembelajaran.export');
    Route::get('/perkembangan-giapapp', [\App\Http\Controllers\PracticeReportController::class, 'walikelasIndex'])->name('giapapp.index');
    Route::get('/perkembangan-giapapp/export', [\App\Http\Controllers\PracticeReportController::class, 'exportWalikelas'])->name('giapapp.export');

    // Tugas / Assignment (Rekap kelas perwalian)
    Route::prefix('tugas')->name('tugas.')->group(function () {
        Route::get('/', [\App\Http\Controllers\WaliKelas\AssignmentController::class, 'index'])->name('index');
        Route::get('/{assignment}', [\App\Http\Controllers\WaliKelas\AssignmentController::class, 'show'])->name('show');
        Route::get('/{assignment}/export', [\App\Http\Controllers\WaliKelas\AssignmentController::class, 'export'])->name('export');
    });
});

if (app()->environment(['local', 'development'])) {
    Route::post('/dev/time/update', [\App\Http\Controllers\DevTimeController::class, 'update'])->name('dev.time.update');
    Route::post('/dev/time/reset', [\App\Http\Controllers\DevTimeController::class, 'reset'])->name('dev.time.reset');
    Route::post('/dev/clear-running-data', [\App\Http\Controllers\DevTimeController::class, 'clearRunningData'])
        ->middleware(['auth', 'role:ADMIN'])
        ->name('dev.clear-running-data');
    Route::post('/dev/kbm-session/{id}/bypass-scan', [\App\Http\Controllers\DevTimeController::class, 'bypassScan'])->name('dev.kbm-session.bypass-scan');
    Route::get('/dev/time/current', function() {
        return response()->json([
            'current_time' => now()->toDateTimeString(),
            'is_mock_time' => \Illuminate\Support\Facades\Cache::has('time_offset'),
        ]);
    })->name('dev.time.current');
}

