<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Officer;
use App\Models\User;
use App\Services\BrevoMailService;
use App\Support\Audit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use LogicException;
use Throwable;

abstract class GuardAuthController extends Controller
{
    abstract protected function guardName(): string;

    protected function roleTitle(): string
    {
        return match ($this->guardName()) {
            'admin' => 'Dinas / Super Admin',
            'officer' => 'Admin Operasional',
            'user' => 'Pengguna Surplus Food',
            default => throw new LogicException('Guard autentikasi tidak dikenali.'),
        };
    }

    protected function passwordBrokerName(): string
    {
        return match ($this->guardName()) {
            'admin' => 'admins',
            'officer' => 'officers',
            'user' => 'users',
            default => throw new LogicException('Guard autentikasi tidak dikenali.'),
        };
    }

    protected function accountModel(): string
    {
        return match ($this->guardName()) {
            'admin' => Admin::class,
            'officer' => Officer::class,
            'user' => User::class,
            default => throw new LogicException('Guard autentikasi tidak dikenali.'),
        };
    }

    public function showLogin(Request $request)
    {
        $guard = $this->guardName();

        if (Auth::guard($guard)->check()) {
            $user = Auth::guard($guard)->user();
            $pending = $request->session()->get('2fa.pending.guard') === $guard
                && (int) $request->session()->get('2fa.pending.user_id') === (int) $user->getAuthIdentifier();

            if ($pending) {
                if ($this->hasAcceptedLatestTerms($user)) {
                    return redirect()->route($guard.'.two-factor.show');
                }

                return view('auth.'.($guard === 'user' ? 'user' : $guard).'-login', [
                    'guard' => $guard,
                    'roleTitle' => $this->roleTitle(),
                    'showTermsModal' => true,
                    'pendingEmail' => $user->email,
                ]);
            }

            if ($request->session()->get('2fa.verified.'.$guard)) {
                return redirect()->route($guard.'.dashboard');
            }

            Auth::guard($guard)->logout();
        }

        return view('auth.'.($guard === 'user' ? 'user' : $guard).'-login', [
            'guard' => $guard,
            'roleTitle' => $this->roleTitle(),
            'showTermsModal' => false,
        ]);
    }

