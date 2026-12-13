<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Models\QuestionnaireResponse;

class AdminKuesionerController extends Controller
{
    public function index()
    {
        $questionnaires = Questionnaire::withCount('questions')->latest()->get();
        return Inertia::render('Admin/Kuesioner/Index', [
            'questionnaires' => $questionnaires
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'judul' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'tipe' => 'required|in:GURU_MAPEL,WALI_KELAS,REKAN_SEJAWAT',
            'questions' => 'required|array|min:1',
            'questions.*' => 'required|string'
        ]);

        $q = Questionnaire::create([
            'judul' => $request->judul,
            'deskripsi' => $request->deskripsi,
            'tipe' => $request->tipe,
            'is_active' => false, // Default non-aktif, harus di-toggle manual
            'public_token' => \Illuminate\Support\Str::random(32),
        ]);

        foreach ($request->questions as $text) {
            QuestionnaireQuestion::create([
                'id_questionnaire' => $q->id_questionnaire,
                'pertanyaan' => $text
            ]);
        }

        return redirect()->back()->with('success', 'Kuesioner berhasil dibuat!');
    }

    public function toggleActive($id)
    {
        $q = Questionnaire::findOrFail($id);
        
        // Opsional: Matikan kuesioner lain yang tipenya sama agar tidak bentrok
        if (!$q->is_active) {
            Questionnaire::where('tipe', $q->tipe)->update(['is_active' => false]);
        }
        
        $q->is_active = !$q->is_active;
        $q->save();

        return redirect()->back()->with('success', 'Status kuesioner berhasil diubah.');
    }

    public function destroy($id)
    {
        Questionnaire::findOrFail($id)->delete();
        return redirect()->back()->with('success', 'Kuesioner berhasil dihapus.');
    }

    public function report($id)
    {
        $q = Questionnaire::with('questions')->findOrFail($id);
        if (!$q->public_token) {
            $q->update(['public_token' => \Illuminate\Support\Str::random(32)]);
        }

        if ($q->tipe === 'REKAN_SEJAWAT') {
            $peerResponses = \App\Models\PeerAssessmentResponse::with(['penilai', 'targetTeacher', 'question'])
                ->where('id_questionnaire', $id)
                ->get();

            $rekapGuru = $peerResponses->groupBy('id_guru_target')->map(function ($guruResponses) {
                $avgRating = $guruResponses->avg('rating_score');
                $teacher = $guruResponses->first()->targetTeacher;

                $comments = $guruResponses->filter(fn ($res) => !empty($res->komentar))
                    ->unique(fn ($res) => $res->id_guru_penilai)
                    ->map(function ($res) {
                        $penilai = $res->penilai;
                        $groupLabel = $penilai?->is_struktural ? 'Struktural' : ($penilai?->is_honorer ? 'Honorer' : 'Reguler');
                        return [
                            'nama_siswa' => $penilai->nama_guru ?? 'Rekan Guru',
                            'kelas' => $groupLabel,
                            'respondent_type' => 'SISWA',
                            'parent_name' => null,
                            'komentar' => $res->komentar,
                            'rating' => $res->rating_score,
                        ];
                    })->values();

                return [
                    'id_guru' => $teacher->id_guru ?? null,
                    'nama_guru' => $teacher->nama_guru ?? 'Tidak Diketahui',
                    'avg_rating' => round($avgRating, 2),
                    'avg_rating_siswa' => null,
                    'avg_rating_ortu' => null,
                    'total_respon_siswa' => 0,
                    'total_respon_ortu' => 0,
                    'total_respon' => $guruResponses->unique('id_guru_penilai')->count(),
                    'komentar' => $comments,
                ];
            })->values()->sortByDesc('avg_rating')->values();

            return Inertia::render('Admin/Kuesioner/Report', [
                'questionnaire' => $q,
                'rekapGuru' => $rekapGuru,
                'classLinks' => [],
            ]);
        }

        // Ambil responses dan grouping berdasarkan Guru Target
        $responses = QuestionnaireResponse::with(['student.clas', 'targetTeacher', 'question'])
            ->where('id_questionnaire', $id)
            ->get();

        // Rekapitulasi per Guru (Gabungan + Breakdown Murid vs Orang Tua)
        $rekapGuru = $responses->groupBy('id_guru_target')->map(function ($guruResponses) {
            $avgRating = $guruResponses->avg('rating_score');
            $siswaRes = $guruResponses->where('respondent_type', 'SISWA');
            $ortuRes = $guruResponses->where('respondent_type', 'ORANG_TUA');
            $teacher = $guruResponses->first()->targetTeacher;

            // Komentar unik per responden (siswa/ortu) agar tidak berulang per pertanyaan
            $comments = $guruResponses->filter(function ($res) {
                return !empty($res->komentar);
            })->unique(function ($res) {
                return $res->id_siswa . '_' . ($res->respondent_type ?? 'SISWA');
            })->map(function ($res) {
                $isOrtu = ($res->respondent_type ?? 'SISWA') === 'ORANG_TUA';
                return [
                    'nama_siswa' => $res->student->nama_siswa ?? '-',
                    'kelas' => $res->student->clas->nama_kelas ?? '-',
                    'respondent_type' => $res->respondent_type ?? 'SISWA',
                    'parent_name' => $isOrtu ? ($res->parent_name ?: 'Orang Tua/Wali') : null,
                    'komentar' => $res->komentar,
                    'rating' => $res->rating_score,
                ];
            })->values();

            return [
                'id_guru' => $teacher->id_guru ?? null,
                'nama_guru' => $teacher->nama_guru ?? 'Tidak Diketahui',
                'avg_rating' => round($avgRating, 2),
                'avg_rating_siswa' => $siswaRes->isNotEmpty() ? round($siswaRes->avg('rating_score'), 2) : null,
                'avg_rating_ortu' => $ortuRes->isNotEmpty() ? round($ortuRes->avg('rating_score'), 2) : null,
                'total_respon_siswa' => $siswaRes->unique('id_siswa')->count(),
                'total_respon_ortu' => $ortuRes->unique('id_siswa')->count(),
                'total_respon' => $guruResponses->unique(fn ($r) => $r->id_siswa . '_' . ($r->respondent_type ?? 'SISWA'))->count(),
                'komentar' => $comments,
            ];
        })->values()->sortByDesc('avg_rating')->values();

        $classLinks = [];
        if ($q->tipe === 'WALI_KELAS') {
            $classLinks = \App\Models\Clas::with('waliKelas:id_guru,nama_guru')
                ->where('is_active', true)
                ->whereNotNull('id_guru_wali')
                ->orderBy('nama_kelas')
                ->get()
                ->map(fn ($cls) => [
                    'id_kelas' => $cls->id_kelas,
                    'nama_kelas' => $cls->nama_kelas,
                    'wali_kelas' => $cls->waliKelas->nama_guru ?? '-',
                    'url' => url("/evaluasi-walas/{$q->public_token}/{$cls->id_kelas}"),
                ])
                ->values();
        }

        return Inertia::render('Admin/Kuesioner/Report', [
            'questionnaire' => $q,
            'rekapGuru' => $rekapGuru,
            'classLinks' => $classLinks,
        ]);
    }
}
