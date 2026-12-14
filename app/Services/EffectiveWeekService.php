<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Event;
use Carbon\Carbon;

class EffectiveWeekService
{
    /**
     * Hitung jumlah minggu efektif (Senin-Jumat dikurangi libur penuh di `events`)
     * dalam rentang tanggal tertentu.
     */
    public function calculateEffectiveWeeks(string $startDate, string $endDate, ?string $tingkat = null, ?string $semester = null): int
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        // Jika Tingkat XII pada Semester Genap dan kelas_xii_end_date diatur, batasi tanggal akhir KBM
        if ($tingkat && strtoupper($tingkat) === 'XII' && strtoupper((string) $semester) === 'GENAP') {
            $xiiEnd = AppSetting::current()->kelas_xii_end_date ?? null;
            if ($xiiEnd) {
                $xiiEndCarbon = Carbon::parse($xiiEnd)->startOfDay();
                if ($xiiEndCarbon->lt($end)) {
                    $end = $xiiEndCarbon;
                }
            }
        }

        if ($end->lt($start)) {
            return 0;
        }

        $holidayDates = Event::whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->filter(function ($ev) {
                $noJamLimit = !is_array($ev->jam_ke) || count($ev->jam_ke) === 0;
                $noClassLimit = !is_array($ev->target_kelas) || count($ev->target_kelas) === 0;
                return $noJamLimit && $noClassLimit;
            })
            ->map(fn ($ev) => $ev->tanggal instanceof Carbon ? $ev->tanggal->toDateString() : substr((string) $ev->tanggal, 0, 10))
            ->flip();

        $effectiveDays = 0;
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            if ($cursor->isWeekday() && !$holidayDates->has($cursor->toDateString())) {
                $effectiveDays++;
            }
            $cursor->addDay();
        }

        return max(1, (int) round($effectiveDays / 5));
    }
}
