<?php

namespace App\Http\Controllers\Api\V1\Webhook;

use App\Http\Controllers\Controller;
use App\Services\Streaming\BunnyWebhookService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BunnyStreamWebhookController extends Controller
{
    public function __construct(
        private readonly BunnyWebhookService $webhooks,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = $request->header('X-Bunny-Webhook-Secret')
            ?? $request->query('secret');

        $event = $this->webhooks->handle(
            $request->all(),
            is_string($secret) ? $secret : null,
        );

        return ApiResponse::data([
            'event_id' => $event->event_id,
            'status' => $event->status,
            'processed_at' => $event->processed_at,
        ]);
    }
}
