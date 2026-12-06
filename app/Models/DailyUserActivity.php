<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyUserActivity extends Model
{
    protected $fillable = [
        'activity_date', 'user_id', 'sessions_count', 'watch_time_seconds', 'episodes_watched',
    ];

    protected function casts(): array
    {
        return ['activity_date' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
