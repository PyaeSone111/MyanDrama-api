<?php

namespace App\Support;

class SubtitleConverter
{
    public static function srtToVtt(string $srt): string
    {
        $normalized = preg_replace("/\r\n|\r|\n/", "\n", $srt) ?? $srt;
        $normalized = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $normalized) ?? $normalized;
        $normalized = ltrim($normalized);

        if (str_starts_with($normalized, 'WEBVTT')) {
            return $normalized;
        }

        return "WEBVTT\n\n".$normalized;
    }
}
