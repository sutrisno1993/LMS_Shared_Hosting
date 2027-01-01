<?php

namespace App\Http\Controllers;

use App\Models\KbmSession;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\TeacherLeaveRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TeacherLeaveController extends Controller
{
    public function guruIndex()
    {
        $user = Auth::user();
        $requests = TeacherLeaveRequest::where('id_guru', $user->id_guru)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'jenis' => $r->jenis,
                'tanggal_mulai' => $r->tanggal_mulai->toDateString(),
                'tanggal_selesai' => $r->tanggal_selesai->toDateString(),
                'alasan' => $r->alasan,
                'foto_bukti' => $r->foto_bukti,
                'status' => $r->status,
                'catatan_kurikulum' => $r->catatan_kurikulum,
                'created_at' => $r->created_at?->format('d M Y H:i'),
            ]);

        return Inertia::render('Guru/IzinSakit', [
            'requests' => $requests,
        ]);
    }

    public function guruStore(Request $request)
    {
        $validated = $request->validate([
            'jenis' => 'required|in:SAKIT,IZIN',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'alasan' => 'required|string|max:1000',
            'foto_bukti' => 'required|image|max:5120',
        ], [
            'foto_bukti.required' => 'Wajib mengunggah foto bukti (surat dokter / keterangan izin).',
        ]);

        $path = $request->file('foto_bukti')->store('teacher-leaves', 'public');

        DB::transaction(function () use ($validated, $path) {
            $leave = TeacherLeaveRequest::create([
                'id_guru' => Auth::user()->id_guru,
                'jenis' => $validated['jenis'],
                'tanggal_mulai' => $validated['tanggal_mulai'],
                'tanggal_selesai' => $validated['tanggal_selesai'],
                'alasan' => $validated['alasan'],
                'foto_bukti' => '/storage/' . $path,
                'status' => 'PENDING',
            ]);

            // Langsung aktifkan status SAKIT/IZIN pada kehadiran & KBM guru walau Admin belum meninjau
            $this->applyLeaveAttendance($leave, "Aktif otomatis ({$leave->jenis} - menunggu tinjauan Admin): {$leave->alasan}");
        });

        return redirect()->back()->with('success', 'Pengajuan Sakit/Izin langsung aktif pada kehadiran Anda dan tercatat di riwayat untuk ditinjau Admin.');
    }

    public function adminIndex(Request $request)
    {
        $statusFilter = strtoupper((string) $request->input('status', 'ALL'));

        $query = TeacherLeaveRequest::with('teacher:id_guru,nama_guru,kode_guru')
            ->orderByRaw("CASE WHEN status = 'PENDING' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at');

        if (in_array($statusFilter, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
            $query->where('status', $statusFilter);
        }

        $requests = $query->get()->map(fn ($r) => [
            'id' => $r->id,
            'id_guru' => $r->id_guru,
            'nama_guru' => $r->teacher->nama_guru ?? '-',
            'kode_guru' => $r->teacher->kode_guru ?? '-',
            'jenis' => $r->jenis,
            'tanggal_mulai' => $r->tanggal_mulai->toDateString(),
            'tanggal_selesai' => $r->tanggal_selesai->toDateString(),
            'alasan' => $r->alasan,
            'foto_bukti' => $r->foto_bukti,
            'status' => $r->status,
            'catatan_kurikulum' => $r->catatan_kurikulum,
            'created_at' => $r->created_at?->format('d M Y H:i'),
        ]);

        return Inertia::render('Admin/IzinGuru', [
            'requests' => $requests,
            'statusFilter' => $statusFilter,
            'pendingCount' => TeacherLeaveRequest::where('status', 'PENDING')->count(),
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $leave = TeacherLeaveRequest::findOrFail($id);
        if ($leave->status === 'APPROVED') {
            return redirect()->back()->with('info', 'Pengajuan ini sudah diverifikasi sebelumnya.');
        }

        $catatan = $request->input('catatan_kurikulum');

        DB::transaction(function () use ($leave, $catatan) {
            $leave->update([
                'status' => 'APPROVED',
                'catatan_kurikulum' => $catatan,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            $this->applyLeaveAttendance($leave, "Disetujui Kurikulum: {$leave->alasan}");
        });

        return redirect()->back()->with('success', 'Pengajuan diverifikasi & disetujui permanen oleh Kurikulum.');
    }

    public function reject(Request $request, int $id)
    {
        $leave = TeacherLeaveRequest::findOrFail($id);
        if ($leave->status === 'REJECTED') {
            return redirect()->back()->with('info', 'Pengajuan ini sudah dibatalkan sebelumnya.');
        }

        $catatan = $request->input('catatan_kurikulum') ?: 'Dibatalkan oleh Admin Kurikulum (otomatis menjadi ALPA)';

        DB::transaction(function () use ($leave, $catatan) {
            $leave->update([
                'status' => 'REJECTED',
                'catatan_kurikulum' => $catatan,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            $this->revertLeaveToAlpa($leave, $catatan);
        });

        return redirect()->back()->with('success', 'Pengajuan Sakit/Izin dibatalkan. Kehadiran & sesi KBM guru pada tanggal terkait otomatis diubah menjadi ALPA.');
    }

    /**
     * Tentukan daftar shift aktif milik guru (PAGI / SIANG).
     *
     * @return string[]
     */
    private function resolveTeacherShifts(int $idGuru): array
    {
        $teacher = Teacher::find($idGuru);
        $shifts = [];
        if ($teacher?->shift_pagi) {
            $shifts[] = 'PAGI';
        }
        if ($teacher?->shift_siang) {
            $shifts[] = 'SIANG';
        }

        return empty($shifts) ? ['PAGI'] : $shifts;
    }

    /**
     * Terapkan status SAKIT/IZIN pada kehadiran harian & DISPENSASI pada sesi KBM guru.
     */
    private function applyLeaveAttendance(TeacherLeaveRequest $leave, string $keterangan): void
    {
        $cursor = Carbon::parse($leave->tanggal_mulai)->startOfDay();
        $end = Carbon::parse($leave->tanggal_selesai)->startOfDay();
        $shifts = $this->resolveTeacherShifts((int) $leave->id_guru);
        $logPrefix = $leave->status === 'APPROVED'
            ? "[{$leave->jenis} DISETUJUI KURIKULUM]"
            : "[{$leave->jenis} AKTIF SEMENTARA]";

        while ($cursor->lte($end)) {
            $tglStr = $cursor->toDateString();

            foreach ($shifts as $sh) {
                TeacherAttendance::updateOrCreate(
                    ['id_guru' => $leave->id_guru, 'tanggal' => $tglStr, 'shift' => $sh],
                    [
                        'status' => $leave->jenis,
                        'keterangan_jam' => $keterangan,
                    ]
                );
            }

            KbmSession::where('tanggal', $tglStr)
                ->where(function ($q) use ($leave) {
                    $q->where('id_guru_terjadwal', $leave->id_guru)
                        ->orWhere('id_guru_aktual', $leave->id_guru);
                })
                ->whereIn('status_guru', ['ALPA', 'PENDING', 'DISPENSASI'])
                ->update([
                    'status_guru' => 'DISPENSASI',
                    'materi_log' => "{$logPrefix} {$leave->alasan}",
                ]);

            $cursor->addDay();
        }
    }

    /**
     * Batalkan efek izin/sakit pada kehadiran & sesi KBM guru sehingga otomatis menjadi ALPA.
     */
    private function revertLeaveToAlpa(TeacherLeaveRequest $leave, string $catatan): void
    {
        $cursor = Carbon::parse($leave->tanggal_mulai)->startOfDay();
        $end = Carbon::parse($leave->tanggal_selesai)->startOfDay();
        $shifts = $this->resolveTeacherShifts((int) $leave->id_guru);

        while ($cursor->lte($end)) {
            $tglStr = $cursor->toDateString();

            foreach ($shifts as $sh) {
                TeacherAttendance::updateOrCreate(
                    ['id_guru' => $leave->id_guru, 'tanggal' => $tglStr, 'shift' => $sh],
                    [
                        'status' => 'ALPA',
                        'keterangan_jam' => "Izin/Sakit dibatalkan Kurikulum: {$catatan}",
                    ]
                );
            }

            // Kembalikan sesi KBM yang tadinya DISPENSASI/PENDING ke ALPA (jangan timpa jika ada guru inval yang nyata hadir)
            KbmSession::where('tanggal', $tglStr)
                ->where('id_guru_terjadwal', $leave->id_guru)
                ->where(function ($q) use ($leave) {
                    $q->whereNull('id_guru_aktual')
                        ->orWhere('id_guru_aktual', $leave->id_guru);
                })
                ->whereIn('status_guru', ['DISPENSASI', 'PENDING'])
                ->update([
                    'status_guru' => 'ALPA',
                    'materi_log' => "[{$leave->jenis} DIBATALKAN → ALPA] {$catatan}",
                ]);

            $cursor->addDay();
        }
    }
}
