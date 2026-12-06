<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WatchHistory extends Model
{
    protected $fillable = [
        'user_id', 'series_id', 'episode_id', 'position_seconds', 'duration_seconds',
        'completion_percentage', 'is_completed', 'first_watched_at', 'last_watched_at', 'progress_version',
    ];

    protected function casts(): array
    {
        return [
            'is_completed' => 'boolean',
            'completion_percentage' => 'decimal:2',
            'first_watched_at' => 'datetime',
            'last_watched_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }
}
