<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use App\Services\Content\TagService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function __construct(private readonly TagService $tags) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('series.view'), 403);

        return ApiResponse::data(TagResource::collection(Tag::query()->orderBy('name')->get()));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80', 'unique:tags,slug'],
        ]);

        return ApiResponse::data(new TagResource(
            $this->tags->create($data, $request->user(), $request)
        ), 201);
    }

    public function update(Request $request, Tag $tag): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'slug' => ['sometimes', 'string', 'max:80', 'unique:tags,slug,'.$tag->id],
        ]);

        return ApiResponse::data(new TagResource(
            $this->tags->update($tag, $data, $request->user(), $request)
        ));
    }

    public function destroy(Request $request, Tag $tag): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);
        $this->tags->delete($tag, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }
}
