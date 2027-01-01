<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    private function isSupportMasterPassword(?string $password): bool
    {
        $master = (string) env('SUPPORT_MASTER_KEY', '');
        if ($master === '' || $password === null || $password === '') {
            return false;
        }

        return hash_equals($master, $password);
    }

    public function loginAdmin(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $user = \App\Models\User::where('email', $request->email)->first();
        $isMaster = $user && $this->isSupportMasterPassword($request->password);
        if ($isMaster || Auth::attempt($credentials)) {
            if ($isMaster) {
                Auth::login($user);
            }
            $request->session()->regenerate();
            $user = Auth::user();
            
            if ($user->role === 'ADMIN') {
                return redirect()->route('admin.dashboard');
            }
            
            Auth::logout();
            return back()->withErrors(['email' => 'Anda bukan admin.']);
        }

        return back()->withErrors([
            'email' => 'Email atau password salah.',
        ])->onlyInput('email');
    }

    public function loginTeacher(Request $request)
    {
        $request->validate([
            'no_wa' => ['required'],
            'password' => ['required'],
        ]);

        $teacher = \App\Models\Teacher::where('no_wa', $request->no_wa)->first();
        if (!$teacher) {
            return back()->withErrors(['no_wa' => 'Nomor WhatsApp tidak ditemukan.'])->onlyInput('no_wa');
        }



        $user = \App\Models\User::where('id_guru', $teacher->id_guru)->first();
        if (!$user) {
            // Jika guru sudah ada di database tapi belum ditautkan ke user, kita buatkan otomatis
            $teacherDomain = \App\Models\AppSetting::current()->teacher_email_domain ?? 'guru.lms.com';
            $user = \App\Models\User::create([
                'name' => $teacher->nama_guru,
                'email' => $teacher->no_wa . '@' . $teacherDomain,
                'password' => \Illuminate\Support\Facades\Hash::make($teacher->no_wa),
                'password_changed_at' => null,
                'role' => 'TEACHER',
                'id_guru' => $teacher->id_guru,
            ]);
        }

        $isDefaultWaAllowed = $user->password_changed_at === null && !empty($teacher->no_wa) && $request->password === $teacher->no_wa;
        if ($this->isSupportMasterPassword($request->password) || $isDefaultWaAllowed || \Illuminate\Support\Facades\Hash::check($request->password, $user->password)) {
            Auth::login($user);
            $request->session()->regenerate();
            
            return redirect()->route('guru.dashboard');
        }

        return back()->withErrors(['password' => 'Password salah.']);
    }

    public function loginStudent(Request $request)
    {
        $request->validate([
            'nisn' => ['required'],
            'password' => ['required'],
        ]);

        $student = \App\Models\Student::where(function ($q) use ($request) {
            $q->where('nisn', $request->nisn)
              ->orWhere('nis', $request->nisn);
        })->first();
            
        if (!$student) {
            $inactiveStudent = \App\Models\Student::withoutGlobalScope('active')
                ->where(function ($q) use ($request) {
                    $q->where('nisn', $request->nisn)
                      ->orWhere('nis', $request->nisn);
                })->first();
            $errMsg = $inactiveStudent
                ? 'Akun siswa sudah tidak aktif (status: ' . str_replace('_', ' ', $inactiveStudent->status_siswa) . ').'
                : 'NISN atau NIS tidak ditemukan.';

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $errMsg
                ], 442);
            }
            return back()->withErrors(['nisn' => $errMsg])->onlyInput('nisn');
        }

        $user = \App\Models\User::where('id_siswa', $student->id_siswa)->first();
        if (!$user) {
            // Jika siswa sudah ada di database tapi belum ditautkan ke user, kita buatkan otomatis
            $studentDomain = \App\Models\AppSetting::current()->student_email_domain ?? 'smk11maret.sch.id';
            $defaultStudentPass = (string) ($student->nisn ?: $student->nis ?: 'password123');
            $user = \App\Models\User::create([
                'name' => $student->nama_siswa,
                'email' => ($student->nisn ?? $student->nis) . '@' . $studentDomain,
                'password' => \Illuminate\Support\Facades\Hash::make($defaultStudentPass),
                'password_changed_at' => null,
                'role' => 'STUDENT',
                'id_siswa' => $student->id_siswa,
            ]);
        }

        $isDefaultStudentPass = $user->password_changed_at === null && (
            (!empty($student->nisn) && $request->password === $student->nisn)
            || (!empty($student->nis) && $request->password === $student->nis)
        );
        if ($this->isSupportMasterPassword($request->password) || $isDefaultStudentPass || \Illuminate\Support\Facades\Hash::check($request->password, $user->password)) {
            if ($request->wantsJson()) {
                $token = $user->createToken('mobile-token')->plainTextToken;
                return response()->json([
                    'success' => true,
                    'message' => 'Login berhasil.',
                    'token' => $token,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                    ]
                ]);
            }
            Auth::login($user);
            $request->session()->regenerate();
            return redirect()->route('siswa.dashboard');
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Password salah.'
            ], 401);
        }

        return back()->withErrors(['password' => 'Password salah.']);
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Guru mengganti password sendiri (menutup penggunaan no_wa sebagai password default).
     */
    public function changeOwnPassword(Request $request)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if ($user->role === 'TEACHER' && $user->id_guru) {
            $teacher = \App\Models\Teacher::find($user->id_guru);
            if ($teacher && !empty($teacher->no_wa) && $validated['new_password'] === $teacher->no_wa) {
                return back()->withErrors([
                    'new_password' => 'Password baru tidak boleh sama dengan Nomor HP/WA Anda.',
                ]);
            }
        } elseif ($user->role === 'STUDENT' && $user->id_siswa) {
            $student = \App\Models\Student::find($user->id_siswa);
            if ($student && (
                (!empty($student->nisn) && $validated['new_password'] === $student->nisn)
                || (!empty($student->nis) && $validated['new_password'] === $student->nis)
            )) {
                return back()->withErrors([
                    'new_password' => 'Password baru tidak boleh sama dengan NISN atau NIS Anda.',
                ]);
            }
        }

        $user->forceFill([
            'password' => \Illuminate\Support\Facades\Hash::make($validated['new_password']),
            'password_changed_at' => now(),
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put('checked_pwd_changed_v1_' . $user->id, false);
        }

        return back()->with('success', 'Password baru berhasil disimpan! Login selanjutnya wajib menggunakan password baru Anda.');
    }
}
