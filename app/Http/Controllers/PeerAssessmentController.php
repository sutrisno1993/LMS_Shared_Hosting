<?php

namespace App\Http\Controllers;

use App\Models\PeerAssessmentResponse;
use App\Models\Questionnaire;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class PeerAssessmentController extends Controller
{
    public const MAX_PEERS = 3;

    private function resolveGroup(Teacher $teacher): string
    {
        if ($teacher->is_struktural) {
            return 'STRUKTURAL';
        }
        if ($teacher->is_honorer) {
            return 'HONORER';
        }
        return 'REGULER';
    }

    private function eligiblePeersQuery(Teacher $me)
    {
        $group = $this->resolveGroup($me);

        $q = Teacher::where('is_active', true)
            ->where('id_guru', '!=', $me->id_guru)
            ->orderBy('nama_guru');

        if ($group === 'STRUKTURAL') {
            // Struktural Level 1 (Pimpinan Puncak) tidak diikutkan dalam kuesioner rekan sejawat
            $q->where('is_struktural', true)
                ->where(function ($sub) {
                    $sub->whereNull('struktural_level')->orWhere('struktural_level', '!=', 1);
                });
        } elseif ($group === 'HONORER') {
            $q->where('is_honorer', true);
        } else {
            $q->where('is_struktural', false)->where('is_honorer', false);
        }

        return $q;
    }

    /**
     * Generate pasangan 3 rekan sejawat secara deterministik & merata oleh sistem
     * berdasarkan kelompok penilai (Struktural Lv.2, Honorer, Reguler).
     */
    private function assignedPeerIds(Teacher $me, int $questionnaireId): array
    {
        $allEligibleIds = $this->eligiblePeersQuery($me)
            ->pluck('id_guru')
            ->map(fn ($v) => (int) $v)
            ->values()
            ->all();

        $total = count($allEligibleIds);
        if ($total <= self::MAX_PEERS) {
            return $allEligibleIds;
        }

        // Rotasi deterministik berbasis id_guru & id_questionnaire agar setiap guru mendapat jatah dinilai merata
        $offset = ($me->id_guru + $questionnaireId) % $total;
        $picked = [];
        for ($i = 0; $i < self::MAX_PEERS; $i++) {
            $picked[] = $allEligibleIds[($offset + $i) % $total];
        }

        return $picked;
    }

    public function index()
    {
        $me = Teacher::findOrFail(Auth::user()->id_guru);
        $group = $this->resolveGroup($me);

        $activeQuestionnaire = Questionnaire::with('questions')
            ->where('tipe', 'REKAN_SEJAWAT')
            ->where('is_active', true)
            ->latest()
            ->first();

        $peers = collect();
        $assessedIds = [];

        if ($activeQuestionnaire) {
            $assignedIds = $this->assignedPeerIds($me, (int) $activeQuestionnaire->id_questionnaire);

            $assessedIds = PeerAssessmentResponse::where('id_questionnaire', $activeQuestionnaire->id_questionnaire)
                ->where('id_guru_penilai', $me->id_guru)
                ->pluck('id_guru_target')
                ->unique()
                ->map(fn ($v) => (int) $v)
                ->values()
                ->all();

            $peers = Teacher::whereIn('id_guru', $assignedIds)
                ->orderBy('nama_guru')
                ->get(['id_guru', 'nama_guru', 'kode_guru', 'is_honorer', 'is_struktural', 'jabatan_struktural'])
                ->map(fn ($t) => [
                    'id_guru' => $t->id_guru,
                    'nama_guru' => $t->nama_guru,
                    'kode_guru' => $t->kode_guru,
                    'jabatan_struktural' => $t->jabatan_struktural,
                    'sudah_dinilai' => in_array((int) $t->id_guru, $assessedIds, true),
                ]);
        }

        return Inertia::render('Guru/PenilaianSejawat', [
            'questionnaire' => $activeQuestionnaire,
            'groupLabel' => $group,
            'maxPeers' => self::MAX_PEERS,
            'assessedCount' => count($assessedIds),
            'peers' => $peers,
        ]);
    }

    public function store(Request $request)
    {
        $me = Teacher::findOrFail(Auth::user()->id_guru);

        $validated = $request->validate([
            'id_questionnaire' => 'required|integer|exists:questionnaires,id_questionnaire',
            'id_guru_target' => 'required|integer|exists:teachers,id_guru',
            'responses' => 'required|array|min:1',
            'responses.*' => 'required|integer|min:1|max:5',
            'komentar' => 'nullable|string|max:1000',
        ]);

        $q = Questionnaire::where('tipe', 'REKAN_SEJAWAT')->findOrFail($validated['id_questionnaire']);
        if (!$q->is_active) {
            return redirect()->back()->with('error', 'Kuesioner penilaian rekan sejawat sedang ditutup.');
        }

        $targetId = (int) $validated['id_guru_target'];
        if ($targetId === (int) $me->id_guru) {
            abort(403, 'Anda tidak dapat menilai diri sendiri.');
        }

        $assignedIds = $this->assignedPeerIds($me, (int) $q->id_questionnaire);
        if (!in_array($targetId, $assignedIds, true)) {
            abort(403, 'Rekan yang dipilih tidak termasuk dalam daftar pasangan penilaian yang ditetapkan sistem untuk Anda.');
        }

        $assessedIds = PeerAssessmentResponse::where('id_questionnaire', $q->id_questionnaire)
            ->where('id_guru_penilai', $me->id_guru)
            ->pluck('id_guru_target')
            ->unique()
            ->map(fn ($v) => (int) $v)
            ->all();

        $alreadyAssessedThisTarget = in_array($targetId, $assessedIds, true);
        if (!$alreadyAssessedThisTarget && count($assessedIds) >= self::MAX_PEERS) {
            return redirect()->back()->with('error', 'Anda sudah mencapai batas maksimal menilai 3 rekan sejawat.');
        }

        foreach ($validated['responses'] as $idQQuestion => $rating) {
            PeerAssessmentResponse::updateOrCreate(
                [
                    'id_questionnaire' => $q->id_questionnaire,
                    'id_guru_penilai' => $me->id_guru,
                    'id_guru_target' => $targetId,
                    'id_q_question' => (int) $idQQuestion,
                ],
                [
                    'rating_score' => (int) $rating,
                    'komentar' => $validated['komentar'] ?? null,
                ]
            );
        }

        return redirect()->back()->with('success', 'Penilaian rekan sejawat berhasil disimpan!');
    }
}
