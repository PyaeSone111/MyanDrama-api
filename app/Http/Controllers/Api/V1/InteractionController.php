<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\Series;
use App\Services\Engagement\InteractionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InteractionController extends Controller
{
    public function __construct(
        private readonly InteractionService $interactions,
    ) {}

    public function likeSeries(Request $request, Series $series): JsonResponse
    {
        return ApiResponse::data($this->interactions->like($request->user(), $series));
    }

    public function unlikeSeries(Request $request, Series $series): JsonResponse
    {
        return ApiResponse::data($this->interactions->unlike($request->user(), $series));
    }

    public function favouriteSeries(Request $request, Series $series): JsonResponse
    {
        return ApiResponse::data($this->interactions->favourite($request->user(), $series));
    }

    public function unfavouriteSeries(Request $request, Series $series): JsonResponse
    {
        return ApiResponse::data($this->interactions->unfavourite($request->user(), $series));
    }

    public function saveSeries(Request $request, Series $series): JsonResponse
    {
        return ApiResponse::data($this->interactions->save($request->user(), $series));
    }

    public function unsaveSeries(Request $request, Series $series): JsonResponse
    {
        return ApiResponse::data($this->interactions->unsave($request->user(), $series));
    }

    public function likeEpisode(Request $request, Episode $episode): JsonResponse
    {
        return ApiResponse::data($this->interactions->like($request->user(), $episode));
    }

    public function unlikeEpisode(Request $request, Episode $episode): JsonResponse
    {
        return ApiResponse::data($this->interactions->unlike($request->user(), $episode));
    }

    public function favouriteEpisode(Request $request, Episode $episode): JsonResponse
    {
        return ApiResponse::data($this->interactions->favourite($request->user(), $episode));
    }

    public function unfavouriteEpisode(Request $request, Episode $episode): JsonResponse
    {
        return ApiResponse::data($this->interactions->unfavourite($request->user(), $episode));
    }

    public function saveEpisode(Request $request, Episode $episode): JsonResponse
    {
        return ApiResponse::data($this->interactions->save($request->user(), $episode));
    }

    public function unsaveEpisode(Request $request, Episode $episode): JsonResponse
    {
        return ApiResponse::data($this->interactions->unsave($request->user(), $episode));
    }

    public function seriesStates(Request $request, Series $series): JsonResponse
    {
        return ApiResponse::data($this->interactions->statesFor($request->user('sanctum'), $series));
    }

    public function episodeStates(Request $request, Episode $episode): JsonResponse
    {
        return ApiResponse::data($this->interactions->statesFor($request->user('sanctum'), $episode));
    }
}
