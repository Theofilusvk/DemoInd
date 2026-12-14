<?php

namespace App\Services;

use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use Throwable;

class AuthService
{
    public function register(array $data): array
    {
        $email = strtolower(trim((string) $data['email']));

        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'email' => ['Email sudah terdaftar. Gunakan email lain atau masuk ke akun Anda.'],
            ]);
        }

        $user = User::create([
            'name' => trim((string) $data['name']),
            'email' => $email,
            'password' => $data['password'],
            'role' => 'user',
            'email_verified_at' => null,
        ])->refresh();

        $requiresVerification = (bool) config('auth.require_email_verification', true);
        $mailSent = false;

        if ($requiresVerification) {
            $mailSent = $this->sendVerificationEmail($user);
        } else {
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->refresh();
        }

        return [
            'user' => $user,
            'requires_verification' => $requiresVerification,
            'mail_sent' => $mailSent,
        ];
    }

    public function buildVerificationUrl(User $user): string
    {
        $hash = sha1(strtolower($user->email));
        $signedRelative = URL::temporarySignedRoute(
            'api.verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => $hash],
            absolute: false,
        );

        $queryString = (string) parse_url($signedRelative, PHP_URL_QUERY);
        parse_str($queryString, $query);

        $params = http_build_query([
            'id' => $user->id,
            'hash' => $hash,
            'expires' => $query['expires'] ?? '',
            'signature' => $query['signature'] ?? '',
        ]);

        return rtrim((string) config('app.url', 'http://localhost:8000'), '/') . '/verify-email?' . $params;
    }

    public function sendVerificationEmail(User $user): bool
    {
        $url = $this->buildVerificationUrl($user);

        try {
            Mail::to($user->email)->send(new VerifyEmailMail($user, $url));

            return true;
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim email verifikasi SMTP: ' . $e->getMessage());

            return false;
        }
    }

    public function verifyEmail(User $user, string $hash): ?array
    {
        if (! hash_equals(sha1(strtolower($user->email)), $hash)) {
            return null;
        }

        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->refresh();
        }

        return [
            'user' => $user,
            'token' => $user->createToken('api-token')->plainTextToken,
        ];
    }

    public function login(string $email, string $password): array
    {
        $user = User::where('email', strtolower(trim($email)))->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            return ['status' => 'invalid'];
        }

        if ($user->role === 'admin') {
            return [
                'status' => 'admin_only',
                'user' => $user,
            ];
        }

        if ((bool) config('auth.require_email_verification', true) && ! $user->email_verified_at) {
            return [
                'status' => 'unverified',
                'user' => $user,
            ];
        }

        return [
            'status' => 'ok',
            'user' => $user,
            'token' => $user->createToken('api-token')->plainTextToken,
        ];
    }

    public function adminLogin(string $email, string $password): array
    {
        $user = User::where('email', strtolower(trim($email)))->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            return ['status' => 'invalid'];
        }

        if ($user->role !== 'admin') {
            return [
                'status' => 'forbidden',
                'user' => $user,
            ];
        }

        return [
            'status' => 'ok',
            'user' => $user,
            'token' => $user->createToken('admin-api-token')->plainTextToken,
        ];
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    public function isGoogleConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }

    public function createGoogleAuthUrl(): string
    {
        if (! $this->isGoogleConfigured()) {
            throw new RuntimeException('Google OAuth belum dikonfigurasi. Isi GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di .env.');
        }

        $state = Str::random(40);
        Cache::put("google_oauth_state:{$state}", true, now()->addMinutes(10));

        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $query;
    }

    public function handleGoogleCallback(string $code, string $state): string
    {
        if (! $this->isGoogleConfigured()) {
            throw new RuntimeException('Google OAuth belum dikonfigurasi.');
        }

        if (! Cache::pull("google_oauth_state:{$state}")) {
            throw new RuntimeException('Sesi OAuth Google tidak valid atau kedaluwarsa. Silakan coba masuk lagi.');
        }

        $tokenResponse = Http::asForm()
            ->timeout(10)
            ->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => config('services.google.redirect'),
                'grant_type' => 'authorization_code',
            ]);

        if (! $tokenResponse->successful() || ! $tokenResponse->json('access_token')) {
            throw new RuntimeException('Gagal menukarkan kode otorisasi Google.');
        }

        $profileResponse = Http::withToken((string) $tokenResponse->json('access_token'))
            ->timeout(10)
            ->get('https://www.googleapis.com/oauth2/v3/userinfo');

        if (! $profileResponse->successful()) {
            throw new RuntimeException('Gagal mengambil profil akun Google.');
        }

        $profile = $profileResponse->json();
        $googleId = trim((string) ($profile['sub'] ?? ''));
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $name = trim((string) ($profile['name'] ?? ''));
        $avatar = isset($profile['picture']) ? (string) $profile['picture'] : null;
        $emailVerified = (bool) ($profile['email_verified'] ?? true);

        if ($googleId === '' || $email === '') {
            throw new RuntimeException('Profil Google tidak menyertakan ID atau alamat email yang valid.');
        }

        $user = User::where('google_id', $googleId)
            ->orWhereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($user) {
            if ($user->role === 'admin') {
                throw new RuntimeException('Akun administrator hanya dapat masuk melalui halaman login admin (/admin/login).');
            }

            $updates = [
                'google_id' => $user->google_id ?: $googleId,
                'avatar' => $avatar ?: $user->avatar,
            ];
            if (! $user->email_verified_at && $emailVerified) {
                $updates['email_verified_at'] = now();
            }
            $user->forceFill($updates)->save();
            $user->refresh();
        } else {
            $user = User::create([
                'name' => $name !== '' ? $name : (strstr($email, '@', true) ?: 'Pengguna Google'),
                'email' => $email,
                'google_id' => $googleId,
                'avatar' => $avatar,
                'password' => Str::random(32),
                'role' => 'user',
                'email_verified_at' => $emailVerified ? now() : null,
            ])->refresh();
        }

        $token = $user->createToken('google-oauth-token')->plainTextToken;
        $exchangeCode = Str::random(48);

        Cache::put("google_oauth_exchange:{$exchangeCode}", [
            'user_id' => $user->id,
            'token' => $token,
        ], now()->addSeconds(60));

        return $exchangeCode;
    }

    public function exchangeGoogleCode(string $exchangeCode): ?array
    {
        $payload = Cache::pull("google_oauth_exchange:{$exchangeCode}");
        if (! is_array($payload) || empty($payload['user_id']) || empty($payload['token'])) {
            return null;
        }

        $user = User::find($payload['user_id']);
        if (! $user) {
            return null;
        }

        return [
            'user' => $user,
            'token' => (string) $payload['token'],
        ];
    }
}
