<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        abort_unless(auth()->user()?->can('roles.view'), 403);

        $roles = Role::query()->with('permissions')->orderBy('name')->get()->map(fn (Role $role) => [
            'id' => $role->id,
            'name' => $role->name,
            'permissions' => $role->permissions->pluck('name')->values(),
        ]);

        return ApiResponse::data($roles);
    }

    public function permissions(): JsonResponse
    {
        abort_unless(auth()->user()?->can('roles.view'), 403);

        return ApiResponse::data(
            Permission::query()->orderBy('name')->pluck('name')->values()
        );
    }
}
