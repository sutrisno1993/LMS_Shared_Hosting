<?php

namespace App\Http\Controllers;

use App\Models\KbmSession;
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

        TeacherLeaveRequest::create([
            'id_guru' => Auth::user()->id_guru,
            'jenis' => $validated['jenis'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'alasan' => $validated['alasan'],
            'foto_bukti' => '/storage/' . $path,
            'status' => 'PENDING',
        ]);

        return redirect()->back()->with('success', 'Pengajuan Sakit/Izin berhasil dikirim dan menunggu persetujuan Kurikulum.');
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
            return redirect()->back()->with('info', 'Pengajuan ini sudah disetujui sebelumnya.');
        }

        $catatan = $request->input('catatan_kurikulum');

        DB::transaction(function () use ($leave, $catatan) {
            $leave->update([
                'status' => 'APPROVED',
                'catatan_kurikulum' => $catatan,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            $cursor = Carbon::parse($leave->tanggal_mulai)->startOfDay();
            $end = Carbon::parse($leave->tanggal_selesai)->startOfDay();

            $teacher = \App\Models\Teacher::find($leave->id_guru);
            $shifts = [];
            if ($teacher?->shift_pagi) {
                $shifts[] = 'PAGI';
            }
            if ($teacher?->shift_siang) {
                $shifts[] = 'SIANG';
            }
            if (empty($shifts)) {
                $shifts[] = 'PAGI';
            }

            while ($cursor->lte($end)) {
                $tglStr = $cursor->toDateString();

                // 1. Set kehadiran harian guru menjadi SAKIT / IZIN
                foreach ($shifts as $sh) {
                    TeacherAttendance::updateOrCreate(
                        ['id_guru' => $leave->id_guru, 'tanggal' => $tglStr, 'shift' => $sh],
                        [
                            'status' => $leave->jenis,
                            'keterangan' => "Disetujui Kurikulum: {$leave->alasan}",
                            'dicatat_oleh' => Auth::id(),
                        ]
                    );
                }

                // 2. Ubah sesi KBM guru pada tanggal tsb yang masih ALPA / PENDING menjadi DISPENSASI (kbm_sessions.status_guru: PENDING/HADIR/TERLAMBAT/ALPA/DISPENSASI)
                KbmSession::where('tanggal', $tglStr)
                    ->where(function ($q) use ($leave) {
                        $q->where('id_guru_terjadwal', $leave->id_guru)
                            ->orWhere('id_guru_aktual', $leave->id_guru);
                    })
                    ->whereIn('status_guru', ['ALPA', 'PENDING'])
                    ->update([
                        'status_guru' => 'DISPENSASI',
                        'materi_log' => "[{$leave->jenis} DISETUJUI KURIKULUM] {$leave->alasan}",
                    ]);

                $cursor->addDay();
            }
        });

        return redirect()->back()->with('success', 'Pengajuan disetujui. Kehadiran harian & sesi KBM guru yang terlewat otomatis diperbarui.');
    }

    public function reject(Request $request, int $id)
    {
        $leave = TeacherLeaveRequest::findOrFail($id);
        $leave->update([
            'status' => 'REJECTED',
            'catatan_kurikulum' => $request->input('catatan_kurikulum', 'Ditolak oleh Kurikulum'),
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Pengajuan Sakit/Izin guru telah ditolak.');
    }
}