    public function login(Request $request)
    {
        $guard = $this->guardName();

        // Jangan izinkan POST login kedua mengganti identitas ketika sesi sedang
        // berada di tahap persetujuan ToS atau verifikasi OTP.
        if (Auth::guard($guard)->check() && $request->session()->get('2fa.pending.guard') === $guard) {
            $user = Auth::guard($guard)->user();
            return $this->hasAcceptedLatestTerms($user)
                ? redirect()->route($guard.'.two-factor.show')
                : redirect()->route($guard.'.login');
        }

        $submittedEmail = substr((string) $request->input('email'), 0, 190);

        Audit::record($request, $guard, 'login_attempted', ['email' => $submittedEmail], null);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        // Cloudflare Turnstile: verifikasi token di server, bukan hanya di browser.
        $captchaToken = $request->input('cf-turnstile-response');
        if (!is_string($captchaToken) || $captchaToken === '' || strlen($captchaToken) > 2048) {
            throw ValidationException::withMessages(['captcha' => 'Silakan selesaikan verifikasi CAPTCHA terlebih dahulu.']);
        }

        $secretKey = (string) config('services.turnstile.secret_key');
        if ($secretKey === '') {
            report(new RuntimeException('Cloudflare Turnstile Secret Key belum dikonfigurasi.'));
            throw ValidationException::withMessages(['captcha' => 'Layanan verifikasi sedang tidak tersedia.']);
        }

        try {
            $captchaResponse = Http::asForm()->acceptJson()->timeout(10)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => $secretKey,
                    'response' => $captchaToken,
                    'remoteip' => $request->ip(),
                ]);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['captcha' => 'Verifikasi CAPTCHA gagal dihubungi. Silakan coba kembali.']);
        }

        $captchaHostname = strtolower((string) $captchaResponse->json('hostname'));
        $requestHostname = strtolower($request->getHost());
        if (
            !$captchaResponse->successful() ||
            !$captchaResponse->json('success') ||
            $captchaResponse->json('action') !== 'login' ||
            $captchaHostname === '' ||
            !hash_equals($requestHostname, $captchaHostname)
        ) {
            Audit::record($request, $guard, 'captcha_failed', [], null);
            throw ValidationException::withMessages(['captcha' => 'Verifikasi CAPTCHA gagal atau kedaluwarsa. Silakan coba lagi.']);
        }

        // Pembatasan IP baru dihitung setelah CAPTCHA valid agar request bot
        // tanpa token tidak mudah mengunci pengguna lain di jaringan yang sama.
        $globalIpKey = 'login-global-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($globalIpKey, (int) config('security.global_ip_max_attempts', 40))) {
            Audit::record($request, $guard, 'login_global_ip_rate_limited', [], null);
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak permintaan login dari jaringan ini. Coba kembali dalam '.RateLimiter::availableIn($globalIpKey).' detik.',
            ]);
        }
        RateLimiter::hit($globalIpKey, (int) config('security.global_ip_decay_seconds', 300));

        $ipKey = 'login-ip:'.$guard.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, (int) config('security.login_ip_max_attempts', 20))) {
            Audit::record($request, $guard, 'login_rate_limited', ['email' => $data['email']], null);
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan dari jaringan ini. Coba kembali dalam '.RateLimiter::availableIn($ipKey).' detik.',
            ]);
        }
        RateLimiter::hit($ipKey, (int) config('security.login_ip_decay_seconds', 60));

        $key = 'login:'.$guard.':'.$request->ip().':'.strtolower($data['email']);
        $maxAttempts = (int) config('security.login_max_attempts', 5);
        $decaySeconds = (int) config('security.login_decay_seconds', 900);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            Audit::record($request, $guard, 'login_rate_limited', ['email' => $data['email']], null);
            return back()->withErrors([
                'email' => 'Percobaan kata sandi mencapai batas. Gunakan fitur lupa sandi atau coba kembali dalam '.RateLimiter::availableIn($key).' detik.',
            ])->with('show_forgot_password', true);
        }

        // Hitung percobaan sebelum autentikasi agar percobaan ke-5 yang salah langsung menampilkan tautan lupa sandi.
        RateLimiter::hit($key, $decaySeconds);

        if (!Auth::guard($guard)->attempt(['email' => $data['email'], 'password' => $data['password']], false)) {
            Audit::record($request, $guard, 'login_failed', ['email' => $data['email']], null);
            $locked = RateLimiter::tooManyAttempts($key, $maxAttempts);

            $response = back()->withErrors([
                'email' => $locked
                    ? 'Kata sandi salah 5 kali. Silakan gunakan fitur lupa sandi. Percobaan login dikunci sementara.'
                    : 'Email atau kata sandi tidak valid.',
            ]);

            return $locked ? $response->with('show_forgot_password', true) : $response;
        }

        RateLimiter::clear($key);
        $user = Auth::guard($guard)->user();

        if (!$this->accountCanLogin($user)) {
            Auth::guard($guard)->logout();
            $request->session()->regenerateToken();
            Audit::record($request, $guard, 'login_blocked_account_status', ['email' => $data['email']], (int) $user->getAuthIdentifier());
            throw ValidationException::withMessages(['email' => $this->accountBlockedMessage()]);
        }

        if (!(bool) $user->two_factor_enabled) {
            Auth::guard($guard)->logout();
            Audit::record($request, $guard, 'login_blocked_2fa_disabled', ['email' => $data['email']], (int) $user->getAuthIdentifier());
            throw ValidationException::withMessages(['email' => 'Akun tidak dapat masuk karena 2FA wajib belum diaktifkan. Hubungi administrator.']);
        }

        $request->session()->regenerate();
        $request->session()->forget([
            '2fa.verified.'.$guard,
            '2fa.otp_hash',
            '2fa.otp_expires_at',
            'security.active_tab.'.$guard,
            'security.last_activity.'.$guard,
        ]);
        $request->session()->put('2fa.pending.guard', $guard);
        $request->session()->put('2fa.pending.user_id', (int) $user->getAuthIdentifier());
        Audit::record($request, $guard, 'password_verified_2fa_pending', ['email' => $data['email']], (int) $user->getAuthIdentifier());

        // Tampilkan modal ToS setelah password dan CAPTCHA valid, sebelum OTP dikirim.
        if (!$this->hasAcceptedLatestTerms($user)) {
            return redirect()->route($guard.'.login')->with('show_terms_modal', true);
        }

        return $this->sendOtpAndRedirect($request, $user);
    }

    protected function hasAcceptedLatestTerms($user): bool
    {
        return DB::table('terms_acceptances')
            ->where('guard', $this->guardName())
            ->where('user_id', $user->getAuthIdentifier())
            ->where('version', config('terms.version', '1.0'))
            ->exists();
    }

    public function acceptTerms(Request $request)
    {
        $guard = $this->guardName();
        $this->assertPendingIdentity($request, $guard);
        $request->validate(['accepted' => ['required', 'accepted']]);
        $user = Auth::guard($guard)->user();

        DB::table('terms_acceptances')->insertOrIgnore([
            'guard' => $guard,
            'user_id' => $user->getAuthIdentifier(),
            'version' => config('terms.version', '1.0'),
            'accepted_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);

        Audit::record($request, $guard, 'terms_accepted', ['version' => config('terms.version', '1.0')], (int) $user->getAuthIdentifier());
        return $this->sendOtpAndRedirect($request, $user);
    }

    protected function assertPendingIdentity(Request $request, string $guard): void
    {
        abort_unless(
            Auth::guard($guard)->check() &&
            $request->session()->get('2fa.pending.guard') === $guard &&
            (int) $request->session()->get('2fa.pending.user_id') === (int) Auth::guard($guard)->id(),
            403
        );
    }

    protected function sendOtpAndRedirect(Request $request, $user)
    {
        $guard = $this->guardName();
        try {
            $this->issueOtp($request, $user);
        } catch (Throwable $exception) {
            report($exception);
            return redirect()->route($guard.'.two-factor.show')->withErrors([
                'code' => 'OTP gagal dikirim. Periksa koneksi dan konfigurasi email, lalu gunakan tombol kirim ulang.',
            ]);
        }

        return redirect()->route($guard.'.two-factor.show')->with('status', 'Kode verifikasi dikirim ke email terdaftar dan berlaku selama 5 menit.');
    }

    public function showTwoFactor(Request $request)
    {
        $guard = $this->guardName();
        $this->assertPendingIdentity($request, $guard);
        $user = Auth::guard($guard)->user();
        if (!$this->hasAcceptedLatestTerms($user)) {
            return redirect()->route($guard.'.login');
        }
        return view('auth.two-factor', [
            'guard' => $guard,
            'roleTitle' => $this->roleTitle(),
            'email' => $user->email,
        ]);
    }

    public function verifyTwoFactor(Request $request)
    {
        $guard = $this->guardName();
        $this->assertPendingIdentity($request, $guard);
        $user = Auth::guard($guard)->user();
        abort_unless($this->hasAcceptedLatestTerms($user), 403);

        $key = '2fa-verify:'.$guard.':'.$request->ip().':'.$user->getAuthIdentifier();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            Audit::record($request, $guard, '2fa_rate_limited', [], (int) $user->getAuthIdentifier());
            throw ValidationException::withMessages(['code' => 'Terlalu banyak percobaan kode. Coba kembali dalam '.RateLimiter::availableIn($key).' detik.']);
        }

        $rawCode = $request->input('code', '');
        $submittedCode = is_string($rawCode) ? $rawCode : '';
        $formatValid = preg_match('/^[0-9]{6}$/D', $submittedCode) === 1;
        Audit::record($request, $guard, '2fa_attempted', ['format_valid' => $formatValid], (int) $user->getAuthIdentifier());
        $hash = $request->session()->get('2fa.otp_hash');
        $expiresAt = (int) $request->session()->get('2fa.otp_expires_at', 0);
        $codeValid = $formatValid && $hash && now()->timestamp <= $expiresAt && Hash::check($submittedCode, $hash);

        if (!$codeValid) {
            RateLimiter::hit($key, 300);
            if (!$hash || now()->timestamp > $expiresAt) {
                $request->session()->forget(['2fa.otp_hash', '2fa.otp_expires_at']);
            }
            $reason = !$formatValid ? 'invalid_format' : ((!$hash || now()->timestamp > $expiresAt) ? 'expired_or_missing' : 'invalid_code');
            Audit::record($request, $guard, '2fa_failed', ['reason' => $reason], (int) $user->getAuthIdentifier());
            throw ValidationException::withMessages(['code' => 'Kode salah atau sudah kedaluwarsa. Masukkan 6 digit yang benar.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget([
            '2fa.pending.guard', '2fa.pending.user_id', '2fa.otp_hash', '2fa.otp_expires_at',
            'security.active_tab.'.$guard,
        ]);
        $request->session()->put('2fa.verified.'.$guard, true);
        $request->session()->put('security.last_activity.'.$guard, now()->timestamp);
        $request->session()->regenerate();

        if ($guard === 'admin') {
            $user->forceFill(['last_login_ip' => $request->ip()])->save();
        }

        Audit::record($request, $guard, '2fa_verified_login_success', [], (int) $user->getAuthIdentifier());
        return redirect()->route($guard.'.dashboard')->with('status', 'Verifikasi berhasil. Selamat datang.');
    }

    public function resendTwoFactor(Request $request)
    {
        $guard = $this->guardName();
        $this->assertPendingIdentity($request, $guard);
        $user = Auth::guard($guard)->user();
        abort_unless($this->hasAcceptedLatestTerms($user), 403);
        $key = '2fa-resend:'.$guard.':'.$user->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, 1)) {
            Audit::record($request, $guard, '2fa_resend_rate_limited', [], (int) $user->getAuthIdentifier());
            throw ValidationException::withMessages(['code' => 'Permintaan OTP dibatasi. Coba kembali dalam '.RateLimiter::availableIn($key).' detik.']);
        }

        RateLimiter::hit($key, 60);
        try {
            $this->issueOtp($request, $user);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['code' => 'OTP gagal dikirim. Periksa konfigurasi email.']);
        }

        return back()->with('status', 'Kode OTP baru telah dikirim. Kode sebelumnya tidak berlaku.');
    }

    protected function issueOtp(Request $request, $user): void
    {
        $sendKey = '2fa-send:'.$this->guardName().':'.$user->getAuthIdentifier();
        if (RateLimiter::tooManyAttempts($sendKey, 1)) {
            Audit::record($request, $this->guardName(), '2fa_otp_issue_rate_limited', [], (int) $user->getAuthIdentifier());
            throw new RuntimeException('Permintaan OTP dibatasi. Tunggu sebelum meminta kode baru.');
        }

        RateLimiter::hit($sendKey, 60);
        $code = (string) random_int(100000, 999999);
        app(BrevoMailService::class)->sendOtp((string) $user->email, $code, $this->roleTitle());
        $request->session()->put('2fa.otp_hash', Hash::make($code));
        $request->session()->put('2fa.otp_expires_at', now()->addMinutes(5)->timestamp);
        Audit::record($request, $this->guardName(), '2fa_otp_issued', ['channel' => 'brevo_api', 'expires_in_seconds' => 300], (int) $user->getAuthIdentifier());
    }

    // LUPA SANDI: halaman hanya ditampilkan untuk guard yang sedang dipakai.
    public function showForgotPassword()
    {
        return view('auth.password-email', [
            'guard' => $this->guardName(),
            'roleTitle' => $this->roleTitle(),
        ]);
    }

    public function sendPasswordResetLink(Request $request)
    {
        $guard = $this->guardName();
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $key = 'password-reset-request:'.$guard.':'.$request->ip();
        $max = (int) config('security.password_reset_max_attempts', 3);
        $decay = (int) config('security.password_reset_decay_seconds', 900);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            return back()->withErrors(['email' => 'Permintaan reset terlalu sering. Coba kembali dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        RateLimiter::hit($key, $decay);

        $model = $this->accountModel();
        $user = $model::query()->where('email', $data['email'])->first();

        // Respons selalu sama agar pihak luar tidak dapat menebak apakah email terdaftar.
        if ($user) {
            $accountKey = 'password-reset-account:'.$guard.':'.hash('sha256', strtolower((string) $user->email));
            if (RateLimiter::tooManyAttempts($accountKey, 1)) {
                return redirect()->route($guard.'.password.request')->with(
                    'status',
                    'Jika alamat email terdaftar, tautan pengaturan ulang kata sandi akan dikirim. Periksa Inbox dan folder Spam.'
                );
            }
            RateLimiter::hit($accountKey, 60);

            try {
                $token = Password::broker($this->passwordBrokerName())->createToken($user);
                $url = route($guard.'.password.reset', [
                    'token' => $token,
                    'email' => $user->email,
                ]);
                app(BrevoMailService::class)->sendPasswordResetLink(
                    (string) $user->email,
                    $url,
                    $this->roleTitle()
                );
                Audit::record($request, $guard, 'password_reset_link_sent', [], (int) $user->getAuthIdentifier());
            } catch (Throwable $exception) {
                report($exception);
                Audit::record($request, $guard, 'password_reset_email_failed', [], (int) $user->getAuthIdentifier());
            }
        }

        return redirect()->route($guard.'.password.request')->with(
            'status',
            'Jika alamat email terdaftar, tautan pengaturan ulang kata sandi akan dikirim. Periksa Inbox dan folder Spam.'
        );
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.password-reset', [
            'guard' => $this->guardName(),
            'email' => (string) $request->query('email', ''),
            'token' => $token,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $guard = $this->guardName();
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        $resetKey = 'password-reset-verify:'.$guard.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($resetKey, 5)) {
            return back()->withErrors(['email' => 'Terlalu banyak percobaan tautan reset. Coba kembali dalam '.RateLimiter::availableIn($resetKey).' detik.']);
        }
        RateLimiter::hit($resetKey, 900);

        $status = Password::broker($this->passwordBrokerName())->reset(
            $data,
            function ($user, string $password) use ($request, $guard) {
                $user->forceFill(['password' => $password])->save();
                event(new PasswordReset($user));
                Audit::record($request, $guard, 'password_reset_completed', [], (int) $user->getAuthIdentifier());
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            RateLimiter::clear($resetKey);
            return redirect()->route($guard.'.login')->with('status', 'Kata sandi berhasil diperbarui. Silakan masuk menggunakan kata sandi baru.');
        }

        $message = match ($status) {
            Password::INVALID_TOKEN => 'Tautan reset tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.',
            Password::INVALID_USER => 'Permintaan reset tidak dapat diproses.',
            Password::RESET_THROTTLED => 'Terlalu banyak permintaan. Tunggu sebelum mencoba kembali.',
            default => 'Kata sandi tidak dapat diperbarui. Silakan coba lagi.',
        };

        return back()->withErrors(['email' => $message]);
    }

    protected function accountCanLogin($user): bool
    {
        return match ($this->guardName()) {
            'admin', 'officer' => (bool) $user->is_active,
            'user' => (bool) $user->is_active && (
                ($user->user_type === 'mitra' && $user->partner && $user->partner->status === 'verified') ||
                ($user->user_type === 'penerima' && $user->recipient && $user->recipient->is_active)
            ),
            default => false,
        };
    }

    protected function accountBlockedMessage(): string
    {
        if ($this->guardName() === 'user') {
            return 'Akun pengguna belum aktif, belum terhubung ke profil, atau status mitra belum diverifikasi.';
        }
        return 'Akun tidak aktif. Hubungi administrator terkait.';
    }

    public function logout(Request $request)
    {
        $guard = $this->guardName();
        $userId = Auth::guard($guard)->id();
        if ($userId) {
            Audit::record($request, $guard, 'logout', [], (int) $userId);
        }
        Auth::guard($guard)->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route($guard.'.login');
    }
}
