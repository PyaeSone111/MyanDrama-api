<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UserAdminService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function paginate(Request $request): LengthAwarePaginator
    {
        return User::query()
            ->with('roles')
            ->when($request->string('search')->toString(), function ($query, string $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('id', $search);
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('role'), fn ($query) => $query->role($request->string('role')->toString()))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));
    }

    public function create(array $data, User $actor, Request $request): User
    {
        $user = User::query()->create([
            'name' => $data['name'],
            'username' => $data['username'] ?? null,
            'email' => $data['email'],
            'password' => $data['password'],
            'locale' => $data['locale'] ?? 'my',
            'status' => AccountStatus::Active,
            'phone' => $data['phone'] ?? null,
        ]);

        $user->assignRole($data['role'] ?? 'user');

        $this->auditLogs->record($actor, 'admin.user.created', $user, [
            'email' => $user->email,
            'role' => $data['role'] ?? 'user',
        ], $request);

        return $user->load('roles', 'permissions');
    }

    public function update(User $user, array $data, User $actor, Request $request): User
    {
        $user->fill(collect($data)->only([
            'name',
            'username',
            'email',
            'phone',
            'locale',
        ])->all());

        if (! empty($data['password'])) {
            $user->password = $data['password'];
            $user->tokens()->delete();
        }

        $user->save();

        if (! empty($data['role']) && $actor->isSuperAdmin()) {
            $user->syncRoles([$data['role']]);
        }

        $this->auditLogs->record($actor, 'admin.user.updated', $user, [
            'fields' => array_keys($data),
        ], $request);

        return $user->fresh()->load('roles', 'permissions');
    }

    public function suspend(User $user, User $actor, Request $request): User
    {
        $user->forceFill([
            'status' => AccountStatus::Suspended,
            'suspended_at' => now(),
        ])->save();

        $user->tokens()->delete();

        $this->auditLogs->record($actor, 'admin.user.suspended', $user, [], $request);

        return $user->fresh()->load('roles', 'permissions');
    }

    public function activate(User $user, User $actor, Request $request): User
    {
        $user->forceFill([
            'status' => AccountStatus::Active,
            'suspended_at' => null,
        ])->save();

        $this->auditLogs->record($actor, 'admin.user.activated', $user, [], $request);

        return $user->fresh()->load('roles', 'permissions');
    }

    public function resetPassword(User $user, ?string $password, User $actor, Request $request): array
    {
        $plain = $password ?: Str::password(12);

        $user->forceFill([
            'password' => $plain,
        ])->save();

        $user->tokens()->delete();

        $this->auditLogs->record($actor, 'admin.user.password_reset', $user, [], $request);

        return [
            'user' => $user->fresh()->load('roles', 'permissions'),
            'temporary_password' => $password ? null : $plain,
        ];
    }

    public function softDelete(User $user, User $actor, Request $request): void
    {
        $user->tokens()->delete();
        $user->delete();

        $this->auditLogs->record($actor, 'admin.user.deleted', $user, [], $request);
    }

    public function restore(User $user, User $actor, Request $request): User
    {
        $user->restore();

        $this->auditLogs->record($actor, 'admin.user.restored', $user, [], $request);

        return $user->fresh()->load('roles', 'permissions');
    }
}
