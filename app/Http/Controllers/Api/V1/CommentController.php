<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Episode;
use App\Models\Series;
use App\Services\Engagement\CommentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function __construct(
        private readonly CommentService $comments,
    ) {}

    public function seriesIndex(Series $series): JsonResponse
    {
        return ApiResponse::data(CommentResource::collection(
            $this->comments->listFor($series)
        ));
    }

    public function seriesStore(Request $request, Series $series): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable'],
        ]);

        return ApiResponse::data(new CommentResource(
            $this->comments->create($request->user(), $series, $data, $request)
        ), 201);
    }

    public function episodeIndex(Episode $episode): JsonResponse
    {
        return ApiResponse::data(CommentResource::collection(
            $this->comments->listFor($episode)
        ));
    }

    public function episodeStore(Request $request, Episode $episode): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable'],
        ]);

        return ApiResponse::data(new CommentResource(
            $this->comments->create($request->user(), $episode, $data, $request)
        ), 201);
    }

    public function update(Request $request, Comment $comment): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        return ApiResponse::data(new CommentResource(
            $this->comments->update($request->user(), $comment, $data, $request)
        ));
    }

    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        $this->comments->delete($request->user(), $comment, $request);

        return ApiResponse::data(['deleted' => true]);
    }

    public function like(Request $request, Comment $comment): JsonResponse
    {
        return ApiResponse::data($this->comments->like($request->user(), $comment));
    }

    public function unlike(Request $request, Comment $comment): JsonResponse
    {
        return ApiResponse::data($this->comments->unlike($request->user(), $comment));
    }

    public function report(Request $request, Comment $comment): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:120'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        $report = $this->comments->report($request->user(), $comment, $data, $request);

        return ApiResponse::data([
            'reported' => true,
            'status' => $report->status,
        ], 201);
    }
}
