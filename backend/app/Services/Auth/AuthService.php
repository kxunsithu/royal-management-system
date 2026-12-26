<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Audit\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function login(string $login, string $password, string $deviceName, Request $request): array
    {
        $user = User::query()
            ->where(function ($q) use ($login) {
                $q->where('email', $login)->orWhere('username', $login);
            })
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['login' => 'Invalid credentials.']);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages(['login' => 'Account is not active.']);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken($deviceName)->plainTextToken;
        $this->audit->log($user->id, 'auth.login', 'auth', $user, null, null, $request);

        return ['user' => $user->load(['roles', 'branch']), 'token' => $token];
    }

    public function logout(Request $request): void
    {
        $user = $request->user();
        if ($user?->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }
        $this->audit->log($user?->id, 'auth.logout', 'auth', $user, null, null, $request);
    }
}
