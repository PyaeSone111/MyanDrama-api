<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('audit.view'), 403);

        $paginator = AuditLog::query()
            ->with('actor:id,uuid,name,email')
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', '%'.$request->string('action')->toString().'%'))
            ->latest('id')
            ->paginate((int) $request->integer('per_page', 20));

        $rows = collect($paginator->items())->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'uuid' => $log->uuid,
            'action' => $log->action,
            'actor' => $log->actor ? [
                'uuid' => $log->actor->uuid,
                'name' => $log->actor->name,
                'email' => $log->actor->email,
            ] : null,
            'actor_role' => $log->actor_role,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'properties' => $log->properties,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at,
        ]);

        return ApiResponse::data(
            $rows,
            200,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }
}
