<?php

namespace App\Services\Streaming;

use App\Enums\VideoProcessingStatus;
use App\Services\Streaming\Contracts\StreamingProvider;
use Illuminate\Support\Str;

class FakeStreamingProvider implements StreamingProvider
{
    /** @var array<string, array<string, mixed>> */
    private array $videos = [];

    /** @var list<string> */
    public array $deletedVideoIds = [];

    public function configured(): bool
    {
        return true;
    }

    public function createVideo(string $title, array $options = []): array
    {
        $videoId = (string) Str::uuid();

        $this->videos[$videoId] = [
            'title' => $title,
            'status' => 0,
            'length' => 0,
            'encode_progress' => 0,
        ];

        return [
            'video_id' => $videoId,
            'library_id' => 'fake-library',
            'title' => $title,
            'raw' => $this->videos[$videoId],
        ];
    }

    public function getVideo(string $videoId): array
    {
        $video = $this->videos[$videoId] ?? [
            'title' => 'Imported',
            'status' => 4,
            'length' => 120,
            'encode_progress' => 100,
        ];

        return [
            'video_id' => $videoId,
            'status' => (int) $video['status'],
            'length' => (int) $video['length'],
            'encode_progress' => (int) $video['encode_progress'],
            'thumbnail_url' => null,
            'title' => $video['title'] ?? null,
            'raw' => $video,
        ];
    }

    public function createResumableUpload(string $videoId, int $ttlSeconds = 86400): array
    {
        $expire = time() + $ttlSeconds;

        return [
            'video_id' => $videoId,
            'library_id' => 'fake-library',
            'endpoint' => 'https://video.bunnycdn.com/tusupload',
            'authorization_signature' => hash('sha256', 'fake'.$videoId.$expire),
            'authorization_expire' => $expire,
            'headers' => [
                'AuthorizationSignature' => hash('sha256', 'fake'.$videoId.$expire),
                'AuthorizationExpire' => (string) $expire,
                'VideoId' => $videoId,
                'LibraryId' => 'fake-library',
            ],
        ];
    }

    public function createPlaybackSession(string $videoId, int $ttlSeconds, ?int $maxExpiresAtUnix = null): array
    {
        $expires = time() + $ttlSeconds;
        if ($maxExpiresAtUnix !== null) {
            $expires = min($expires, $maxExpiresAtUnix);
        }

        return [
            'hls_url' => 'https://cdn.example.test/'.$videoId.'/playlist.m3u8?expires='.$expires,
            'embed_url' => 'https://iframe.mediadelivery.net/embed/fake-library/'.$videoId.'?expires='.$expires,
            'expires_at' => now()->setTimestamp($expires)->toIso8601String(),
            'expires_at_unix' => $expires,
        ];
    }

    public function deleteVideo(string $videoId): void
    {
        $this->deletedVideoIds[] = $videoId;
        unset($this->videos[$videoId]);
    }

    public function seedVideo(string $videoId, array $attributes = []): void
    {
        $this->videos[$videoId] = array_merge([
            'title' => 'Seeded',
            'status' => 4,
            'length' => 120,
            'encode_progress' => 100,
        ], $attributes);
    }

    public function listCaptions(string $videoId): array
    {
        return [
            ['srclang' => 'my', 'label' => 'Burmese', 'src' => null],
        ];
    }

    public function uploadCaption(
        string $videoId,
        string $srclang,
        string $label,
        string $content,
    ): ?string {
        return $srclang;
    }

    public function mapProviderStatus(int $providerStatus): string
    {
        return match ($providerStatus) {
            4 => VideoProcessingStatus::Ready->value,
            5, 6 => VideoProcessingStatus::Failed->value,
            1 => VideoProcessingStatus::Uploaded->value,
            0 => VideoProcessingStatus::Pending->value,
            default => VideoProcessingStatus::Processing->value,
        };
    }

    public function markReady(string $videoId, int $length = 120): void
    {
        $this->videos[$videoId] = [
            'title' => $this->videos[$videoId]['title'] ?? 'Video',
            'status' => 4,
            'length' => $length,
            'encode_progress' => 100,
        ];
    }
}
