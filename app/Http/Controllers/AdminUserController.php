<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AdminUserController extends Controller
{
    public const MODULES = [
        'master_data' => [
            'label' => 'Data Master',
            'desc' => 'Master Guru, Kelas, Mapel & KKM, Data Siswa, Wali Kelas',
        ],
        'kurikulum' => [
            'label' => 'Kurikulum & Jadwal',
            'desc' => 'Alokasi Mengajar, Mode, Jadwal, Kebijakan Nilai, Tahun Ajaran, Monitoring Pembelajaran',
        ],
        'operasional' => [
            'label' => 'Operasional Sekolah',
            'desc' => 'Piket, Event & Libur, Timeline, Kuesioner, ACC Izin Guru, Reset Password',
        ],
        'laporan' => [
            'label' => 'Laporan & Rapor',
            'desc' => 'Rekap Mengajar, Jurnal, Monitoring Nilai, Ekspor Rapor/Leger, Laporan Kehadiran & Kasus',
        ],
        'user_management' => [
            'label' => 'Manajemen User',
            'desc' => 'Kelola akun pengguna dan hak akses per bidang',
        ],
    ];

    public function index()
    {
        if (!Auth::user()->canAccessModule('user_management', 'read')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat Manajemen User.');
        }

        $users = User::where('role', 'ADMIN')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'can_monitor_curriculum', 'permissions', 'created_at']);

        return Inertia::render('Admin/Users', [
            'users' => $users,
            'modules' => self::MODULES,
            'canWrite' => Auth::user()->canAccessModule('user_management', 'write'),
        ]);
    }

    public function store(Request $request)
    {
        if (!Auth::user()->canAccessModule('user_management', 'write')) {
            abort(403, 'Hak akses Anda hanya Read-Only untuk Manajemen User.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:6|max:100',
            'can_monitor_curriculum' => 'boolean',
            'permissions' => 'nullable|array',
        ]);

        $perms = $this->sanitizePermissions($validated['permissions'] ?? null);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'ADMIN',
            'can_monitor_curriculum' => (bool) ($validated['can_monitor_curriculum'] ?? (($perms['kurikulum'] ?? 'none') !== 'none')),
            'permissions' => $perms,
        ]);

        return redirect()->back()->with('success', 'User baru berhasil dibuat beserta hak aksesnya.');
    }

    public function update(Request $request, int $id)
    {
        if (!Auth::user()->canAccessModule('user_management', 'write')) {
            abort(403, 'Hak akses Anda hanya Read-Only untuk Manajemen User.');
        }

        $user = User::where('role', 'ADMIN')->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:6|max:100',
            'can_monitor_curriculum' => 'boolean',
            'permissions' => 'nullable|array',
        ]);

        $perms = $this->sanitizePermissions($validated['permissions'] ?? null);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'can_monitor_curriculum' => (bool) ($validated['can_monitor_curriculum'] ?? (($perms['kurikulum'] ?? 'none') !== 'none')),
            'permissions' => $perms,
        ];

        if (!empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        return redirect()->back()->with('success', "Data & hak akses user {$user->name} berhasil diperbarui.");
    }

    public function destroy(int $id)
    {
        if (!Auth::user()->canAccessModule('user_management', 'write')) {
            abort(403, 'Hak akses Anda hanya Read-Only untuk Manajemen User.');
        }

        if ((int) Auth::id() === $id) {
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $user = User::where('role', 'ADMIN')->findOrFail($id);
        $user->delete();

        return redirect()->back()->with('success', 'User berhasil dihapus.');
    }

    private function sanitizePermissions(?array $raw): ?array
    {
        if ($raw === null) {
            return null;
        }
        $clean = [];
        foreach (array_keys(self::MODULES) as $key) {
            $val = $raw[$key] ?? 'none';
            $clean[$key] = in_array($val, ['none', 'read', 'write'], true) ? $val : 'none';
        }
        return $clean;
    }
}
