<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Admin\UserAdminService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(
        private readonly UserAdminService $users,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $paginator = $this->users->paginate($request);

        return ApiResponse::data(
            UserResource::collection($paginator->items()),
            200,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->users->create($request->validated(), $request->user(), $request);

        return ApiResponse::data(new UserResource($user), 201);
    }

    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return ApiResponse::data(new UserResource($user->load(['roles', 'permissions'])));
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $updated = $this->users->update($user, $request->validated(), $request->user(), $request);

        return ApiResponse::data(new UserResource($updated));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $this->users->softDelete($user, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }

    public function restore(Request $request, string $uuid): JsonResponse
    {
        $user = User::withTrashed()->where('uuid', $uuid)->firstOrFail();
        $this->authorize('restore', $user);

        $restored = $this->users->restore($user, $request->user(), $request);

        return ApiResponse::data(new UserResource($restored));
    }

    public function suspend(Request $request, User $user): JsonResponse
    {
        $this->authorize('suspend', $user);

        $suspended = $this->users->suspend($user, $request->user(), $request);

        return ApiResponse::data(new UserResource($suspended));
    }

    public function activate(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $activated = $this->users->activate($user, $request->user(), $request);

        return ApiResponse::data(new UserResource($activated));
    }

    public function resetPassword(ResetUserPasswordRequest $request, User $user): JsonResponse
    {
        $result = $this->users->resetPassword(
            $user,
            $request->validated('password'),
            $request->user(),
            $request,
        );

        return ApiResponse::data([
            'user' => new UserResource($result['user']),
            'temporary_password' => $result['temporary_password'],
        ]);
    }
}
