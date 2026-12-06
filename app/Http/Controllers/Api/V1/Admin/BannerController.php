<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BannerResource;
use App\Models\Banner;
use App\Services\Content\BannerService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BannerController extends Controller
{
    public function __construct(private readonly BannerService $banners) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('banners.manage') || $request->user()?->can('series.view'), 403);

        return ApiResponse::data(BannerResource::collection(
            Banner::query()->with('series')->orderBy('display_order')->get()
        ));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('banners.manage'), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'image_path' => ['required', 'string', 'max:255'],
            'mobile_image_path' => ['nullable', 'string', 'max:255'],
            'series_id' => ['nullable', 'integer', 'exists:series,id'],
            'destination_type' => ['nullable', 'string', 'max:32'],
            'destination_url' => ['nullable', 'url'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::data(new BannerResource(
            $this->banners->create($data, $request->user(), $request)
        ), 201);
    }

    public function update(Request $request, Banner $banner): JsonResponse
    {
        abort_unless($request->user()?->can('banners.manage'), 403);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'image_path' => ['sometimes', 'string', 'max:255'],
            'mobile_image_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'series_id' => ['sometimes', 'nullable', 'integer', 'exists:series,id'],
            'destination_type' => ['sometimes', 'string', 'max:32'],
            'destination_url' => ['sometimes', 'nullable', 'url'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::data(new BannerResource(
            $this->banners->update($banner, $data, $request->user(), $request)
        ));
    }

    public function destroy(Request $request, Banner $banner): JsonResponse
    {
        abort_unless($request->user()?->can('banners.manage'), 403);
        $this->banners->delete($banner, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }
}
