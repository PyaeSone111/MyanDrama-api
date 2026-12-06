<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Services\Streaming\PlaybackAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaybackController extends Controller
{
    public function __construct(
        private readonly PlaybackAuthorizationService $playback,
    ) {}

    public function authorizePlayback(Request $request, Episode $episode): JsonResponse
    {
        $episode->loadMissing('series');

        return $this->playback->authorize($request->user('sanctum'), $episode);
    }
}
