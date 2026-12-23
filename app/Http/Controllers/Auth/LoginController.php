<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Rules\Turnstile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Auth\AuthenticatesUsers;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    protected $redirectTo = '/';

    /** Maks. 5 kali gagal login per email/NIK + IP, lalu dikunci 15 menit. */
    protected $maxAttempts = 5;

    protected $decayMinutes = 15;

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function showLoginForm()
    {
        return view('admin.auth.login');

    }

    protected function validateLogin(Request $request)
    {
        $request->validate([
            'login' => 'required|string|max:255',
            'password' => 'required|string',
        ] + Turnstile::rules(), Turnstile::messages() + [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
        ]);
    }

    public function username()
    {
        $login = request()->input('login');
        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'employee_nik';
        request()->merge([$field => $login]);
        return $field;
    }

    protected function credentials(Request $request)
    {
        return $request->only($this->username(), 'password');
    }

    protected function authenticated(Request $request, $user)
    {
        // Akun nonaktif tidak boleh login (password benar sekalipun)
        if (! $user->isActiveAccount()) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages([$this->username() => [\App\Models\User::INACTIVE_MESSAGE]]);
        }

        // Direksi tanpa akses admin langsung ke Dashboard Direksi (area terpisah)
        if (! $user->can('view-desktop') && $user->can('view-director-dashboard')) {
            return redirect()->route('director.dashboard');
        }

        if ($user->can('view-desktop')) {
            return redirect()->route('dashboard')
                        ->with('success', 'Selamat datang!');
        }
    
        return redirect()->intended($this->redirectTo);
    }
    

    public function logout(Request $request)
    {
        $guard = Auth::guard();
        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    protected function sendFailedLoginResponse(Request $request)
    {
        $errors = [
            $this->username() => ['Email atau NIK dan password yang Anda masukkan tidak cocok.'],
        ];
        throw ValidationException::withMessages($errors);
    }
}
