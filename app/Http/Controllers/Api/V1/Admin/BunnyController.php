<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\VideoProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\EpisodeResource;
use App\Jobs\SyncBunnyVideoStatus;
use App\Models\Episode;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BunnyController extends Controller
{
    public function videos(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('bunny.manage') || $request->user()?->can('episodes.view'),
            403,
        );

        $query = Episode::query()
            ->with('series')
            ->whereNotNull('bunny_video_id')
            ->orderByDesc('updated_at');

        if ($request->filled('status')) {
            $query->where('video_processing_status', $request->string('status')->toString());
        }

        $paginator = $query->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::data(
            EpisodeResource::collection($paginator->items()),
            200,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function sync(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('bunny.manage') || $request->user()?->can('episodes.manage'),
            403,
        );

        $count = 0;

        Episode::query()
            ->whereNotNull('bunny_video_id')
            ->whereNotIn('video_processing_status', [
                VideoProcessingStatus::Ready->value,
                VideoProcessingStatus::Failed->value,
            ])
            ->orderBy('id')
            ->chunkById(100, function ($episodes) use (&$count) {
                foreach ($episodes as $episode) {
                    SyncBunnyVideoStatus::dispatch($episode->id);
                    $count++;
                }
            });

        return ApiResponse::data(['queued' => $count]);
    }
}
