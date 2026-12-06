<?php

namespace App\Services\Streaming\Contracts;

interface StreamingProvider
{
    public function configured(): bool;

    /**
     * @return array{video_id: string, library_id: string, title: string, raw: array<string, mixed>}
     */
    public function createVideo(string $title, array $options = []): array;

    /**
     * @return array{video_id: string, status: int, length: int, encode_progress: int, thumbnail_url: ?string, title: ?string, raw: array<string, mixed>}
     */
    public function getVideo(string $videoId): array;

    /**
     * @return array{video_id: string, library_id: string, endpoint: string, authorization_signature: string, authorization_expire: int, headers: array<string, string>}
     */
    public function createResumableUpload(string $videoId, int $ttlSeconds = 86400): array;

    /**
     * @return array{hls_url: string, embed_url: string, expires_at: string, expires_at_unix: int}
     */
    public function createPlaybackSession(string $videoId, int $ttlSeconds, ?int $maxExpiresAtUnix = null): array;

    public function deleteVideo(string $videoId): void;

    /**
     * @return list<array{srclang: string, label: string, src: ?string}>
     */
    public function listCaptions(string $videoId): array;

    /**
     * Upload/replace a caption track. Returns provider track id (usually srclang).
     */
    public function uploadCaption(
        string $videoId,
        string $srclang,
        string $label,
        string $content,
    ): ?string;

    public function mapProviderStatus(int $providerStatus): string;
}
