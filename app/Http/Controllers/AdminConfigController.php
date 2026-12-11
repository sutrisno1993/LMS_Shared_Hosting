<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\GradeConfig;
use App\Models\SchoolGradingConfig;
use Illuminate\Support\Facades\DB;

class AdminConfigController extends Controller
{
    public function gradeConfigIndex()
    {
        // Legacy global config (tetap disinkronkan untuk kompatibilitas)
        $config = GradeConfig::firstOrCreate(
            ['id' => 1],
            ['bobot_formatif' => 60, 'bobot_sumatif' => 40, 'bobot_absensi' => 0]
        );

        // Konfigurasi aktif yang dipakai oleh GradingService (Mid & End Semester)
        $midConfig = SchoolGradingConfig::firstOrCreate(
            ['tipe_rapor' => 'TENGAH_SEMESTER'],
            [
                'bobot_absensi' => 10,
                'bobot_formatif' => 60,
                'bobot_sts' => 30,
                'bobot_sas' => 0,
                'is_active' => true,
            ]
        );

        $endConfig = SchoolGradingConfig::firstOrCreate(
            ['tipe_rapor' => 'AKHIR_SEMESTER'],
            [
                'bobot_absensi' => 0,
                'bobot_formatif' => 60,
                'bobot_sts' => 15,
                'bobot_sas' => 25,
                'is_active' => true,
            ]
        );

        return Inertia::render('Admin/GradeConfig', [
            'gradeConfig' => $config,
            'midConfig' => $midConfig,
            'endConfig' => $endConfig,
        ]);
    }

    public function gradeConfigUpdate(Request $request)
    {
        // Mendukung payload lengkap (mid & end) maupun payload legacy
        if ($request->has('mid') && $request->has('end')) {
            $validated = $request->validate([
                'mid.bobot_absensi' => 'required|integer|min:0|max:100',
                'mid.bobot_formatif' => 'required|integer|min:0|max:100',
                'mid.bobot_sts' => 'required|integer|min:0|max:100',
                'mid.bobot_sas' => 'nullable|integer|min:0|max:100',
                'mid.bobot_tugas' => 'nullable|integer|min:0|max:100',
                'end.bobot_absensi' => 'required|integer|min:0|max:100',
                'end.bobot_formatif' => 'required|integer|min:0|max:100',
                'end.bobot_sts' => 'required|integer|min:0|max:100',
                'end.bobot_sas' => 'required|integer|min:0|max:100',
                'end.bobot_tugas' => 'nullable|integer|min:0|max:100',
            ]);

            $midTotal = (int) $validated['mid']['bobot_absensi']
                + (int) $validated['mid']['bobot_formatif']
                + (int) $validated['mid']['bobot_sts']
                + (int) ($validated['mid']['bobot_sas'] ?? 0)
                + (int) ($validated['mid']['bobot_tugas'] ?? 0);

            $endTotal = (int) $validated['end']['bobot_absensi']
                + (int) $validated['end']['bobot_formatif']
                + (int) $validated['end']['bobot_sts']
                + (int) $validated['end']['bobot_sas']
                + (int) ($validated['end']['bobot_tugas'] ?? 0);

            if ($midTotal !== 100 || $endTotal !== 100) {
                return redirect()->back()->with('error', 'Total bobot Tengah Semester dan Akhir Semester masing-masing harus tepat 100%!');
            }

            DB::transaction(function () use ($validated) {
                SchoolGradingConfig::updateOrCreate(
                    ['tipe_rapor' => 'TENGAH_SEMESTER'],
                    [
                        'bobot_absensi' => $validated['mid']['bobot_absensi'],
                        'bobot_formatif' => $validated['mid']['bobot_formatif'],
                        'bobot_sts' => $validated['mid']['bobot_sts'],
                        'bobot_sas' => $validated['mid']['bobot_sas'] ?? 0,
                        'bobot_tugas' => $validated['mid']['bobot_tugas'] ?? 0,
                        'is_active' => true,
                    ]
                );

                SchoolGradingConfig::updateOrCreate(
                    ['tipe_rapor' => 'AKHIR_SEMESTER'],
                    [
                        'bobot_absensi' => $validated['end']['bobot_absensi'],
                        'bobot_formatif' => $validated['end']['bobot_formatif'],
                        'bobot_sts' => $validated['end']['bobot_sts'],
                        'bobot_sas' => $validated['end']['bobot_sas'],
                        'bobot_tugas' => $validated['end']['bobot_tugas'] ?? 0,
                        'is_active' => true,
                    ]
                );

                // Sinkronkan GradeConfig agar tetap konsisten
                GradeConfig::updateOrCreate(
                    ['id' => 1],
                    [
                        'bobot_formatif' => $validated['end']['bobot_formatif'],
                        'bobot_sumatif' => (int) $validated['end']['bobot_sts'] + (int) $validated['end']['bobot_sas'],
                        'bobot_absensi' => $validated['end']['bobot_absensi'],
                    ]
                );
            });

            return redirect()->back()->with('success', 'Konfigurasi bobot Tengah Semester & Akhir Semester berhasil disimpan!');
        }

        // Legacy fallback
        $request->validate([
            'bobot_formatif' => 'required|integer|min:0|max:100',
            'bobot_sumatif' => 'required|integer|min:0|max:100',
            'bobot_absensi' => 'required|integer|min:0|max:100',
        ]);

        if (($request->bobot_formatif + $request->bobot_sumatif + $request->bobot_absensi) !== 100) {
            return redirect()->back()->with('error', 'Total bobot harus tepat 100%');
        }

        GradeConfig::updateOrCreate(
            ['id' => 1],
            [
                'bobot_formatif' => $request->bobot_formatif,
                'bobot_sumatif' => $request->bobot_sumatif,
                'bobot_absensi' => $request->bobot_absensi,
            ]
        );

        return redirect()->back()->with('success', 'Konfigurasi Bobot Nilai berhasil disimpan.');
    }

    public function timeline()
    {
        return Inertia::render('Admin/Placeholder', [
            'title' => 'Timeline & Kalender Akademik',
            'description' => 'Fitur penjadwalan timeline (lock nilai, UTS/UAS) sedang dalam tahap pengembangan.'
        ]);
    }

    public function rapor()
    {
        return Inertia::render('Admin/Placeholder', [
            'title' => 'Ekspor Rapor',
            'description' => 'Fitur ekspor Rapor PTS/PAS PDF massal sedang dalam tahap pengembangan.'
        ]);
    }
}
