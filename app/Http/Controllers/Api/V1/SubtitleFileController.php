<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PublicationStatus;
use App\Http\Controllers\Controller;
use App\Models\EpisodeSubtitle;
use App\Support\SubtitleConverter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class SubtitleFileController extends Controller
{
    public function show(EpisodeSubtitle $subtitle): Response
    {
        $subtitle->loadMissing('episode.series');
        $episode = $subtitle->episode;

        if (
            ! $episode
            || $episode->publication_status !== PublicationStatus::Published
            || ! $episode->series
            || $episode->series->publication_status !== PublicationStatus::Published
        ) {
            throw new NotFoundHttpException();
        }

        if (! $subtitle->file_path || str_starts_with($subtitle->file_path, 'http')) {
            throw new NotFoundHttpException();
        }

        if (! Storage::disk('public')->exists($subtitle->file_path)) {
            throw new NotFoundHttpException();
        }

        $raw = Storage::disk('public')->get($subtitle->file_path) ?? '';
        $body = $subtitle->format === 'vtt' || str_ends_with($subtitle->file_path, '.vtt')
            ? (str_starts_with(ltrim($raw), 'WEBVTT') ? $raw : SubtitleConverter::srtToVtt($raw))
            : SubtitleConverter::srtToVtt($raw);

        return response($body, 200, [
            'Content-Type' => 'text/vtt; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
