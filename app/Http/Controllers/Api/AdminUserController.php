<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    public function index(Request $request): JsonResponse
    {
        $query = User::withCount(['applications', 'applicationDatabases'])->latest('id');

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $role = trim((string) $request->query('role', ''));
        if (in_array($role, ['user', 'admin'], true)) {
            $query->where('role', $role);
        }

        $verified = $request->query('verified');
        if ($verified === '1' || $verified === 'true') {
            $query->whereNotNull('email_verified_at');
        } elseif ($verified === '0' || $verified === 'false') {
            $query->whereNull('email_verified_at');
        }

        $users = $query->get()->map(fn (User $user) => $this->formatUser($user))->values();

        return $this->ok($users, 'Daftar akun pengguna');
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(['user', 'admin'])],
            'is_verified' => ['sometimes', 'boolean'],
        ]);

        $isVerified = array_key_exists('is_verified', $validated)
            ? (bool) $validated['is_verified']
            : true;

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'role' => $validated['role'],
            'email_verified_at' => $isVerified ? now() : null,
        ])->refresh()->loadCount(['applications', 'applicationDatabases']);

        return $this->ok($this->formatUser($user), 'Akun pengguna berhasil dibuat', 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(['user', 'admin'])],
            'password' => ['nullable', 'string', 'min:6'],
            'is_verified' => ['sometimes', 'boolean'],
        ]);

        if ($user->id === $request->user()->id && $validated['role'] !== 'admin') {
            return $this->fail('Anda tidak dapat menurunkan role akun admin Anda sendiri.', 422);
        }

        $updates = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'role' => $validated['role'],
        ];

        if (filled($validated['password'] ?? null)) {
            $updates['password'] = $validated['password'];
        }

        if (array_key_exists('is_verified', $validated)) {
            $updates['email_verified_at'] = $validated['is_verified']
                ? ($user->email_verified_at ?: now())
                : null;
        }

        $user->update($updates);
        $user->refresh()->loadCount(['applications', 'applicationDatabases']);

        return $this->ok($this->formatUser($user), 'Akun pengguna berhasil diperbarui');
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return $this->fail('Anda tidak dapat menghapus akun admin yang sedang digunakan.', 422);
        }

        foreach ($user->applications()->get() as $app) {
            $this->applications->delete($app);
        }

        $user->tokens()->delete();
        $user->delete();

        return $this->ok(null, 'Akun pengguna berhasil dihapus');
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_verified' => $user->email_verified_at !== null,
            'email_verified_at' => $user->email_verified_at,
            'applications_count' => (int) ($user->applications_count ?? 0),
            'databases_count' => (int) ($user->application_databases_count ?? 0),
            'created_at' => $user->created_at,
        ];
    }
}
