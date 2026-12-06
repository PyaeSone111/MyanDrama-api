<?php

namespace App\Services\Streaming;

use App\Enums\VideoProcessingStatus;
use App\Models\Episode;
use App\Models\VideoUpload;
use App\Services\AuditLogService;
use App\Services\Streaming\Contracts\StreamingProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VideoUploadService
{
    public function __construct(
        private readonly StreamingProvider $provider,
        private readonly AuditLogService $auditLogs,
    ) {}

    /**
     * @return array{episode: Episode, upload: VideoUpload, credentials: array<string, mixed>}
     */
    public function beginUpload(Episode $episode, array $data, $actor, Request $request): array
    {
        if (! $this->provider->configured()) {
            throw ValidationException::withMessages([
                'bunny' => ['Bunny Stream is not configured.'],
            ]);
        }

        return DB::transaction(function () use ($episode, $data, $actor, $request) {
            $title = $data['title']
                ?? sprintf('%s - EP%02d', $episode->series?->title ?? 'Episode', $episode->episode_number);

            $created = $this->provider->createVideo($title);
            $credentials = $this->provider->createResumableUpload($created['video_id']);

            $episode->forceFill([
                'bunny_video_id' => $created['video_id'],
                'bunny_library_id' => $created['library_id'],
                'video_processing_status' => VideoProcessingStatus::Uploading,
                'updated_by' => $actor->id,
            ])->save();

            $upload = VideoUpload::query()->create([
                'episode_id' => $episode->id,
                'uploaded_by' => $actor->id,
                'original_filename' => $data['original_filename'] ?? null,
                'bunny_video_id' => $created['video_id'],
                'bunny_library_id' => $created['library_id'],
                'status' => VideoProcessingStatus::Uploading,
                'progress_percent' => 0,
            ]);

            $this->auditLogs->record($actor, 'video.upload_started', $episode, [
                'bunny_video_id' => $created['video_id'],
            ], $request);

            return [
                'episode' => $episode->fresh()->load('series'),
                'upload' => $upload,
                'credentials' => [
                    ...$credentials,
                    // Never include API keys.
                    'upload_uuid' => $upload->uuid,
                ],
            ];
        });
    }

    /**
     * @return array{episode: Episode, upload: ?VideoUpload, credentials: array<string, mixed>}
     */
    public function resignUpload(Episode $episode, $actor, Request $request): array
    {
        if (! $episode->bunny_video_id) {
            throw ValidationException::withMessages([
                'episode' => ['Episode has no Bunny video to resume.'],
            ]);
        }

        $credentials = $this->provider->createResumableUpload($episode->bunny_video_id);
        $upload = VideoUpload::query()
            ->where('episode_id', $episode->id)
            ->where('bunny_video_id', $episode->bunny_video_id)
            ->latest('id')
            ->first();

        $this->auditLogs->record($actor, 'video.upload_resigned', $episode, [
            'bunny_video_id' => $episode->bunny_video_id,
        ], $request);

        return [
            'episode' => $episode,
            'upload' => $upload,
            'credentials' => [
                ...$credentials,
                'upload_uuid' => $upload?->uuid,
            ],
        ];
    }

    public function importExisting(Episode $episode, string $videoId, $actor, Request $request): Episode
    {
        $details = $this->provider->getVideo($videoId);
        $status = $this->provider->mapProviderStatus($details['status']);

        $episode->forceFill([
            'bunny_video_id' => $details['video_id'],
            'bunny_library_id' => (string) config('services.bunny_stream.library_id'),
            'duration_seconds' => $details['length'] ?: $episode->duration_seconds,
            'video_processing_status' => $status,
            'updated_by' => $actor->id,
        ])->save();

        VideoUpload::query()->updateOrCreate(
            [
                'episode_id' => $episode->id,
                'bunny_video_id' => $details['video_id'],
            ],
            [
                'uploaded_by' => $actor->id,
                'bunny_library_id' => (string) config('services.bunny_stream.library_id'),
                'status' => $status,
                'progress_percent' => $details['encode_progress'],
                'completed_at' => $status === VideoProcessingStatus::Ready->value ? now() : null,
            ],
        );

        $this->auditLogs->record($actor, 'video.imported', $episode, [
            'bunny_video_id' => $details['video_id'],
            'status' => $status,
        ], $request);

        return $episode->fresh()->load('series');
    }

    public function syncEpisode(Episode $episode): Episode
    {
        if (! $episode->bunny_video_id) {
            return $episode;
        }

        $details = $this->provider->getVideo($episode->bunny_video_id);
        $status = $this->provider->mapProviderStatus($details['status']);

        $episode->forceFill([
            'video_processing_status' => $status,
            'duration_seconds' => $details['length'] ?: $episode->duration_seconds,
        ])->save();

        VideoUpload::query()
            ->where('episode_id', $episode->id)
            ->where('bunny_video_id', $episode->bunny_video_id)
            ->update([
                'status' => $status,
                'progress_percent' => $details['encode_progress'],
                'completed_at' => $status === VideoProcessingStatus::Ready->value ? now() : null,
                'error_message' => $status === VideoProcessingStatus::Failed->value
                    ? 'Provider reported encoding failure'
                    : null,
            ]);

        return $episode->fresh();
    }
}
