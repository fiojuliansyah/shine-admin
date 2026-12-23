<?php

namespace App\Http\Controllers\Applicant;

use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class ApplicantAuthController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function showLoginForm()
    {
        // Link "Lupa Password" selalu tampil; status WhatsApp dicek di halaman lupa password
        // (tidak memperlambat halaman login dengan request ke Fonnte).
        return view('website.auth.login');
    }

    private function isWhatsappConnected(): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('fonnte_connected', 60, function () {
            $token = config('services.fonnte.token');
            if (!$token) {
                return false;
            }
            try {
                $data = Http::withHeaders(['Authorization' => $token])
                    ->timeout(15)
                    ->post('https://api.fonnte.com/qr', ['type' => 'qr'])
                    ->json();
                return ($data['reason'] ?? null) === 'device already connect'
                    || ($data['status'] ?? null) === 'connected';
            } catch (\Exception $e) {
                return false;
            }
        });
    }

    public function showRegisterForm()
    {
        return view('website.auth.register');
    }
    

    public function storeRegister(Request $request)
    {
        \App\Support\IdentityRules::normalize($request, ['nik']);
        $request->validate([
            'nik' => \App\Support\IdentityRules::nik(),
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|max:20',
            'password' => 'required|string|min:6|confirmed',
        ] + Turnstile::rules(), Turnstile::messages() + \App\Support\IdentityRules::messages() + [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar gunakan email lain.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal harus 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.'
        ]);

        $user = User::create([
            'nik' => $request->nik,
            'name' => $request->name,
            'email' => strtolower($request->email),
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
        ]);

        $link = route('applicants.resume', ['id' => $user->id]); 
        
        $qrCodeSvg = QrCode::format('svg')->size(300)->generate($link);

        $user->update([
            'profile_qr' => $qrCodeSvg,
        ]);

        Auth::login($user);

        return redirect()->route('applicant.onboarding')
            ->with('success', 'Pendaftaran berhasil! Lengkapi profil Anda terlebih dahulu sebelum melamar.');
    }
    

    public function storeLogin(Request $request)
    {
        $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
        ] + Turnstile::rules(), Turnstile::messages() + [
            'login.required' => 'Email atau Nomor WhatsApp wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $credentials = filter_var($request->login, FILTER_VALIDATE_EMAIL)
            ? ['email' => $request->login, 'password' => $request->password]
            : ['phone' => $request->login, 'password' => $request->password];

        if (Auth::attempt($credentials, $request->remember)) {
            if (! Auth::user()->isActiveAccount()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->with('error', User::INACTIVE_MESSAGE)->withInput($request->only('login'));
            }

            $request->session()->regenerate();

            return redirect()->route('web.applicants.dashboard')->with('success', 'Login berhasil!');
        }

        return back()->with('error', 'Email/No HP atau Password yang Anda masukkan salah.')->withInput();
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('applicant-login')->with('success', 'Berhasil keluar.');
    }

    public function showForgotForm()
    {
        return view('website.auth.forgot', ['waConnected' => $this->isWhatsappConnected()]);
    }

    public function sendOtp(Request $request)
    {
        $channel = $request->input('channel') === 'email' ? 'email' : 'whatsapp';

        if ($channel === 'email') {
            $request->validate([
                'email' => 'required|email|max:255',
            ], [
                'email.required' => 'Alamat email wajib diisi.',
                'email.email' => 'Format email tidak valid.',
            ]);

            $user = User::where('email', strtolower(trim($request->email)))->first();
            if (!$user) {
                return back()->with('error', 'Email tidak terdaftar.')->withInput();
            }
        } else {
            $request->validate([
                'phone' => 'required|string|max:20',
            ], [
                'phone.required' => 'Nomor WhatsApp wajib diisi.',
            ]);

            $phone = $this->normalizePhone($request->phone);
            $user = User::where('phone', $request->phone)->orWhere('phone', $phone)->first();

            if (!$user || !$user->email) {
                return back()->with('error', 'Nomor WhatsApp tidak terdaftar.')->withInput();
            }
        }

        if (! $user->isActiveAccount()) {
            return back()->with('error', User::INACTIVE_MESSAGE)->withInput();
        }

        $otp = (string) random_int(100000, 999999);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($otp), 'created_at' => now()]
        );
        \Illuminate\Support\Facades\Cache::forget('otp_attempts:' . sha1($user->email));

        if ($channel === 'email') {
            try {
                Mail::to($user->email)->send(new PasswordResetOtpMail($user->name ?? 'Pengguna', $otp, 10));
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim OTP email: ' . $e->getMessage());
                return back()->with('error', 'Gagal mengirim OTP ke email. Coba lagi nanti.')->withInput();
            }
            $successMessage = 'Kode OTP telah dikirim ke email Anda. Cek juga folder Spam.';
        } else {
            $message = "🔐 *RESET PASSWORD* 🔐\n\nKode OTP Anda: *{$otp}*\n\nKode berlaku 10 menit. Jangan bagikan kode ini kepada siapa pun.\n\n*Tim HR Ciptakarir*";

            if (!$this->sendWhatsapp($phone, $message)) {
                return back()->with('error', 'Gagal mengirim OTP. Coba lagi nanti.')->withInput();
            }
            $successMessage = 'Kode OTP telah dikirim ke WhatsApp Anda.';
        }

        $request->session()->put('reset_email', $user->email);
        $request->session()->put('reset_channel', $channel);

        return redirect()->route('applicant-otp')->with('success', $successMessage);
    }

    public function showOtpForm(Request $request)
    {
        if (!$request->session()->has('reset_email')) {
            return redirect()->route('applicant-forgot');
        }
        return view('website.auth.otp', [
            'channel' => $request->session()->get('reset_channel', 'whatsapp'),
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate(['otp' => 'required|string'], ['otp.required' => 'Kode OTP wajib diisi.']);

        $email = $request->session()->get('reset_email');
        if (!$email) {
            return redirect()->route('applicant-forgot');
        }

        $row = DB::table('password_reset_tokens')->where('email', $email)->first();
        // Carbon 3: diffInMinutes() bertanda (negatif untuk waktu lampau), jadi pakai addMinutes()->isPast().
        if (!$row || \Illuminate\Support\Carbon::parse($row->created_at)->addMinutes(10)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            $request->session()->forget('reset_email');
            return redirect()->route('applicant-forgot')->with('error', 'Kode OTP kedaluwarsa. Silakan minta ulang.');
        }

        if (!Hash::check($request->otp, $row->token)) {
            // Maks. 5 kali salah per kode OTP; setelah itu kode dibatalkan (cegah tebak-tebakan).
            $attemptsKey = 'otp_attempts:' . sha1($email);
            $attempts = (int) \Illuminate\Support\Facades\Cache::get($attemptsKey, 0) + 1;
            \Illuminate\Support\Facades\Cache::put($attemptsKey, $attempts, now()->addMinutes(10));

            if ($attempts >= 5) {
                DB::table('password_reset_tokens')->where('email', $email)->delete();
                \Illuminate\Support\Facades\Cache::forget($attemptsKey);
                $request->session()->forget('reset_email');
                return redirect()->route('applicant-forgot')->with('error', 'Terlalu banyak percobaan kode OTP salah. Silakan minta kode baru.');
            }

            return back()->with('error', 'Kode OTP salah. Sisa percobaan: ' . (5 - $attempts) . '.');
        }

        \Illuminate\Support\Facades\Cache::forget('otp_attempts:' . sha1($email));
        DB::table('password_reset_tokens')->where('email', $email)->delete();
        $request->session()->put('reset_verified', $email);
        $request->session()->forget(['reset_email', 'reset_channel']);

        return redirect()->route('applicant-reset');
    }

    public function showResetForm(Request $request)
    {
        if (!$request->session()->has('reset_verified')) {
            return redirect()->route('applicant-forgot');
        }
        return view('website.auth.reset');
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:6|confirmed',
        ], [
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal harus 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $email = $request->session()->get('reset_verified');
        if (!$email) {
            return redirect()->route('applicant-forgot');
        }

        User::where('email', $email)->update(['password' => Hash::make($request->password)]);
        $request->session()->forget('reset_verified');

        return redirect()->route('applicant-login')->with('success', 'Password berhasil diperbarui. Silakan masuk.');
    }

    private function normalizePhone($phone)
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        return str_starts_with($phone, '0') ? '62' . substr($phone, 1) : $phone;
    }

    private function sendWhatsapp($phone, $message)
    {
        $token = config('services.fonnte.token');
        if (!$token) {
            Log::error('Fonnte TOKEN tidak terkonfigurasi di .env.');
            return false;
        }

        try {
            $response = Http::withHeaders(['Authorization' => $token])->asForm()->post('https://api.fonnte.com/send', [
                'target' => $phone,
                'message' => $message,
                'countryCode' => '62',
                'delay' => '2',
            ]);
            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Fonnte OTP Exception: ' . $e->getMessage());
            return false;
        }
    }
}
