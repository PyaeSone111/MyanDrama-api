<?php

namespace Tests\Unit;

use App\Services\Streaming\BunnyStreamService;
use Tests\TestCase;

class BunnyStreamPlaybackTokenTest extends TestCase
{
    public function test_hls_playback_uses_directory_path_token(): void
    {
        config([
            'services.bunny_stream.library_id' => '12345',
            'services.bunny_stream.api_key' => 'test-api-key',
            'services.bunny_stream.cdn_hostname' => 'vz-demo.b-cdn.net',
            'services.bunny_stream.cdn_token_key' => 'cdn-secret',
            'services.bunny_stream.embed_token_key' => 'embed-secret',
            'services.bunny_stream.playback_ttl' => 300,
        ]);

        $service = app(BunnyStreamService::class);
        $session = $service->createPlaybackSession('video-guid-1', 300);

        $this->assertStringContainsString('bcdn_token=', $session['hls_url']);
        $this->assertStringContainsString('token_path=', $session['hls_url']);
        $this->assertStringContainsString('/video-guid-1/playlist.m3u8', $session['hls_url']);
        $this->assertStringNotContainsString('?token=', $session['hls_url']);
        $this->assertStringStartsWith('https://vz-demo.b-cdn.net/bcdn_token=', $session['hls_url']);
    }

    public function test_directory_token_signature_is_stable(): void
    {
        $service = app(BunnyStreamService::class);
        $signed = $service->signDirectoryUrl(
            'https://vz-demo.b-cdn.net/abc/playlist.m3u8',
            'cdn-secret',
            1700000000,
            '/abc/',
        );

        $parameterData = 'token_path=/abc/';
        $hashable = 'cdn-secret'.'/abc/'.'1700000000'.$parameterData;
        $expectedToken = strtr(base64_encode(hash('sha256', $hashable, true)), [
            '+' => '-',
            '/' => '_',
            '=' => '',
        ]);

        $this->assertSame(
            'https://vz-demo.b-cdn.net/bcdn_token='.$expectedToken.'&token_path=%2Fabc%2F&expires=1700000000/abc/playlist.m3u8',
            $signed,
        );
    }
}
