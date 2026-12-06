<?php

namespace App\Services\Streaming;

use App\Enums\VideoProcessingStatus;
use App\Services\Streaming\Contracts\StreamingProvider;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BunnyStreamService implements StreamingProvider
{
    public function configured(): bool
    {
        return filled(config('services.bunny_stream.library_id'))
            && filled(config('services.bunny_stream.api_key'))
            && filled(config('services.bunny_stream.cdn_hostname'));
    }

    public function createVideo(string $title, array $options = []): array
    {
        $this->assertConfigured();

        $response = $this->client()->post(
            $this->libraryUrl('/videos'),
            array_filter([
                'title' => $title,
                'collectionId' => $options['collection_id'] ?? null,
            ], fn ($value) => $value !== null),
        );

        if (! $response->successful()) {
            throw new RuntimeException('Bunny create video failed: '.$response->body());
        }

        $payload = $response->json();

        return [
            'video_id' => (string) ($payload['guid'] ?? ''),
            'library_id' => (string) config('services.bunny_stream.library_id'),
            'title' => $title,
            'raw' => is_array($payload) ? $payload : [],
        ];
    }

    public function getVideo(string $videoId): array
    {
        $this->assertConfigured();

        $response = $this->client()->get($this->libraryUrl('/videos/'.$videoId));

        if (! $response->successful()) {
            throw new RuntimeException('Bunny get video failed: '.$response->body());
        }

        $payload = $response->json();

        return [
            'video_id' => (string) ($payload['guid'] ?? $videoId),
            'status' => (int) ($payload['status'] ?? 0),
            'length' => (int) ($payload['length'] ?? 0),
            'encode_progress' => (int) ($payload['encodeProgress'] ?? 0),
            'thumbnail_url' => $payload['thumbnailFileName'] ?? null,
            'title' => $payload['title'] ?? null,
            'raw' => is_array($payload) ? $payload : [],
        ];
    }

    public function createResumableUpload(string $videoId, int $ttlSeconds = 86400): array
    {
        $this->assertConfigured();

        $libraryId = (string) config('services.bunny_stream.library_id');
        $apiKey = (string) config('services.bunny_stream.api_key');
        $expire = time() + max($ttlSeconds, 3600);
        $signature = hash('sha256', $libraryId.$apiKey.$expire.$videoId);

        return [
            'video_id' => $videoId,
            'library_id' => $libraryId,
            'endpoint' => 'https://video.bunnycdn.com/tusupload',
            'authorization_signature' => $signature,
            'authorization_expire' => $expire,
            'headers' => [
                'AuthorizationSignature' => $signature,
                'AuthorizationExpire' => (string) $expire,
                'VideoId' => $videoId,
                'LibraryId' => $libraryId,
            ],
        ];
    }

    public function createPlaybackSession(string $videoId, int $ttlSeconds, ?int $maxExpiresAtUnix = null): array
    {
        $this->assertConfigured();

        $ttl = max(30, $ttlSeconds);
        $expires = time() + $ttl;

        if ($maxExpiresAtUnix !== null) {
            $expires = min($expires, $maxExpiresAtUnix);
        }

        if ($expires <= time()) {
            throw new RuntimeException('Playback authorization cannot outlive subscription expiration.');
        }

        $libraryId = (string) config('services.bunny_stream.library_id');
        $cdnHostname = rtrim((string) config('services.bunny_stream.cdn_hostname'), '/');
        $cdnHostname = preg_replace('#^https?://#', '', $cdnHostname) ?: $cdnHostname;

        $directoryPath = '/'.$videoId.'/';
        $playlistPath = $directoryPath.'playlist.m3u8';
        $hlsUrl = 'https://'.$cdnHostname.$playlistPath;
        $cdnTokenKey = (string) config('services.bunny_stream.cdn_token_key');

        if ($cdnTokenKey !== '') {
            // Path-based directory token so HLS child playlists (.m3u8) and .ts segments inherit auth.
            $hlsUrl = $this->signDirectoryUrl(
                'https://'.$cdnHostname.$playlistPath,
                $cdnTokenKey,
                $expires,
                $directoryPath,
            );
        }

        $embedUrl = "https://iframe.mediadelivery.net/embed/{$libraryId}/{$videoId}";
        $embedTokenKey = (string) (
            config('services.bunny_stream.embed_token_key')
            ?: config('services.bunny_stream.cdn_token_key')
        );

        if ($embedTokenKey !== '') {
            $embedToken = hash('sha256', $embedTokenKey.$videoId.$expires);
            $embedUrl .= '?token='.$embedToken.'&expires='.$expires;
        }

        return [
            'hls_url' => $hlsUrl,
            'embed_url' => $embedUrl,
            'expires_at' => now()->setTimestamp($expires)->toIso8601String(),
            'expires_at_unix' => $expires,
        ];
    }

    public function deleteVideo(string $videoId): void
    {
        $this->assertConfigured();

        $response = $this->client()->delete($this->libraryUrl('/videos/'.$videoId));

        if (! $response->successful()) {
            throw new RuntimeException('Bunny delete video failed: '.$response->body());
        }
    }

    public function listCaptions(string $videoId): array
    {
        $this->assertConfigured();

        $response = $this->client()->get($this->libraryUrl('/videos/'.$videoId.'/captions'));

        if (! $response->successful()) {
            return [];
        }

        $items = $response->json();

        if (! is_array($items)) {
            return [];
        }

        return collect($items)->map(fn ($item) => [
            'srclang' => (string) ($item['srclang'] ?? ''),
            'label' => (string) ($item['label'] ?? ($item['srclang'] ?? '')),
            'src' => $item['src'] ?? null,
        ])->values()->all();
    }

    public function uploadCaption(
        string $videoId,
        string $srclang,
        string $label,
        string $content,
    ): ?string {
        $this->assertConfigured();

        $response = $this->client()->post(
            $this->libraryUrl('/videos/'.$videoId.'/captions/'.$srclang),
            [
                'srclang' => $srclang,
                'label' => $label,
                'captionsFile' => base64_encode($content),
            ],
        );

        if (! $response->successful()) {
            throw new RuntimeException('Bunny caption upload failed: '.$response->body());
        }

        return $srclang;
    }

    public function mapProviderStatus(int $providerStatus): string
    {
        return match ($providerStatus) {
            0 => VideoProcessingStatus::Pending->value,
            1 => VideoProcessingStatus::Uploaded->value,
            2, 3 => VideoProcessingStatus::Processing->value,
            4 => VideoProcessingStatus::Ready->value,
            5, 6 => VideoProcessingStatus::Failed->value,
            default => VideoProcessingStatus::Processing->value,
        };
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders([
            'AccessKey' => (string) config('services.bunny_stream.api_key'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->timeout(30)->retry(2, 200);
    }

    private function libraryUrl(string $path): string
    {
        $libraryId = config('services.bunny_stream.library_id');

        return 'https://video.bunnycdn.com/library/'.$libraryId.$path;
    }

    /**
     * Bunny CDN directory token (path-based) for HLS delivery.
     *
     * @see https://docs.bunny.net/docs/cdn-token-authentication
     */
    public function signDirectoryUrl(string $url, string $tokenKey, int $expires, string $directoryPath): string
    {
        $parsed = parse_url($url);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $pathname = $parsed['path'] ?? '/';

        $signaturePath = $directoryPath;
        $parameterData = 'token_path='.$signaturePath;
        $hashable = $tokenKey.$signaturePath.$expires.$parameterData;
        $token = strtr(base64_encode(hash('sha256', $hashable, true)), [
            '+' => '-',
            '/' => '_',
            '=' => '',
        ]);

        $tokenPathQuery = '&token_path='.rawurlencode($signaturePath);

        return $scheme.'://'.$host.'/bcdn_token='.$token.$tokenPathQuery.'&expires='.$expires.$pathname;
    }

    private function assertConfigured(): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('Bunny Stream is not configured.');
        }
    }
}
