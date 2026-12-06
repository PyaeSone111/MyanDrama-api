<?php

namespace App\Services\Auth;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function register(array $data, Request $request): User
    {
        $user = User::query()->create([
            'name' => $data['name'],
            'username' => $data['username'] ?? null,
            'email' => $data['email'],
            'password' => $data['password'],
            'locale' => $data['locale'] ?? 'my',
            'status' => AccountStatus::Active,
        ]);

        $user->assignRole('user');

        event(new Registered($user));

        $this->auditLogs->record($user, 'auth.registered', $user, [
            'email' => $user->email,
        ], $request);

        return $user;
    }

    public function login(array $credentials, Request $request, bool $requireAdmin = false): array
    {
        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => ['This account has been suspended.'],
            ]);
        }

        if ($requireAdmin && ! $user->isAdmin()) {
            throw ValidationException::withMessages([
                'email' => ['Administrator access required.'],
            ]);
        }

        if (! $requireAdmin && $user->isAdmin() && ! $user->hasRole('user')) {
            // Admins may still use customer login if they also have user content access.
        }

        if ($request->hasSession()) {
            Auth::login($user, (bool) ($credentials['remember'] ?? false));
            $request->session()->regenerate();
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken($requireAdmin ? 'admin' : 'customer')->plainTextToken;

        $this->auditLogs->record($user, $requireAdmin ? 'auth.admin_login' : 'auth.login', $user, [], $request);

        return [
            'user' => $user->load('roles', 'permissions'),
            'token' => $token,
        ];
    }

    public function logout(Request $request): void
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user) {
            $currentToken = $user->currentAccessToken();
            if ($currentToken) {
                $currentToken->delete();
            }

            $this->auditLogs->record($user, 'auth.logout', $user, [], $request);
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    public function sendPasswordResetLink(string $email): string
    {
        return Password::sendResetLink(['email' => $email]);
    }

    public function resetPassword(array $data): string
    {
        return Password::reset(
            $data,
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword, Request $request): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->forceFill(['password' => $newPassword])->save();
        $user->tokens()->delete();

        $this->auditLogs->record($user, 'auth.password_changed', $user, [], $request);
    }

    public function updateProfile(User $user, array $data, Request $request): User
    {
        $user->fill(collect($data)->only([
            'name',
            'username',
            'phone',
            'locale',
        ])->all());

        if ($request->hasFile('profile_photo')) {
            $path = $request->file('profile_photo')->store('profile-photos', 'public');
            $user->profile_photo_path = $path;
        }

        $user->save();

        $this->auditLogs->record($user, 'auth.profile_updated', $user, [
            'fields' => array_keys($data),
        ], $request);

        return $user->fresh();
    }

    public function markEmailVerified(User $user, Request $request): void
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
            $this->auditLogs->record($user, 'auth.email_verified', $user, [], $request);
        }
    }
}
