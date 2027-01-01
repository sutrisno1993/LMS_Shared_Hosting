<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Models\Material;
use App\Models\ClassSubject;
use App\Models\Student;
use App\Models\Timetable;
use App\Services\CpTpLearningService;

class MaterialController extends Controller
{
    // ==========================================
    // GURU METHODS
    // ==========================================

    public function index()
    {
        $user = Auth::user();

        // Ambil daftar kelas dan mapel yang diajar guru melalui Timetable maupun Alokasi Mengajar
        $timetableList = Timetable::with(['classSubject.clas', 'classSubject.subject'])
            ->where('id_guru', $user->id_guru)
            ->get();

        $allocList = ClassSubject::with(['clas', 'subject'])
            ->where('id_guru_mutlak', $user->id_guru)
            ->get();

        $kelasList = $timetableList->map(fn ($t) => $t->classSubject->clas ?? null)
            ->merge($allocList->pluck('clas'))
            ->filter()
            ->unique('id_kelas')
            ->values();

        $mapelList = $timetableList->map(fn ($t) => $t->classSubject->subject ?? null)
            ->merge($allocList->pluck('subject'))
            ->filter()
            ->unique('id_mapel')
            ->values();

        // Ambil materi yang diupload oleh guru ini
        $materials = Material::with(['clas', 'subject'])
            ->where('id_guru', $user->id_guru)
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Guru/Materi', [
            'kelasList' => $kelasList,
            'mapelList' => $mapelList,
            'materials' => $materials,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'judul' => 'required|string|max:100',
            'deskripsi' => 'nullable|string',
            'id_kelas' => 'required|exists:classes,id_kelas',
            'id_mapel' => 'required|exists:subjects,id_mapel',
            'file' => 'required|file|max:20480', // Maks 20MB
            'auto_copy_same_grade' => 'nullable|boolean',
        ]);

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('materials', 'public');
            $fileName = $file->getClientOriginalName();
            $fileSize = $file->getSize();

            $targetClassIds = [(int) $request->id_kelas];
            if ($request->boolean('auto_copy_same_grade', true)) {
                $siblings = app(CpTpLearningService::class)->getSameGradeSiblingClassIds(
                    (int) $user->id_guru,
                    (int) $request->id_kelas,
                    (int) $request->id_mapel
                );
                $targetClassIds = array_values(array_unique(array_merge($targetClassIds, $siblings)));
            }

            foreach ($targetClassIds as $targetClassId) {
                Material::create([
                    'id_guru' => $user->id_guru,
                    'id_mapel' => $request->id_mapel,
                    'id_kelas' => $targetClassId,
                    'judul' => $request->judul,
                    'deskripsi' => $request->deskripsi,
                    'file_path' => $path,
                    'file_name' => $fileName,
                    'file_size' => $fileSize,
                ]);
            }

            $copiedCount = count($targetClassIds) - 1;
            $msg = $copiedCount > 0
                ? "Materi berhasil diunggah dan otomatis disalin ke {$copiedCount} kelas sejajar (grade & mapel sama)."
                : 'Materi berhasil diunggah.';

            return redirect()->back()->with('message', $msg);
        }

        return redirect()->back()->with('error', 'Gagal mengunggah file.');
    }

    public function destroy($id)
    {
        $user = Auth::user();
        $material = Material::where('id_guru', $user->id_guru)->findOrFail($id);

        // Hapus file fisik hanya jika tidak lagi dipakai oleh salinan materi di kelas lain
        $stillUsedElsewhere = Material::where('file_path', $material->file_path)
            ->where('id_materi', '!=', $material->id_materi)
            ->exists();

        if (!$stillUsedElsewhere && Storage::disk('public')->exists($material->file_path)) {
            Storage::disk('public')->delete($material->file_path);
        }

        $material->delete();

        return redirect()->back()->with('message', 'Materi berhasil dihapus.');
    }

    // ==========================================
    // SISWA METHODS
    // ==========================================

    public function siswaIndex(Request $request)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->findOrFail($user->id_siswa);

        // Ambil daftar mata pelajaran untuk kelas siswa ini
        $classSubjects = ClassSubject::with(['subject'])
            ->where('id_kelas', $siswa->id_kelas)
            ->get();

        $selectedMapel = $request->input('id_mapel', $classSubjects->first()->id_mapel ?? null);

        $babs = [];
        $tpProgress = [];

        if ($selectedMapel) {
            $babs = \App\Models\Bab::with(['sub_materis.aktivitas_pembelajarans', 'learning_objectives'])
                ->where('id_mapel', $selectedMapel)
                ->orderBy('urutan')
                ->get();

            $gradingService = new \App\Services\GradingService();
            $tpProgress = $gradingService->calculateStudentTpProgress($siswa->id_siswa, $selectedMapel);
        }

        return Inertia::render('Siswa/Materi', [
            'classSubjects' => $classSubjects,
            'selectedMapel' => $selectedMapel,
            'babs' => $babs,
            'tpProgress' => $tpProgress,
        ]);
    }

    public function download($id)
    {
        $material = Material::findOrFail($id);

        if (!Storage::disk('public')->exists($material->file_path)) {
            abort(404, 'File tidak ditemukan di server.');
        }

        return Storage::disk('public')->download($material->file_path, $material->file_name);
    }
}
