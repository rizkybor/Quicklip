<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Profil pengguna: data diri, password, dan sesi login (token Sanctum) yang aktif.
 */
class ProfileController extends Controller
{
    /** @var array<string, string> */
    private const MESSAGES = [
        'name.required' => 'Nama wajib diisi.',
        'email.required' => 'Email wajib diisi.',
        'email.email' => 'Format email tidak valid.',
        'email.unique' => 'Email ini sudah dipakai akun lain.',
        'current_password.required' => 'Masukkan password saat ini.',
        'password.required' => 'Masukkan password baru.',
        'password.confirmed' => 'Konfirmasi password tidak sama.',
        'password.different' => 'Password baru harus berbeda dari yang lama.',
        'password.min' => 'Password minimal 8 karakter.',
        'password.letters' => 'Password harus berisi huruf.',
        'password.numbers' => 'Password harus berisi angka.',
    ];

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request));
    }

    /** Ubah nama/email. Mengganti email wajib memasukkan password saat ini. */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'string'],
        ], self::MESSAGES);
        if (isset($data['email']) && strcasecmp($data['email'], $user->email) !== 0) {
            $this->checkPassword($user, $data['current_password'] ?? null);
        }
        unset($data['current_password']);
        $user->update($data);

        return response()->json($this->payload($request));
    }

    /** Ganti password; semua sesi lain otomatis dikeluarkan. */
    public function password(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ], self::MESSAGES);
        $this->checkPassword($user, $data['current_password']);
        $user->update(['password' => $data['password']]);
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();

        return response()->json($this->payload($request));
    }

    /** Keluarkan satu sesi milik pengguna ini. */
    public function destroySession(Request $request, string $session): Response
    {
        $request->user()->tokens()->whereKey($session)->firstOrFail()->delete();

        return response()->noContent();
    }

    /** Keluar dari semua perangkat lain. */
    public function destroyOtherSessions(Request $request): Response
    {
        $request->user()->tokens()->whereKeyNot($request->user()->currentAccessToken()->getKey())->delete();

        return response()->noContent();
    }

    private function checkPassword($user, ?string $password): void
    {
        if (! $password || ! $user->password || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Password saat ini salah.']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $user = $request->user();
        $current = $user->currentAccessToken()->getKey();

        return [
            'user' => $user->only(['id', 'name', 'email', 'created_at']),
            'memberships' => $user->workspaces()->with('plan')->get()->map(fn ($w) => [
                'id' => $w->id, 'name' => $w->name, 'role' => $w->pivot->role ?? null, 'plan' => $w->plan?->name,
            ]),
            'sessions' => $user->tokens()->latest('last_used_at')->latest()->get()->map(fn (PersonalAccessToken $t) => [
                'id' => $t->id,
                'device' => $t->name,
                'last_used_at' => $t->last_used_at,
                'created_at' => $t->created_at,
                'expires_at' => $t->expires_at ?? $t->created_at?->addMinutes((int) config('sanctum.expiration')),
                'current' => $t->id === $current,
            ]),
        ];
    }
}
