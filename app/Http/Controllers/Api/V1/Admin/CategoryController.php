<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Content\CategoryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('categories.manage') || $request->user()?->can('series.view'), 403);

        return ApiResponse::data(CategoryResource::collection(
            Category::query()->orderBy('display_order')->get()
        ));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('categories.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_my' => ['nullable', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:120', 'unique:categories,slug'],
            'description' => ['nullable', 'string'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::data(new CategoryResource(
            $this->categories->create($data, $request->user(), $request)
        ), 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        abort_unless($request->user()?->can('categories.manage'), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'name_my' => ['sometimes', 'nullable', 'string', 'max:120'],
            'slug' => ['sometimes', 'string', 'max:120', 'unique:categories,slug,'.$category->id],
            'description' => ['sometimes', 'nullable', 'string'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::data(new CategoryResource(
            $this->categories->update($category, $data, $request->user(), $request)
        ));
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        abort_unless($request->user()?->can('categories.manage'), 403);
        $this->categories->delete($category, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }

    public function restore(Request $request, string $uuid): JsonResponse
    {
        abort_unless($request->user()?->can('categories.manage'), 403);
        $category = Category::withTrashed()->where('uuid', $uuid)->firstOrFail();

        return ApiResponse::data(new CategoryResource(
            $this->categories->restore($category, $request->user(), $request)
        ));
    }

    public function reorder(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('categories.manage'), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['string'],
        ]);

        $this->categories->reorder($data['ids'], $request->user(), $request);

        return ApiResponse::data(['reordered' => true]);
    }
}
