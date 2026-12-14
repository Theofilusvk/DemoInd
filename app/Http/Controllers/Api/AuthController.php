<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AuthController extends Controller
{
    public function __construct(private AuthService $service) {}

    public function providers(): JsonResponse
    {
        return $this->ok([
            'google_enabled' => $this->service->isGoogleConfigured(),
            'email_verification_required' => (bool) config('auth.require_email_verification', true),
        ], 'Daftar metode autentikasi');
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->service->register($request->validated());

        $message = $result['requires_verification']
            ? ($result['mail_sent']
                ? 'Registrasi berhasil. Silakan cek email Anda untuk tautan verifikasi.'
                : 'Registrasi berhasil. Email verifikasi siap dikirim ulang setelah konfigurasi SMTP aktif.')
            : 'Registrasi berhasil.';

        return $this->ok([
            'user' => new UserResource($result['user']),
            'requires_verification' => $result['requires_verification'],
            'mail_sent' => $result['mail_sent'],
        ], $message, 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->service->login($request->email, $request->password);

        if ($result['status'] === 'invalid') {
            return $this->fail('Email atau password salah', 401);
        }

        if ($result['status'] === 'admin_only') {
            return response()->json([
                'success' => false,
                'code' => 'ADMIN_LOGIN_REQUIRED',
                'message' => 'Akun administrator hanya dapat masuk melalui halaman login admin (/admin/login).',
            ], 403);
        }

        if ($result['status'] === 'unverified') {
            return response()->json([
                'success' => false,
                'code' => 'EMAIL_NOT_VERIFIED',
                'email' => $result['user']->email,
                'message' => 'Email Anda belum diverifikasi. Periksa kotak masuk atau kirim ulang tautan verifikasi.',
            ], 403);
        }

        return $this->ok([
            'user' => new UserResource($result['user']),
            'token' => $result['token'],
        ], 'Login berhasil');
    }

    public function adminLogin(LoginRequest $request): JsonResponse
    {
        $result = $this->service->adminLogin($request->email, $request->password);

        if ($result['status'] === 'invalid') {
            return $this->fail('Email atau password salah', 401);
        }

        if ($result['status'] === 'forbidden') {
            return response()->json([
                'success' => false,
                'code' => 'ADMIN_REQUIRED',
                'message' => 'Akses ditolak. Akun ini tidak memiliki hak akses administrator.',
            ], 403);
        }

        return $this->ok([
            'user' => new UserResource($result['user']),
            'token' => $result['token'],
        ], 'Login admin berhasil');
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        if (! $request->hasValidRelativeSignature()) {
            return $this->fail('Tautan verifikasi email tidak valid atau sudah kedaluwarsa.', 403);
        }

        $user = User::findOrFail($id);
        $result = $this->service->verifyEmail($user, $hash);

        if (! $result) {
            return $this->fail('Tautan verifikasi email tidak cocok.', 403);
        }

        return $this->ok([
            'user' => new UserResource($result['user']),
            'token' => $result['token'],
        ], 'Email berhasil diverifikasi.');
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $user = User::where('email', $email)->first();
        $mailSent = false;

        if ($user && ! $user->email_verified_at) {
            $mailSent = $this->service->sendVerificationEmail($user);
        }

        return $this->ok([
            'mail_sent' => $mailSent,
        ], 'Jika email terdaftar dan belum terverifikasi, tautan aktivasi baru telah dikirim ke kotak masuk Anda.');
    }

    public function googleRedirect(): RedirectResponse
    {
        try {
            return redirect()->away($this->service->createGoogleAuthUrl());
        } catch (RuntimeException $e) {
            return redirect('/login?oauth_error=' . urlencode($e->getMessage()));
        }
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect('/login?oauth_error=' . urlencode('Login Google dibatalkan oleh pengguna.'));
        }

        $code = (string) $request->query('code', '');
        $state = (string) $request->query('state', '');

        if ($code === '' || $state === '') {
            return redirect('/login?oauth_error=' . urlencode('Parameter callback Google tidak lengkap.'));
        }

        try {
            $exchangeCode = $this->service->handleGoogleCallback($code, $state);

            return redirect('/auth/google/callback?code=' . urlencode($exchangeCode));
        } catch (RuntimeException $e) {
            return redirect('/login?oauth_error=' . urlencode($e->getMessage()));
        }
    }

    public function googleExchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $result = $this->service->exchangeGoogleCode((string) $validated['code']);
        if (! $result) {
            return $this->fail('Kode sesi Google tidak valid atau sudah kedaluwarsa.', 401);
        }

        return $this->ok([
            'user' => new UserResource($result['user']),
            'token' => $result['token'],
        ], 'Login Google berhasil');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok(new UserResource($request->user()), 'Profil user');
    }

    public function logout(Request $request): JsonResponse
    {
        $this->service->logout($request->user());

        return $this->ok(null, 'Logout berhasil');
    }
}
