<?php

namespace App\Http\Controllers;

use App\Models\Clas;
use App\Models\Questionnaire;
use App\Models\QuestionnaireResponse;
use App\Models\Student;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PublicKuesionerController extends Controller
{
    public function show(string $token, int $id_kelas)
    {
        $q = Questionnaire::with('questions')
            ->where('public_token', $token)
            ->where('tipe', 'WALI_KELAS')
            ->firstOrFail();

        $kelas = Clas::with('waliKelas:id_guru,nama_guru')->findOrFail($id_kelas);

        if (!$kelas->id_guru_wali) {
            abort(404, 'Kelas ini belum memiliki Wali Kelas.');
        }

        $students = Student::where('id_kelas', $kelas->id_kelas)
            ->orderBy('nama_siswa')
            ->get(['id_siswa', 'nis', 'nama_siswa']);

        $answeredStudentIds = QuestionnaireResponse::where('id_questionnaire', $q->id_questionnaire)
            ->where('respondent_type', 'ORANG_TUA')
            ->whereIn('id_siswa', $students->pluck('id_siswa'))
            ->pluck('id_siswa')
            ->unique()
            ->values();

        return Inertia::render('Public/EvaluasiWalas', [
            'token' => $token,
            'questionnaire' => $q,
            'kelas' => [
                'id_kelas' => $kelas->id_kelas,
                'nama_kelas' => $kelas->nama_kelas,
                'wali_kelas' => $kelas->waliKelas->nama_guru ?? '-',
            ],
            'students' => $students,
            'answeredStudentIds' => $answeredStudentIds,
        ]);
    }

    public function submit(Request $request, string $token, int $id_kelas)
    {
        $q = Questionnaire::where('public_token', $token)
            ->where('tipe', 'WALI_KELAS')
            ->firstOrFail();

        if (!$q->is_active) {
            return redirect()->back()->with('error', 'Kuesioner evaluasi Wali Kelas ini sedang ditutup.');
        }

        $kelas = Clas::findOrFail($id_kelas);
        if (!$kelas->id_guru_wali) {
            return redirect()->back()->with('error', 'Wali Kelas belum ditetapkan untuk kelas ini.');
        }

        $validated = $request->validate([
            'id_siswa' => 'required|integer|exists:students,id_siswa',
            'parent_name' => 'required|string|max:120',
            'responses' => 'required|array|min:1',
            'responses.*' => 'required|integer|min:1|max:5',
            'komentar' => 'nullable|string|max:1000',
        ]);

        // Pastikan siswa benar-benar berada di kelas ini
        $siswa = Student::where('id_kelas', $kelas->id_kelas)
            ->findOrFail((int) $validated['id_siswa']);

        $alreadyAnswered = QuestionnaireResponse::where('id_questionnaire', $q->id_questionnaire)
            ->where('id_siswa', $siswa->id_siswa)
            ->where('respondent_type', 'ORANG_TUA')
            ->exists();

        if ($alreadyAnswered) {
            return redirect()->back()->with('error', "Penilaian Wali Kelas dari orang tua/wali {$siswa->nama_siswa} sudah pernah dikirim sebelumnya.");
        }

        foreach ($validated['responses'] as $idQQuestion => $rating) {
            QuestionnaireResponse::create([
                'id_questionnaire' => $q->id_questionnaire,
                'id_siswa' => $siswa->id_siswa,
                'respondent_type' => 'ORANG_TUA',
                'parent_name' => $validated['parent_name'],
                'id_guru_target' => $kelas->id_guru_wali,
                'id_q_question' => (int) $idQQuestion,
                'rating_score' => (int) $rating,
                'komentar' => $validated['komentar'] ?? null,
            ]);
        }

        return redirect()->back()->with('success', 'Terima kasih! Penilaian Anda terhadap Wali Kelas berhasil dikirim.');
    }
}
