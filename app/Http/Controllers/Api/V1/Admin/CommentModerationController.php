<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Services\Engagement\CommentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentModerationController extends Controller
{
    public function __construct(
        private readonly CommentService $comments,
    ) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('comments.moderate'), 403);

        $paginator = $this->comments->adminPaginate($request);

        return ApiResponse::data(
            CommentResource::collection($paginator->items()),
            200,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function approve(Request $request, Comment $comment): JsonResponse
    {
        abort_unless($request->user()?->can('comments.moderate'), 403);

        return ApiResponse::data(new CommentResource(
            $this->comments->approve($comment, $request->user(), $request)
        ));
    }

    public function hide(Request $request, Comment $comment): JsonResponse
    {
        abort_unless($request->user()?->can('comments.moderate'), 403);

        return ApiResponse::data(new CommentResource(
            $this->comments->hide($comment, $request->user(), $request)
        ));
    }

    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        abort_unless($request->user()?->can('comments.moderate'), 403);
        $this->comments->delete($request->user(), $comment, $request);

        return ApiResponse::data(['deleted' => true]);
    }
}
