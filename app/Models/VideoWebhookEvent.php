<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class VideoWebhookEvent extends Model
{
    use HasUuid;

    protected $fillable = [
        'uuid', 'provider', 'event_id', 'event_type', 'bunny_video_id', 'payload', 'status', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
