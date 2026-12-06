<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ViewEvent extends Model
{
    protected $fillable = [
        'user_id', 'series_id', 'episode_id', 'session_key', 'is_qualified', 'watched_seconds', 'viewed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_qualified' => 'boolean',
            'viewed_at' => 'datetime',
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
