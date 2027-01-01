<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\JpSchedule;
use App\Models\KbmSession;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Timetable;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AdminMasterController extends Controller
{
    private const DAYS = ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];

    // =========================================================================
    // 1. MASTER GURU (Many-to-Many dengan Mapel)
    // =========================================================================

    public function guruIndex(Request $request)
    {
        $teachers = Teacher::with(['subjects:id_mapel,nama_mapel,kategori_mapel', 'waliKelas:id_kelas,nama_kelas,id_guru_wali', 'user:id,id_guru,email'])
            ->withCount(['timetables', 'classSubjects'])
            ->orderByDesc('is_active')
            ->orderBy('nama_guru')
            ->get();

        $subjects = Subject::where('is_active', true)
            ->orderBy('nama_mapel')
            ->get(['id_mapel', 'nama_mapel', 'kategori_mapel', 'tingkat', 'jurusan']);

        return Inertia::render('Admin/Guru', [
            'teachers' => $teachers,
            'subjects' => $subjects,
            'daysList' => self::DAYS,
        ]);
    }

    public function storeGuru(Request $request)
    {
        $validated = $request->validate([
            'nama_guru' => 'required|string|max:255',
            'kode_guru' => 'nullable|integer|min:1|unique:teachers,kode_guru',
            'no_wa' => 'nullable|string|max:30|unique:teachers,no_wa',
            'shift_pagi' => 'boolean',
            'shift_siang' => 'boolean',
            'hari_tersedia' => 'nullable|array',
            'hari_tersedia_pagi' => 'nullable|array',
            'hari_tersedia_siang' => 'nullable|array',
            'min_jp' => 'nullable|integer|min:0|max:100',
            'max_jp' => 'nullable|integer|min:1|max:100',
            'subject_ids' => 'nullable|array',
            'subject_ids.*' => 'exists:subjects,id_mapel',
            'password' => 'nullable|string|min:4|max:100',
            'is_active' => 'boolean',
            'is_honorer' => 'boolean',
            'is_struktural' => 'boolean',
            'struktural_level' => 'nullable|integer|in:1,2',
            'jabatan_struktural' => 'nullable|string|max:120',
        ]);

        DB::transaction(function () use ($validated) {
            $kodeGuru = $validated['kode_guru'] ?? null;
            if (empty($kodeGuru)) {
                $maxCode = (int) Teacher::max('kode_guru');
                $kodeGuru = max(100, $maxCode + 1);
            }

            $pagiDays = $validated['hari_tersedia_pagi'] ?? ($validated['hari_tersedia'] ?? ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT']);
            $siangDays = $validated['hari_tersedia_siang'] ?? ($validated['hari_tersedia'] ?? ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT']);
            $mergedDays = collect($pagiDays)->merge($siangDays)->unique()->values()->all();

            $teacher = Teacher::create([
                'nama_guru' => $validated['nama_guru'],
                'kode_guru' => $kodeGuru,
                'no_wa' => !empty($validated['no_wa']) ? trim($validated['no_wa']) : null,
                'shift_pagi' => $validated['shift_pagi'] ?? true,
                'shift_siang' => $validated['shift_siang'] ?? true,
                'hari_tersedia' => !empty($mergedDays) ? $mergedDays : ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'],
                'hari_tersedia_pagi' => $pagiDays,
                'hari_tersedia_siang' => $siangDays,
                'min_jp' => $validated['min_jp'] ?? 2,
                'max_jp' => $validated['max_jp'] ?? 60,
                'source' => 'MANUAL',
                'is_active' => $validated['is_active'] ?? true,
                'is_honorer' => $validated['is_honorer'] ?? false,
                'is_struktural' => $validated['is_struktural'] ?? false,
                'struktural_level' => !empty($validated['is_struktural']) ? ($validated['struktural_level'] ?? 2) : null,
                'jabatan_struktural' => !empty($validated['is_struktural']) ? ($validated['jabatan_struktural'] ?? null) : null,
            ]);

            if (!empty($validated['subject_ids'])) {
                $syncData = [];
                foreach ($validated['subject_ids'] as $mapelId) {
                    $syncData[$mapelId] = ['source' => 'MANUAL'];
                }
                $teacher->subjects()->sync($syncData);
            }

            if ($teacher->no_wa) {
                $domain = AppSetting::current()->teacher_email_domain ?? 'guru.lms.com';
                $password = $validated['password'] ?? 'password123';
                User::updateOrCreate(
                    ['id_guru' => $teacher->id_guru],
                    [
                        'name' => $teacher->nama_guru,
                        'email' => $teacher->no_wa . '@' . $domain,
                        'password' => Hash::make($password),
                        'role' => 'TEACHER',
                    ]
                );
            }
        });

        return redirect()->back()->with('success', 'Data guru berhasil ditambahkan!');
    }

    public function updateGuru(Request $request, $id)
    {
        $teacher = Teacher::findOrFail($id);

        $validated = $request->validate([
            'nama_guru' => 'required|string|max:255',
            'kode_guru' => ['nullable', 'integer', 'min:1', Rule::unique('teachers', 'kode_guru')->ignore($teacher->id_guru, 'id_guru')],
            'no_wa' => ['nullable', 'string', 'max:30', Rule::unique('teachers', 'no_wa')->ignore($teacher->id_guru, 'id_guru')],
            'shift_pagi' => 'boolean',
            'shift_siang' => 'boolean',
            'hari_tersedia' => 'nullable|array',
            'hari_tersedia_pagi' => 'nullable|array',
            'hari_tersedia_siang' => 'nullable|array',
            'min_jp' => 'nullable|integer|min:0|max:100',
            'max_jp' => 'nullable|integer|min:1|max:100',
            'subject_ids' => 'nullable|array',
            'subject_ids.*' => 'exists:subjects,id_mapel',
            'password' => 'nullable|string|min:4|max:100',
            'is_active' => 'boolean',
            'is_honorer' => 'boolean',
            'is_struktural' => 'boolean',
            'struktural_level' => 'nullable|integer|in:1,2',
            'jabatan_struktural' => 'nullable|string|max:120',
        ]);

        DB::transaction(function () use ($teacher, $validated) {
            $pagiDays = $validated['hari_tersedia_pagi'] ?? $teacher->hari_tersedia_pagi ?? ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'];
            $siangDays = $validated['hari_tersedia_siang'] ?? $teacher->hari_tersedia_siang ?? ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'];
            $mergedDays = collect($pagiDays)->merge($siangDays)->unique()->values()->all();

            $teacher->update([
                'nama_guru' => $validated['nama_guru'],
                'kode_guru' => $validated['kode_guru'] ?? $teacher->kode_guru,
                'hari_tersedia_pagi' => $pagiDays,
                'hari_tersedia_siang' => $siangDays,
                'hari_tersedia' => !empty($mergedDays) ? $mergedDays : $teacher->hari_tersedia,
                'is_honorer' => array_key_exists('is_honorer', $validated) ? (bool) $validated['is_honorer'] : $teacher->is_honorer,
                'is_struktural' => array_key_exists('is_struktural', $validated) ? (bool) $validated['is_struktural'] : $teacher->is_struktural,
                'struktural_level' => array_key_exists('is_struktural', $validated)
                    ? ($validated['is_struktural'] ? ($validated['struktural_level'] ?? $teacher->struktural_level ?? 2) : null)
                    : $teacher->struktural_level,
                'jabatan_struktural' => array_key_exists('is_struktural', $validated)
                    ? ($validated['is_struktural'] ? ($validated['jabatan_struktural'] ?? null) : null)
                    : $teacher->jabatan_struktural,
                'no_wa' => !empty($validated['no_wa']) ? trim($validated['no_wa']) : null,
                'shift_pagi' => $validated['shift_pagi'] ?? $teacher->shift_pagi,
                'shift_siang' => $validated['shift_siang'] ?? $teacher->shift_siang,
                'hari_tersedia' => $validated['hari_tersedia'] ?? $teacher->hari_tersedia,
                'min_jp' => $validated['min_jp'] ?? $teacher->min_jp,
                'max_jp' => $validated['max_jp'] ?? $teacher->max_jp,
                'is_active' => $validated['is_active'] ?? $teacher->is_active,
            ]);

            if (array_key_exists('subject_ids', $validated)) {
                $syncData = [];
                foreach ($validated['subject_ids'] ?? [] as $mapelId) {
                    $syncData[$mapelId] = ['source' => 'MANUAL'];
                }
                $teacher->subjects()->sync($syncData);
            }

            $user = User::where('id_guru', $teacher->id_guru)->first();
            $domain = AppSetting::current()->teacher_email_domain ?? 'guru.lms.com';
            if ($user) {
                $userData = ['name' => $teacher->nama_guru];
                if ($teacher->no_wa) {
                    $userData['email'] = $teacher->no_wa . '@' . $domain;
                }
                if (!empty($validated['password'])) {
                    $userData['password'] = Hash::make($validated['password']);
                }
                $user->update($userData);
            } elseif ($teacher->no_wa) {
                User::create([
                    'name' => $teacher->nama_guru,
                    'email' => $teacher->no_wa . '@' . $domain,
                    'password' => Hash::make($validated['password'] ?? 'password123'),
                    'role' => 'TEACHER',
                    'id_guru' => $teacher->id_guru,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Data guru berhasil diperbarui!');
    }

    public function deleteGuru($id)
    {
        $teacher = Teacher::findOrFail($id);

        $hasHistory = KbmSession::where('id_guru_aktual', $teacher->id_guru)
            ->orWhere('id_guru_terjadwal', $teacher->id_guru)
            ->exists();

        if ($hasHistory) {
            $teacher->update(['is_active' => false]);
            return redirect()->back()->with('success', 'Guru memiliki riwayat KBM sehingga statusnya dinonaktifkan agar histori nilai/jurnal tetap aman.');
        }

        DB::transaction(function () use ($teacher) {
            Clas::where('id_guru_wali', $teacher->id_guru)->update(['id_guru_wali' => null]);
            User::where('id_guru', $teacher->id_guru)->delete();
            $teacher->delete();
        });

        return redirect()->back()->with('success', 'Data guru berhasil dihapus.');
    }

    public function importGuru(Request $request)
    {
        $request->validate([
            'teachers' => 'required|array|min:1',
            'teachers.*.nama_guru' => 'required|string|max:255',
            'teachers.*.kode_guru' => 'nullable|integer|min:1',
            'teachers.*.no_wa' => 'nullable|string|max:30',
            'teachers.*.is_honorer' => 'nullable|boolean',
            'teachers.*.is_struktural' => 'nullable|boolean',
            'teachers.*.struktural_level' => 'nullable|integer|in:1,2',
            'teachers.*.jabatan_struktural' => 'nullable|string|max:120',
        ]);

        $imported = 0;
        DB::transaction(function () use ($request, &$imported) {
            $domain = AppSetting::current()->teacher_email_domain ?? 'guru.lms.com';
            foreach ($request->teachers as $row) {
                $lookup = !empty($row['kode_guru'])
                    ? ['kode_guru' => (int) $row['kode_guru']]
                    : ['nama_guru' => trim($row['nama_guru'])];

                $kode = !empty($row['kode_guru'])
                    ? (int) $row['kode_guru']
                    : max(100, (int) Teacher::max('kode_guru') + 1);

                $teacher = Teacher::updateOrCreate(
                    $lookup,
                    [
                        'nama_guru' => trim($row['nama_guru']),
                        'kode_guru' => $kode,
                        'no_wa' => !empty($row['no_wa']) ? trim((string) $row['no_wa']) : null,
                        'hari_tersedia' => ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT'],
                        'source' => 'MANUAL',
                        'is_active' => true,
                        'is_honorer' => !empty($row['is_honorer']),
                        'is_struktural' => !empty($row['is_struktural']),
                        'struktural_level' => !empty($row['is_struktural']) ? ((int) ($row['struktural_level'] ?? 2) === 1 ? 1 : 2) : null,
                        'jabatan_struktural' => !empty($row['is_struktural']) && !empty($row['jabatan_struktural']) ? trim((string) $row['jabatan_struktural']) : null,
                    ]
                );

                if ($teacher->no_wa) {
                    User::firstOrCreate(
                        ['id_guru' => $teacher->id_guru],
                        [
                            'name' => $teacher->nama_guru,
                            'email' => $teacher->no_wa . '@' . $domain,
                            'password' => Hash::make('password123'),
                            'role' => 'TEACHER',
                        ]
                    );
                }
                $imported++;
            }
        });

        return redirect()->back()->with('success', "Berhasil mengimpor {$imported} data guru.");
    }

    // =========================================================================
    // 2. MASTER KELAS & ROMBEL
    // =========================================================================

    public function kelasIndex()
    {
        $classes = Clas::with('waliKelas:id_guru,nama_guru,kode_guru')
            ->withCount(['students', 'classSubjects'])
            ->orderByDesc('is_active')
            ->orderBy('tingkat')
            ->orderBy('nama_kelas')
            ->get();

        $teachers = Teacher::where('is_active', true)
            ->orderBy('nama_guru')
            ->get(['id_guru', 'nama_guru', 'kode_guru']);

        return Inertia::render('Admin/Kelas', [
            'classes' => $classes,
            'teachers' => $teachers,
        ]);
    }

    public function storeKelas(Request $request)
    {
        $validated = $request->validate([
            'nama_kelas' => 'required|string|max:100|unique:classes,nama_kelas',
            'nama_resmi_rapor' => 'nullable|string|max:150',
            'shift_operasional' => 'required|in:PAGI,SIANG',
            'tingkat' => 'nullable|string|max:50',
            'jurusan' => 'nullable|string|max:100',
            'id_guru_wali' => 'nullable|exists:teachers,id_guru|unique:classes,id_guru_wali',
            'is_active' => 'boolean',
        ], [
            'id_guru_wali.unique' => 'Guru yang dipilih sudah menjadi wali di kelas lain!',
        ]);

        Clas::create([
            'nama_kelas' => trim($validated['nama_kelas']),
            'nama_resmi_rapor' => !empty($validated['nama_resmi_rapor']) ? trim($validated['nama_resmi_rapor']) : null,
            'shift_operasional' => $validated['shift_operasional'],
            'tingkat' => $validated['tingkat'] ?? null,
            'jurusan' => $validated['jurusan'] ?? null,
            'id_guru_wali' => $validated['id_guru_wali'] ?? null,
            'source' => 'MANUAL',
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()->back()->with('success', 'Kelas baru berhasil ditambahkan!');
    }

    public function updateKelas(Request $request, $id)
    {
        $kelas = Clas::findOrFail($id);

        $validated = $request->validate([
            'nama_kelas' => ['required', 'string', 'max:100', Rule::unique('classes', 'nama_kelas')->ignore($kelas->id_kelas, 'id_kelas')],
            'nama_resmi_rapor' => 'nullable|string|max:150',
            'shift_operasional' => 'required|in:PAGI,SIANG',
            'tingkat' => 'nullable|string|max:50',
            'jurusan' => 'nullable|string|max:100',
            'id_guru_wali' => ['nullable', 'exists:teachers,id_guru', Rule::unique('classes', 'id_guru_wali')->ignore($kelas->id_kelas, 'id_kelas')],
            'is_active' => 'boolean',
        ], [
            'id_guru_wali.unique' => 'Guru yang dipilih sudah menjadi wali di kelas lain!',
        ]);

        $kelas->update([
            'nama_kelas' => trim($validated['nama_kelas']),
            'nama_resmi_rapor' => array_key_exists('nama_resmi_rapor', $validated)
                ? (!empty($validated['nama_resmi_rapor']) ? trim($validated['nama_resmi_rapor']) : null)
                : $kelas->nama_resmi_rapor,
            'shift_operasional' => $validated['shift_operasional'],
            'tingkat' => $validated['tingkat'] ?? null,
            'jurusan' => $validated['jurusan'] ?? null,
            'id_guru_wali' => $validated['id_guru_wali'] ?? null,
            'is_active' => $validated['is_active'] ?? $kelas->is_active,
        ]);

        return redirect()->back()->with('success', 'Data kelas berhasil diperbarui!');
    }

    public function deleteKelas($id)
    {
        $kelas = Clas::findOrFail($id);

        if ($kelas->students()->exists()) {
            return redirect()->back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki siswa terdaftar. Pindahkan siswa terlebih dahulu atau nonaktifkan kelas.');
        }

        if (KbmSession::where('id_kelas', $kelas->id_kelas)->exists()) {
            $kelas->update(['is_active' => false]);
            return redirect()->back()->with('success', 'Kelas memiliki riwayat KBM sehingga statusnya dinonaktifkan.');
        }

        $kelas->delete();
        return redirect()->back()->with('success', 'Data kelas berhasil dihapus.');
    }

    /**
     * Kenaikan Kelas Massal atau Kelulusan Massal (per kelas sumber).
     */
    public function promoteKelas(Request $request)
    {
        $validated = $request->validate([
            'source_class_id' => 'required|exists:classes,id_kelas',
            'action'          => 'required|in:PROMOTE,GRADUATE',
            'target_class_id' => 'required_if:action,PROMOTE|nullable|exists:classes,id_kelas|different:source_class_id',
            'academic_year'   => 'nullable|string|max:20',
            'tanggal_lulus'   => 'nullable|date',
        ]);

        $sourceClass = Clas::findOrFail($validated['source_class_id']);
        $targetClass = ! empty($validated['target_class_id']) ? Clas::find($validated['target_class_id']) : null;

        $affected = DB::transaction(function () use ($validated, $sourceClass) {
            $query = \App\Models\Student::where('id_kelas', $sourceClass->id_kelas)
                ->where('status_siswa', 'AKTIF');

            if ($validated['action'] === 'PROMOTE') {
                $count = $query->update([
                    'id_kelas' => $validated['target_class_id'],
                ]);
            } else {
                $count = $query->update([
                    'status_siswa'   => 'LULUS',
                    'tanggal_keluar' => $validated['tanggal_lulus'] ?? now()->toDateString(),
                    'alasan_keluar'  => 'Lulus / Tamat Belajar',
                    'kelas_terakhir' => $sourceClass->nama_kelas,
                ]);
            }

            if (! empty($validated['academic_year'])) {
                \App\Models\AppSetting::current()->update([
                    'academic_year' => trim($validated['academic_year']),
                ]);
            }

            return $count;
        });

        if ($validated['action'] === 'PROMOTE') {
            return redirect()->back()->with('success', "Berhasil menaikkan/memindahkan {$affected} siswa aktif dari {$sourceClass->nama_kelas} ke {$targetClass?->nama_kelas}.");
        }

        return redirect()->back()->with('success', "Berhasil meluluskan {$affected} siswa aktif dari {$sourceClass->nama_kelas} (status: LULUS).");
    }

    // =========================================================================
    // 3. MASTER MATA PELAJARAN (Many-to-Many dengan Guru + KKM)
    // =========================================================================

    public function mapelIndex()
    {
        $subjects = Subject::with(['teachers:id_guru,nama_guru,kode_guru'])
            ->withCount(['classSubjects', 'teachers'])
            ->orderByDesc('is_active')
            ->orderBy('nama_mapel')
            ->get();

        $teachers = Teacher::where('is_active', true)
            ->orderBy('nama_guru')
            ->get(['id_guru', 'nama_guru', 'kode_guru']);

        return Inertia::render('Admin/Mapel', [
            'subjects' => $subjects,
            'teachers' => $teachers,
        ]);
    }

    public function storeMapel(Request $request)
    {
        $validated = $request->validate([
            'nama_mapel' => 'required|string|max:150|unique:subjects,nama_mapel',
            'nama_resmi_rapor' => 'nullable|string|max:255',
            'grup_rapor_produktif' => 'nullable|string|max:150',
            'kategori_mapel' => 'required|string|max:100',
            'kelompok_rapor' => 'nullable|in:UMUM,KEJURUAN,DASAR_KEAHLIAN',
            'urutan_rapor' => 'nullable|integer|min:1|max:999',
            'tingkat' => 'nullable|string|max:50',
            'jurusan' => 'nullable|string|max:100',
            'kkm' => 'required|integer|min:0|max:100',
            'teacher_ids' => 'nullable|array',
            'teacher_ids.*' => 'exists:teachers,id_guru',
            'is_active' => 'boolean',
        ]);

        DB::transaction(function () use ($validated) {
            $subject = Subject::create([
                'nama_mapel' => trim($validated['nama_mapel']),
                'nama_resmi_rapor' => !empty($validated['nama_resmi_rapor']) ? trim($validated['nama_resmi_rapor']) : null,
                'grup_rapor_produktif' => !empty($validated['grup_rapor_produktif']) ? trim($validated['grup_rapor_produktif']) : null,
                'kategori_mapel' => $validated['kategori_mapel'],
                'kelompok_rapor' => !empty($validated['kelompok_rapor']) ? $validated['kelompok_rapor'] : null,
                'urutan_rapor' => $validated['urutan_rapor'] ?? 99,
                'tingkat' => $validated['tingkat'] ?? null,
                'jurusan' => $validated['jurusan'] ?? null,
                'kkm' => $validated['kkm'],
                'source' => 'MANUAL',
                'is_active' => $validated['is_active'] ?? true,
                'is_honorer' => $validated['is_honorer'] ?? false,
                'is_struktural' => $validated['is_struktural'] ?? false,
                'struktural_level' => !empty($validated['is_struktural']) ? ($validated['struktural_level'] ?? 2) : null,
                'jabatan_struktural' => !empty($validated['is_struktural']) ? ($validated['jabatan_struktural'] ?? null) : null,
            ]);

            if (!empty($validated['teacher_ids'])) {
                $syncData = [];
                foreach ($validated['teacher_ids'] as $guruId) {
                    $syncData[$guruId] = ['source' => 'MANUAL'];
                }
                $subject->teachers()->sync($syncData);
            }
        });

        return redirect()->back()->with('success', 'Mata pelajaran berhasil ditambahkan!');
    }

    public function updateMapel(Request $request, $id)
    {
        $subject = Subject::findOrFail($id);

        $validated = $request->validate([
            'nama_mapel' => ['required', 'string', 'max:150', Rule::unique('subjects', 'nama_mapel')->ignore($subject->id_mapel, 'id_mapel')],
            'nama_resmi_rapor' => 'nullable|string|max:255',
            'grup_rapor_produktif' => 'nullable|string|max:150',
            'kategori_mapel' => 'required|string|max:100',
            'kelompok_rapor' => 'nullable|in:UMUM,KEJURUAN,DASAR_KEAHLIAN',
            'urutan_rapor' => 'nullable|integer|min:1|max:999',
            'tingkat' => 'nullable|string|max:50',
            'jurusan' => 'nullable|string|max:100',
            'kkm' => 'required|integer|min:0|max:100',
            'teacher_ids' => 'nullable|array',
            'teacher_ids.*' => 'exists:teachers,id_guru',
            'is_active' => 'boolean',
        ]);

        DB::transaction(function () use ($subject, $validated) {
            $subject->update([
                'nama_mapel' => trim($validated['nama_mapel']),
                'nama_resmi_rapor' => array_key_exists('nama_resmi_rapor', $validated)
                    ? (!empty($validated['nama_resmi_rapor']) ? trim($validated['nama_resmi_rapor']) : null)
                    : $subject->nama_resmi_rapor,
                'grup_rapor_produktif' => array_key_exists('grup_rapor_produktif', $validated)
                    ? (!empty($validated['grup_rapor_produktif']) ? trim($validated['grup_rapor_produktif']) : null)
                    : $subject->grup_rapor_produktif,
                'kategori_mapel' => $validated['kategori_mapel'],
                'kelompok_rapor' => array_key_exists('kelompok_rapor', $validated)
                    ? (!empty($validated['kelompok_rapor']) ? $validated['kelompok_rapor'] : null)
                    : $subject->kelompok_rapor,
                'urutan_rapor' => array_key_exists('urutan_rapor', $validated) && $validated['urutan_rapor'] !== null
                    ? (int) $validated['urutan_rapor']
                    : ($subject->urutan_rapor ?? 99),
                'tingkat' => $validated['tingkat'] ?? null,
                'jurusan' => $validated['jurusan'] ?? null,
                'kkm' => $validated['kkm'],
                'is_active' => $validated['is_active'] ?? $subject->is_active,
            ]);

            if (array_key_exists('teacher_ids', $validated)) {
                $syncData = [];
                foreach ($validated['teacher_ids'] ?? [] as $guruId) {
                    $syncData[$guruId] = ['source' => 'MANUAL'];
                }
                $subject->teachers()->sync($syncData);
            }
        });

        return redirect()->back()->with('success', 'Mata pelajaran & guru pengampu berhasil diperbarui!');
    }

    public function deleteMapel($id)
    {
        $subject = Subject::findOrFail($id);

        $hasHistory = KbmSession::where('id_mapel', $subject->id_mapel)->exists();
        if ($hasHistory) {
            $subject->update(['is_active' => false]);
            return redirect()->back()->with('success', 'Mapel memiliki riwayat KBM sehingga statusnya dinonaktifkan agar histori nilai tetap aman.');
        }

        $subject->delete();
        return redirect()->back()->with('success', 'Mata pelajaran berhasil dihapus.');
    }

    // =========================================================================
    // 4. ALOKASI MAPEL KELAS (ClassSubjects - Struktur Kurikulum Rombel)
    // =========================================================================

    public function kurikulumKelasIndex(Request $request)
    {
        $classes = Clas::where('is_active', true)
            ->orderBy('tingkat')
            ->orderBy('nama_kelas')
            ->get();

        $selectedKelasId = $request->input('id_kelas', $classes->first()?->id_kelas);

        $allAllocations = ClassSubject::with([
            'clas:id_kelas,nama_kelas,tingkat,jurusan,shift_operasional',
            'subject:id_mapel,nama_mapel,kategori_mapel,kkm',
            'guruMutlak:id_guru,nama_guru,kode_guru',
        ])
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->withCount('timetables')
            ->get();

        $allocations = $allAllocations
            ->when($selectedKelasId, fn ($c) => $c->where('id_kelas', (int) $selectedKelasId))
            ->sortBy(fn ($item) => $item->subject?->nama_mapel ?? '')
            ->values();

        $subjects = Subject::with(['teachers:id_guru,nama_guru,kode_guru'])
            ->where('is_active', true)
            ->orderBy('nama_mapel')
            ->get();

        $teachersRaw = Teacher::with(['subjects:id_mapel,nama_mapel,kategori_mapel'])
            ->where('is_active', true)
            ->orderBy('nama_guru')
            ->get(['id_guru', 'nama_guru', 'kode_guru', 'no_wa']);

        // Susun data berbasis Guru -> Daftar Mapel yang Diampu -> Di Kelas Mana Saja
        $allocationsByGuru = $allAllocations->whereNotNull('id_guru_mutlak')->groupBy('id_guru_mutlak');

        $teacherAllocations = $teachersRaw->map(function ($guru) use ($allocationsByGuru) {
            $guruAllocs = $allocationsByGuru->get($guru->id_guru, collect());
            $allocsByMapel = $guruAllocs->groupBy('id_mapel');

            // Gabungkan mapel dari relasi M2M (teacher_subjects) dan yang sudah teralokasi di class_subjects
            $mapelMap = collect();
            foreach ($guru->subjects as $sub) {
                $mapelMap->put($sub->id_mapel, [
                    'id_mapel' => $sub->id_mapel,
                    'nama_mapel' => $sub->nama_mapel,
                    'kategori_mapel' => $sub->kategori_mapel,
                ]);
            }
            foreach ($guruAllocs as $al) {
                if ($al->subject && !$mapelMap->has($al->id_mapel)) {
                    $mapelMap->put($al->id_mapel, [
                        'id_mapel' => $al->id_mapel,
                        'nama_mapel' => $al->subject->nama_mapel,
                        'kategori_mapel' => $al->subject->kategori_mapel,
                    ]);
                }
            }

            $mapelList = $mapelMap->values()->map(function ($m) use ($allocsByMapel) {
                $items = $allocsByMapel->get($m['id_mapel'], collect());
                $kelasItems = $items->map(fn ($cs) => [
                    'id_class_subject' => $cs->id_class_subject,
                    'id_kelas' => $cs->id_kelas,
                    'nama_kelas' => $cs->clas->nama_kelas ?? '-',
                    'tingkat' => $cs->clas->tingkat ?? '',
                    'shift' => $cs->clas->shift_operasional ?? 'PAGI',
                    'durasi_jp' => $cs->durasi_jp ?? 2,
                ])->sortBy('nama_kelas')->values();

                return [
                    'id_mapel' => $m['id_mapel'],
                    'nama_mapel' => $m['nama_mapel'],
                    'kategori_mapel' => $m['kategori_mapel'],
                    'default_jp' => $kelasItems->first()['durasi_jp'] ?? 2,
                    'classes' => $kelasItems,
                ];
            })->sortBy('nama_mapel')->values();

            return [
                'id_guru' => $guru->id_guru,
                'nama_guru' => $guru->nama_guru,
                'kode_guru' => $guru->kode_guru,
                'total_kelas' => $guruAllocs->count(),
                'total_jp' => (int) $guruAllocs->sum('durasi_jp'),
                'subjects' => $mapelList,
            ];
        })->values();

        // Peta pemilik kelas+mapel saat ini agar UI bisa memberi info jika kelas sudah dipegang guru lain
        $classSubjectOwners = $allAllocations
            ->whereNotNull('id_guru_mutlak')
            ->map(fn ($cs) => [
                'id_class_subject' => $cs->id_class_subject,
                'id_kelas' => $cs->id_kelas,
                'id_mapel' => $cs->id_mapel,
                'id_guru_mutlak' => $cs->id_guru_mutlak,
                'nama_guru' => $cs->guruMutlak->nama_guru ?? '-',
                'durasi_jp' => $cs->durasi_jp ?? 2,
            ])
            ->values();

        $unassignedWithTimetableCount = ClassSubject::whereNull('id_guru_mutlak')
            ->whereHas('timetables', fn ($q) => $q->whereNotNull('id_guru'))
            ->count();

        return Inertia::render('Admin/KurikulumKelas', [
            'classes' => $classes,
            'selectedKelasId' => $selectedKelasId ? (int) $selectedKelasId : null,
            'allocations' => $allocations,
            'subjects' => $subjects,
            'teachers' => $teachersRaw,
            'teacherAllocations' => $teacherAllocations,
            'classSubjectOwners' => $classSubjectOwners,
            'unassignedWithTimetableCount' => $unassignedWithTimetableCount,
        ]);
    }

    /**
     * Sinkronkan penugasan guru (id_guru_mutlak) yang masih kosong pada class_subjects
     * dari tabel timetable hasil solver SITAB.
     */
    public function syncAllocationsFromTimetable()
    {
        $updated = 0;

        DB::transaction(function () use (&$updated) {
            $unassigned = ClassSubject::whereNull('id_guru_mutlak')
                ->whereHas('timetables', fn ($q) => $q->whereNotNull('id_guru'))
                ->with(['timetables' => fn ($q) => $q->whereNotNull('id_guru')])
                ->get();

            foreach ($unassigned as $cs) {
                $guruId = $cs->timetables->first()?->id_guru;
                if ($guruId) {
                    $cs->update(['id_guru_mutlak' => $guruId]);
                    \App\Models\TeacherSubject::firstOrCreate(
                        ['id_guru' => $guruId, 'id_mapel' => $cs->id_mapel],
                        ['source' => 'SITAB']
                    );
                    $updated++;
                }
            }
        });

        return redirect()->back()->with('success', "Berhasil menarik {$updated} penugasan guru pengampu dari jadwal Timetable!");
    }

    /**
     * Simpan Alokasi Mengajar Berbasis Guru -> Mapel -> Daftar Kelas sekaligus
     */
    public function syncTeacherAllocations(Request $request)
    {
        $validated = $request->validate([
            'id_guru' => 'required|exists:teachers,id_guru',
            'id_mapel' => 'required|exists:subjects,id_mapel',
            'durasi_jp' => 'required|integer|min:1|max:24',
            'kelas_ids' => 'nullable|array',
            'kelas_ids.*' => 'exists:classes,id_kelas',
        ]);

        $idGuru = (int) $validated['id_guru'];
        $idMapel = (int) $validated['id_mapel'];
        $durasiJp = (int) $validated['durasi_jp'];
        $kelasIds = collect($validated['kelas_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();

        DB::transaction(function () use ($idGuru, $idMapel, $durasiJp, $kelasIds) {
            // Pastikan relasi M2M Guru <-> Mapel tercatat di teacher_subjects
            \App\Models\TeacherSubject::updateOrCreate(
                ['id_guru' => $idGuru, 'id_mapel' => $idMapel],
                ['source' => 'MANUAL']
            );

            // Hapus/lepaskan kelas yang sebelumnya dipegang guru ini untuk mapel ini namun kini di-uncheck
            $removedAllocations = ClassSubject::withCount('timetables')
                ->where('id_guru_mutlak', $idGuru)
                ->where('id_mapel', $idMapel)
                ->when($kelasIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id_kelas', $kelasIds))
                ->get();

            foreach ($removedAllocations as $rem) {
                if ($rem->timetables_count > 0) {
                    $rem->update(['id_guru_mutlak' => null]);
                } else {
                    $rem->delete();
                }
            }

            // Upsert kelas yang dipilih untuk guru & mapel ini
            $subject = Subject::find($idMapel);
            $isMultiGuru = $this->isProduktifSubject($subject);

            foreach ($kelasIds as $idKelas) {
                $lookup = $isMultiGuru
                    ? ['id_kelas' => $idKelas, 'id_mapel' => $idMapel, 'id_guru_mutlak' => $idGuru]
                    : ['id_kelas' => $idKelas, 'id_mapel' => $idMapel];

                ClassSubject::updateOrCreate(
                    $lookup,
                    [
                        'durasi_jp' => $durasiJp,
                        'id_guru_mutlak' => $idGuru,
                        'source' => 'MANUAL',
                    ]
                );
            }
        });

        $guru = Teacher::find($idGuru);
        $mapel = Subject::find($idMapel);

        return redirect()->back()->with('success', "Alokasi mengajar {$guru?->nama_guru} untuk mapel {$mapel?->nama_mapel} ({$kelasIds->count()} kelas) berhasil disimpan!");
    }

    private function isProduktifSubject(?Subject $subject): bool
    {
        if (!$subject) {
            return false;
        }
        $kat = mb_strtolower((string) ($subject->kategori_mapel ?? ''));
        return str_contains($kat, 'kejuruan')
            || str_contains($kat, 'produktif')
            || !empty($subject->grup_rapor_produktif);
    }

    public function storeClassSubject(Request $request)
    {
        $validated = $request->validate([
            'id_kelas' => 'required|exists:classes,id_kelas',
            'id_mapel' => 'required|exists:subjects,id_mapel',
            'durasi_jp' => 'required|integer|min:1|max:24',
            'id_guru_mutlak' => 'nullable|exists:teachers,id_guru',
        ]);

        $subject = Subject::find($validated['id_mapel']);
        $isMultiGuru = $this->isProduktifSubject($subject) && !empty($validated['id_guru_mutlak']);
        $lookup = $isMultiGuru
            ? [
                'id_kelas' => $validated['id_kelas'],
                'id_mapel' => $validated['id_mapel'],
                'id_guru_mutlak' => $validated['id_guru_mutlak'],
            ]
            : [
                'id_kelas' => $validated['id_kelas'],
                'id_mapel' => $validated['id_mapel'],
            ];

        ClassSubject::updateOrCreate(
            $lookup,
            [
                'durasi_jp' => $validated['durasi_jp'],
                'id_guru_mutlak' => $validated['id_guru_mutlak'] ?? null,
                'source' => 'MANUAL',
            ]
        );

        return redirect()->back()->with('success', 'Alokasi mapel kelas berhasil disimpan!');
    }

    public function deleteClassSubject($id)
    {
        $cs = ClassSubject::findOrFail($id);
        $cs->delete();

        return redirect()->back()->with('success', 'Alokasi mapel dari kelas berhasil dihapus.');
    }

    public function copyClassSubjects(Request $request)
    {
        $validated = $request->validate([
            'source_kelas_id' => 'required|exists:classes,id_kelas|different:target_kelas_id',
            'target_kelas_id' => 'required|exists:classes,id_kelas',
        ]);

        $sourceAllocations = ClassSubject::with('subject')->where('id_kelas', $validated['source_kelas_id'])->get();
        if ($sourceAllocations->isEmpty()) {
            return redirect()->back()->with('error', 'Kelas sumber belum memiliki alokasi mata pelajaran.');
        }

        $copied = 0;
        foreach ($sourceAllocations as $item) {
            $isMultiGuru = $this->isProduktifSubject($item->subject) && !empty($item->id_guru_mutlak);
            $lookup = $isMultiGuru
                ? [
                    'id_kelas' => $validated['target_kelas_id'],
                    'id_mapel' => $item->id_mapel,
                    'id_guru_mutlak' => $item->id_guru_mutlak,
                ]
                : [
                    'id_kelas' => $validated['target_kelas_id'],
                    'id_mapel' => $item->id_mapel,
                ];

            ClassSubject::updateOrCreate(
                $lookup,
                [
                    'durasi_jp' => $item->durasi_jp,
                    'id_guru_mutlak' => $item->id_guru_mutlak,
                    'source' => 'MANUAL',
                ]
            );
            $copied++;
        }

        return redirect()->back()->with('success', "Berhasil menyalin {$copied} alokasi mapel ke kelas tujuan.");
    }

    // =========================================================================
    // 5. PENYUSUN JADWAL PELAJARAN (TIMETABLE) & CRUD JADWAL JP
    // =========================================================================

    public function storeJadwalJp(Request $request)
    {
        $validated = $request->validate([
            'shift' => 'required|in:PAGI,SIANG',
            'hari' => 'required|in:SENIN,SELASA,RABU,KAMIS,JUMAT,SABTU',
            'jam_ke' => 'nullable|integer|min:1|max:20',
            'waktu_mulai' => 'required|date_format:H:i',
            'waktu_selesai' => 'required|date_format:H:i|after:waktu_mulai',
            'is_kbm' => 'required|boolean',
            'keterangan' => 'nullable|string|max:100',
            'apply_to_all_days' => 'boolean',
        ]);

        $targetDays = !empty($validated['apply_to_all_days']) ? self::DAYS : [$validated['hari']];

        DB::transaction(function () use ($validated, $targetDays) {
            foreach ($targetDays as $day) {
                JpSchedule::updateOrCreate(
                    [
                        'shift' => $validated['shift'],
                        'hari' => $day,
                        'waktu_mulai' => $validated['waktu_mulai'] . ':00',
                    ],
                    [
                        'jam_ke' => $validated['is_kbm'] ? $validated['jam_ke'] : null,
                        'waktu_selesai' => $validated['waktu_selesai'] . ':00',
                        'is_kbm' => $validated['is_kbm'],
                        'keterangan' => $validated['is_kbm'] ? null : ($validated['keterangan'] ?: 'Istirahat'),
                    ]
                );
            }
        });

        $this->clearJpScheduleCache();

        return redirect()->back()->with('success', 'Slot Jadwal JP berhasil ditambahkan!');
    }

    public function deleteJadwalJp($id)
    {
        JpSchedule::findOrFail($id)->delete();
        $this->clearJpScheduleCache();

        return redirect()->back()->with('success', 'Slot Jadwal JP berhasil dihapus.');
    }

    public function timetableIndex(Request $request)
    {
        $classes = Clas::where('is_active', true)
            ->orderBy('tingkat')
            ->orderBy('nama_kelas')
            ->get();

        $selectedKelasId = $request->input('id_kelas', $classes->first()?->id_kelas);
        $selectedClass = $classes->firstWhere('id_kelas', (int) $selectedKelasId);

        $classSubjects = ClassSubject::with(['subject:id_mapel,nama_mapel,kategori_mapel', 'guruMutlak:id_guru,nama_guru,kode_guru'])
            ->where('id_kelas', $selectedKelasId)
            ->get();

        $timetables = Timetable::with([
            'classSubject.subject:id_mapel,nama_mapel',
            'classSubject.clas:id_kelas,nama_kelas,shift_operasional',
            'teacher:id_guru,nama_guru,kode_guru',
        ])
            ->whereHas('classSubject', fn ($q) => $q->where('id_kelas', $selectedKelasId))
            ->get();

        // Daftar slot JP untuk shift kelas yang dipilih
        $shift = $selectedClass?->shift_operasional ?? 'PAGI';
        $jpSlots = JpSchedule::where('shift', $shift)
            ->where('is_kbm', true)
            ->orderByRaw("FIELD(hari, 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU')")
            ->orderBy('jam_ke')
            ->get();

        $nonKbmSlots = JpSchedule::where('shift', $shift)
            ->where('is_kbm', false)
            ->get(['hari', 'jam_ke', 'keterangan']);

        // Jika belum ada JP di DB, siapkan jam default 1..10 agar UI tetap bisa dipakai standalone
        $maxJam = max(10, (int) ($jpSlots->max('jam_ke') ?? 10));

        $teachers = Teacher::with('subjects:id_mapel')
            ->where('is_active', true)
            ->orderBy('nama_guru')
            ->get(['id_guru', 'nama_guru', 'kode_guru', 'shift_pagi', 'shift_siang']);

        // 1. Deteksi Jadwal Bentrok (1 guru mengajar > 1 kelas di hari & jam_ke yang sama)
        $allTimetables = Timetable::with([
            'teacher:id_guru,nama_guru',
            'classSubject:id_class_subject,id_kelas,id_mapel',
            'classSubject.clas:id_kelas,nama_kelas,shift_operasional',
            'classSubject.subject:id_mapel,nama_mapel',
        ])->get();

        $scheduleConflicts = $allTimetables
            ->filter(fn ($t) => $t->id_guru !== null)
            ->groupBy(fn ($t) => $t->id_guru . '|' . strtoupper((string) ($t->classSubject?->clas?->shift_operasional ?? 'PAGI')) . '|' . $t->hari . '|' . $t->jam_ke)
            ->filter(fn ($grp) => $grp->count() > 1)
            ->map(function ($grp) {
                $first = $grp->first();
                $shift = strtoupper((string) ($first->classSubject?->clas?->shift_operasional ?? 'PAGI'));
                return [
                    'id_guru' => (int) $first->id_guru,
                    'nama_guru' => $first->teacher?->nama_guru ?? 'Guru #' . $first->id_guru,
                    'shift' => $shift,
                    'hari' => $first->hari,
                    'jam_ke' => (int) $first->jam_ke,
                    'kelas_list' => $grp->map(fn ($t) => $t->classSubject?->clas?->nama_kelas ?? '-')->unique()->values()->all(),
                    'kelas_ids' => $grp->map(fn ($t) => (int) ($t->classSubject?->id_kelas ?? 0))->unique()->values()->all(),
                ];
            })
            ->values();

        // 2. Deteksi Slot Kosong Per Kelas (berdasarkan jp_schedules is_kbm = true)
        $allJpKbm = JpSchedule::where('is_kbm', true)
            ->orderBy('jam_ke')
            ->get()
            ->groupBy(fn ($j) => strtoupper((string) $j->shift));

        $filledByClass = [];
        foreach ($allTimetables as $t) {
            $cid = (int) ($t->classSubject?->id_kelas ?? 0);
            if ($cid > 0) {
                $filledByClass[$cid][$t->hari . '|' . $t->jam_ke] = true;
            }
        }

        $emptySlotsSummary = [];
        foreach ($classes as $cls) {
            $clsShift = strtoupper((string) ($cls->shift_operasional ?? 'PAGI'));
            $shiftSlots = $allJpKbm->get($clsShift, collect());
            if ($shiftSlots->isEmpty()) {
                continue;
            }
            $missing = [];
            foreach ($shiftSlots as $slot) {
                $key = $slot->hari . '|' . $slot->jam_ke;
                if (empty($filledByClass[$cls->id_kelas][$key])) {
                    $missing[] = [
                        'hari' => $slot->hari,
                        'jam_ke' => (int) $slot->jam_ke,
                    ];
                }
            }
            if (!empty($missing)) {
                $emptySlotsSummary[] = [
                    'id_kelas' => (int) $cls->id_kelas,
                    'nama_kelas' => $cls->nama_kelas,
                    'shift' => $clsShift,
                    'total_slot_kbm' => $shiftSlots->count(),
                    'empty_count' => count($missing),
                    'empty_slots' => $missing,
                ];
            }
        }

        return Inertia::render('Admin/Timetable', [
            'classes' => $classes,
            'selectedKelasId' => $selectedKelasId ? (int) $selectedKelasId : null,
            'selectedClass' => $selectedClass,
            'classSubjects' => $classSubjects,
            'timetables' => $timetables,
            'jpSlots' => $jpSlots,
            'nonKbmSlots' => $nonKbmSlots,
            'maxJam' => $maxJam,
            'teachers' => $teachers,
            'days' => self::DAYS,
            'scheduleConflicts' => $scheduleConflicts,
            'emptySlotsSummary' => $emptySlotsSummary,
        ]);
    }

    public function storeTimetableSlot(Request $request)
    {
        $validated = $request->validate([
            'id_class_subject' => 'required|exists:class_subjects,id_class_subject',
            'hari' => 'required|in:SENIN,SELASA,RABU,KAMIS,JUMAT,SABTU',
            'jam_ke' => 'required|integer|min:1|max:20',
            'id_guru' => 'nullable|exists:teachers,id_guru',
            'is_fallback' => 'boolean',
        ]);

        $targetCs = ClassSubject::with('clas')->findOrFail($validated['id_class_subject']);
        $targetShift = $targetCs->clas->shift_operasional ?? 'PAGI';
        $idGuru = $validated['id_guru'] ?? $targetCs->id_guru_mutlak;

        // Validasi bentrok jadwal guru di kelas lain pada hari, shift, dan jam_ke yang sama
        if ($idGuru) {
            $conflict = Timetable::with(['classSubject.clas', 'classSubject.subject'])
                ->where('hari', $validated['hari'])
                ->where('jam_ke', $validated['jam_ke'])
                ->where('id_guru', $idGuru)
                ->whereHas('classSubject.clas', function ($q) use ($targetShift, $targetCs) {
                    $q->where('shift_operasional', $targetShift)
                      ->where('classes.id_kelas', '!=', $targetCs->id_kelas);
                })
                ->first();

            if ($conflict) {
                $conflictClass = $conflict->classSubject?->clas?->nama_kelas ?? 'kelas lain';
                $conflictMapel = $conflict->classSubject?->subject?->nama_mapel ?? '';
                return redirect()->back()->with('error', "Bentrok jadwal! Guru tersebut sudah terjadwal di {$conflictClass} ({$conflictMapel}) pada {$validated['hari']} Jam ke-{$validated['jam_ke']} ({$targetShift}).");
            }
        }

        DB::transaction(function () use ($targetCs, $validated, $idGuru) {
            // Hapus slot lama milik kelas ini di hari & jam_ke yang sama (jika mengganti mapel di slot tersebut)
            Timetable::where('hari', $validated['hari'])
                ->where('jam_ke', $validated['jam_ke'])
                ->whereHas('classSubject', fn ($q) => $q->where('id_kelas', $targetCs->id_kelas))
                ->delete();

            Timetable::create([
                'id_class_subject' => $targetCs->id_class_subject,
                'hari' => $validated['hari'],
                'jam_ke' => $validated['jam_ke'],
                'id_guru' => $idGuru,
                'is_fallback' => $validated['is_fallback'] ?? false,
                'source' => 'MANUAL',
            ]);
        });

        return redirect()->back()->with('success', "Slot jadwal {$validated['hari']} Jam ke-{$validated['jam_ke']} berhasil disimpan.");
    }

    public function deleteTimetableSlot($id)
    {
        Timetable::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Slot jadwal berhasil dikosongkan.');
    }

    public function refreshTodayKbm()
    {
        $today = Carbon::today()->toDateString();
        Cache::forget('kbm_generated_' . $today);
        Artisan::call('kbm:generate-today', ['--date' => $today]);

        return redirect()->back()->with('success', 'Sesi KBM hari ini berhasil disinkronkan dengan jadwal terbaru.');
    }

    /**
     * Mode Sederhana: Admin membuka sesi atas nama Guru Pengganti (Inval)
     * Tercatat sebagai jam mengajar guru pengganti & dibatasi maks 1 sesi per Kelas+Mapel per hari.
     */
    public function openSubstituteSession(Request $request)
    {
        $validated = $request->validate([
            'id_class_subject' => 'required|exists:class_subjects,id_class_subject',
            'id_guru_pengganti' => 'required|exists:teachers,id_guru',
            'materi_log' => 'nullable|string|max:255',
        ]);

        $cs = ClassSubject::with(['clas', 'subject'])->findOrFail($validated['id_class_subject']);
        $today = Carbon::today()->toDateString();

        $alreadyExists = KbmSession::where('tanggal', $today)
            ->where('id_kelas', $cs->id_kelas)
            ->where('id_mapel', $cs->id_mapel)
            ->when($cs->id_guru_mutlak, fn ($q) => $q->where('id_guru_terjadwal', $cs->id_guru_mutlak))
            ->whereNotIn('status_sesi', ['KOSONG'])
            ->exists();

        if ($alreadyExists) {
            return redirect()->back()->with('error', "Sesi untuk {$cs->clas?->nama_kelas} - {$cs->subject?->nama_mapel} milik guru tersebut sudah dibuka hari ini.");
        }

        DB::transaction(function () use ($cs, $validated, $today) {
            $session = KbmSession::create([
                'tanggal' => $today,
                'id_timetable' => null,
                'id_kelas' => $cs->id_kelas,
                'id_mapel' => $cs->id_mapel,
                'jam_ke' => null,
                'jumlah_jp' => $cs->durasi_jp ?? 1,
                'mode_sesi' => 'SIMPLE',
                'id_guru_terjadwal' => $cs->id_guru_mutlak,
                'id_guru_aktual' => $validated['id_guru_pengganti'],
                'status_sesi' => 'AKTIF',
                'status_guru' => 'HADIR',
                'waktu_scan_masuk' => now(),
                'materi_log' => $validated['materi_log'] ?: 'Sesi Guru Pengganti (Inval)',
            ]);

            $dailyMap = \App\Models\StudentDailyAttendance::where('id_kelas', $cs->id_kelas)
                ->where('tanggal', $today)
                ->get()
                ->keyBy('id_siswa');

            $students = \App\Models\Student::where('id_kelas', $cs->id_kelas)->get();
            foreach ($students as $s) {
                $initialStatus = $dailyMap->has($s->id_siswa) ? $dailyMap->get($s->id_siswa)->status : 'HADIR';
                \App\Models\StudentAttendance::updateOrCreate(
                    [
                        'id_kbm_session' => $session->id,
                        'id_siswa' => $s->id_siswa,
                    ],
                    [
                        'status' => $initialStatus,
                        'metode' => 'SYSTEM',
                        'waktu_presensi' => null,
                    ]
                );
            }
        });

        $guru = Teacher::find($validated['id_guru_pengganti']);
        return redirect()->back()->with('success', "Sesi pengganti {$cs->clas?->nama_kelas} ({$cs->subject?->nama_mapel}) berhasil dibuka atas nama {$guru?->nama_guru} ({$cs->durasi_jp} JP)!");
    }

    private function clearJpScheduleCache(): void
    {
        for ($d = 0; $d <= 6; $d++) {
            Cache::forget('jp_schedules_today_' . $d);
        }
    }
}
