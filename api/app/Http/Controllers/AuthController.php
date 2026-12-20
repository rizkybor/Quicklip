<?php

namespace App\Http\Controllers;

use App\Http\Resources\WorkspaceResource;
use App\Models\User;
use App\Services\WorkspaceProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request, WorkspaceProvisioner $provisioner)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ], [
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.letters' => 'Password harus berisi huruf.',
            'password.numbers' => 'Password harus berisi angka.',
        ]);

        $user = User::create($data);
        $provisioner->createDefault($user);

        return response()->json($this->session($user, $request), 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', $data['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }

        return response()->json($this->session($user, $request));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email']),
            'workspace' => new WorkspaceResource($this->workspace()),
            'workspaces' => $user->workspaces()->get()->map->only(['id', 'name']),
        ]);
    }

    private function session(User $user, Request $request): array
    {
        $token = $user->createToken(substr((string) $request->userAgent(), 0, 60) ?: 'web')->plainTextToken;

        return ['token' => $token, 'user' => $user->only(['id', 'name', 'email'])];
    }
}
