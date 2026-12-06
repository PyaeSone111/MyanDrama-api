<?php

namespace App\Services\Streaming;

use App\Models\Episode;
use App\Models\EpisodeSubtitle;
use App\Services\AuditLogService;
use App\Services\Streaming\Contracts\StreamingProvider;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EpisodeSubtitleService
{
    public function __construct(
        private readonly StreamingProvider $provider,
        private readonly AuditLogService $auditLogs,
    ) {}

    /**
     * @return list<EpisodeSubtitle>
     */
    public function list(Episode $episode): array
    {
        return $episode->subtitles()->orderBy('language')->get()->all();
    }

    public function create(Episode $episode, array $data, $actor, Request $request): EpisodeSubtitle
    {
        return DB::transaction(function () use ($episode, $data, $actor, $request) {
            if (! empty($data['is_default'])) {
                $episode->subtitles()->update(['is_default' => false]);
            }

            $subtitle = EpisodeSubtitle::query()->create([
                'episode_id' => $episode->id,
                'language' => $data['language'],
                'label' => $data['label'],
                'format' => $data['format'] ?? 'vtt',
                'file_path' => $data['file_path'] ?? null,
                'provider_track_id' => $data['provider_track_id'] ?? null,
                'is_default' => (bool) ($data['is_default'] ?? false),
            ]);

            $this->auditLogs->record($actor, 'subtitle.created', $subtitle, [
                'episode_id' => $episode->id,
                'language' => $subtitle->language,
            ], $request);

            return $subtitle;
        });
    }

    public function upload(
        Episode $episode,
        UploadedFile $file,
        array $data,
        $actor,
        Request $request,
    ): EpisodeSubtitle {
        $language = (string) $data['language'];
        $label = $data['label']
            ?? (config('subtitles.languages.'.$language) ?: strtoupper($language));
        $isDefault = (bool) ($data['is_default'] ?? false);

        $content = file_get_contents($file->getRealPath());
        if ($content === false) {
            throw ValidationException::withMessages([
                'file' => ['Could not read subtitle file.'],
            ]);
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            $converted = @mb_convert_encoding($content, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
            $content = is_string($converted) ? $converted : $content;
        }

        return DB::transaction(function () use ($episode, $language, $label, $isDefault, $content, $actor, $request) {
            if ($isDefault) {
                $episode->subtitles()->update(['is_default' => false]);
            }

            $path = $this->storagePath($episode, $language);
            Storage::disk('public')->put($path, $content);

            $existing = EpisodeSubtitle::withTrashed()
                ->where('episode_id', $episode->id)
                ->where('language', $language)
                ->first();

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }

                if (
                    $existing->file_path
                    && $existing->file_path !== $path
                    && $this->isLocalSubtitlePath($existing->file_path)
                    && Storage::disk('public')->exists($existing->file_path)
                ) {
                    Storage::disk('public')->delete($existing->file_path);
                }

                $existing->fill([
                    'label' => $label,
                    'format' => 'srt',
                    'file_path' => $path,
                    'is_default' => $isDefault ? true : $existing->is_default,
                ])->save();

                $subtitle = $existing->fresh();
                $this->auditLogs->record($actor, 'subtitle.replaced', $subtitle, [
                    'language' => $language,
                ], $request);
            } else {
                $subtitle = EpisodeSubtitle::query()->create([
                    'episode_id' => $episode->id,
                    'language' => $language,
                    'label' => $label,
                    'format' => 'srt',
                    'file_path' => $path,
                    'is_default' => $isDefault,
                ]);

                $this->auditLogs->record($actor, 'subtitle.uploaded', $subtitle, [
                    'language' => $language,
                ], $request);
            }

            $this->maybePushToBunny($episode, $subtitle, $content);

            return $subtitle->fresh();
        });
    }

    public function getContent(EpisodeSubtitle $subtitle): string
    {
        if (! $subtitle->file_path || ! $this->isLocalSubtitlePath($subtitle->file_path)) {
            throw ValidationException::withMessages([
                'subtitle' => ['No editable local subtitle file for this track.'],
            ]);
        }

        if (! Storage::disk('public')->exists($subtitle->file_path)) {
            throw ValidationException::withMessages([
                'subtitle' => ['Subtitle file is missing from storage.'],
            ]);
        }

        return Storage::disk('public')->get($subtitle->file_path) ?? '';
    }

    public function saveContent(
        EpisodeSubtitle $subtitle,
        string $content,
        $actor,
        Request $request,
    ): EpisodeSubtitle {
        if (! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages([
                'content' => ['Subtitle content must be valid UTF-8.'],
            ]);
        }

        return DB::transaction(function () use ($subtitle, $content, $actor, $request) {
            $episode = $subtitle->episode;
            $path = $subtitle->file_path && $this->isLocalSubtitlePath($subtitle->file_path)
                ? $subtitle->file_path
                : $this->storagePath($episode, $subtitle->language);

            Storage::disk('public')->put($path, $content);

            $subtitle->forceFill([
                'file_path' => $path,
                'format' => 'srt',
            ])->save();

            $this->auditLogs->record($actor, 'subtitle.content_saved', $subtitle, [], $request);

            $this->maybePushToBunny($episode, $subtitle->fresh(), $content);

            return $subtitle->fresh();
        });
    }

    public function update(EpisodeSubtitle $subtitle, array $data, $actor, Request $request): EpisodeSubtitle
    {
        return DB::transaction(function () use ($subtitle, $data, $actor, $request) {
            if (! empty($data['is_default'])) {
                EpisodeSubtitle::query()
                    ->where('episode_id', $subtitle->episode_id)
                    ->where('id', '!=', $subtitle->id)
                    ->update(['is_default' => false]);
            }

            $subtitle->fill([
                'language' => $data['language'] ?? $subtitle->language,
                'label' => $data['label'] ?? $subtitle->label,
                'format' => $data['format'] ?? $subtitle->format,
                'file_path' => array_key_exists('file_path', $data) ? $data['file_path'] : $subtitle->file_path,
                'provider_track_id' => array_key_exists('provider_track_id', $data)
                    ? $data['provider_track_id']
                    : $subtitle->provider_track_id,
                'is_default' => array_key_exists('is_default', $data)
                    ? (bool) $data['is_default']
                    : $subtitle->is_default,
            ])->save();

            $this->auditLogs->record($actor, 'subtitle.updated', $subtitle, [], $request);

            return $subtitle->fresh();
        });
    }

    public function delete(EpisodeSubtitle $subtitle, $actor, Request $request): void
    {
        $this->auditLogs->record($actor, 'subtitle.deleted', $subtitle, [], $request);

        if ($subtitle->file_path && $this->isLocalSubtitlePath($subtitle->file_path)) {
            if (Storage::disk('public')->exists($subtitle->file_path)) {
                Storage::disk('public')->delete($subtitle->file_path);
            }
        }

        $subtitle->delete();
    }

    /**
     * @return list<EpisodeSubtitle>
     */
    public function syncFromProvider(Episode $episode, $actor, Request $request): array
    {
        if (! $episode->bunny_video_id) {
            throw ValidationException::withMessages([
                'episode' => ['Episode has no Bunny video to sync captions from.'],
            ]);
        }

        $captions = $this->provider->listCaptions($episode->bunny_video_id);

        return DB::transaction(function () use ($episode, $captions, $actor, $request) {
            $synced = [];

            foreach ($captions as $caption) {
                $language = $caption['srclang'] ?: 'und';

                $subtitle = EpisodeSubtitle::query()->updateOrCreate(
                    [
                        'episode_id' => $episode->id,
                        'language' => $language,
                    ],
                    [
                        'label' => $caption['label'] ?: $language,
                        'format' => 'vtt',
                        'file_path' => $caption['src'],
                        'provider_track_id' => $language,
                    ],
                );

                $synced[] = $subtitle;
            }

            $this->auditLogs->record($actor, 'subtitle.synced', $episode, [
                'count' => count($synced),
            ], $request);

            return $synced;
        });
    }

    private function storagePath(Episode $episode, string $language): string
    {
        return 'subtitles/'.$episode->uuid.'/'.$language.'.srt';
    }

    private function isLocalSubtitlePath(?string $path): bool
    {
        if (! $path) {
            return false;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return false;
        }

        return str_starts_with($path, 'subtitles/');
    }

    private function maybePushToBunny(Episode $episode, EpisodeSubtitle $subtitle, string $content): void
    {
        if (! config('subtitles.push_to_bunny')) {
            return;
        }

        if (! $episode->bunny_video_id || ! $this->provider->configured()) {
            return;
        }

        try {
            $trackId = $this->provider->uploadCaption(
                $episode->bunny_video_id,
                $subtitle->language,
                $subtitle->label,
                $content,
            );

            if ($trackId) {
                $subtitle->forceFill(['provider_track_id' => $trackId])->save();
            }
        } catch (\Throwable) {
            // Local file remains source of truth; Bunny push is best-effort.
        }
    }
}
