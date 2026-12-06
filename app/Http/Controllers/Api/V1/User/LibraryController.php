<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Resources\EpisodeResource;
use App\Http\Resources\NotificationResource;
use App\Http\Resources\SeriesResource;
use App\Http\Resources\WatchHistoryResource;
use App\Models\AppNotification;
use App\Models\Episode;
use App\Models\Series;
use App\Services\Engagement\InteractionService;
use App\Services\Engagement\NotificationService;
use App\Services\Engagement\WatchHistoryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryController extends Controller
{
    public function __construct(
        private readonly InteractionService $interactions,
        private readonly WatchHistoryService $history,
        private readonly NotificationService $notifications,
    ) {}

    public function favourites(Request $request): JsonResponse
    {
        return $this->mapTargets($this->interactions->listFavourites($request->user()));
    }

    public function saved(Request $request): JsonResponse
    {
        return $this->mapTargets($this->interactions->listSaved($request->user()));
    }

    public function likes(Request $request): JsonResponse
    {
        return $this->mapTargets($this->interactions->listLikes($request->user()));
    }

    public function watchHistory(Request $request): JsonResponse
    {
        return ApiResponse::data(WatchHistoryResource::collection(
            $this->history->history($request->user())
        ));
    }

    public function clearWatchHistory(Request $request): JsonResponse
    {
        $count = $this->history->clearAll($request->user());

        return ApiResponse::data(['deleted' => $count]);
    }

    public function deleteWatchHistoryItem(Request $request, int $id): JsonResponse
    {
        $this->history->deleteOne($request->user(), $id);

        return ApiResponse::data(['deleted' => true]);
    }

    public function continueWatching(Request $request): JsonResponse
    {
        return ApiResponse::data(WatchHistoryResource::collection(
            $this->history->continueWatching($request->user())
        ));
    }

    public function notifications(Request $request): JsonResponse
    {
        $paginator = $this->notifications->paginate(
            $request->user(),
            (int) $request->integer('per_page', 20),
        );

        return ApiResponse::data(
            NotificationResource::collection($paginator->items()),
            200,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function markNotificationRead(Request $request, AppNotification $notification): JsonResponse
    {
        return ApiResponse::data(new NotificationResource(
            $this->notifications->markRead($request->user(), $notification)
        ));
    }

    /**
     * @param  list<\Illuminate\Database\Eloquent\Model|null>  $items
     */
    private function mapTargets(array $items): JsonResponse
    {
        $mapped = collect($items)->map(function ($item) {
            if ($item instanceof Series) {
                return (new SeriesResource($item))->resolve();
            }
            if ($item instanceof Episode) {
                return (new EpisodeResource($item->loadMissing('series')))->resolve();
            }

            return null;
        })->filter()->values();

        return ApiResponse::data($mapped);
    }
}
