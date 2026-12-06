<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AppNotification extends Model
{
    use HasUuid, SoftDeletes;

    protected $table = 'notifications';

    protected $fillable = [
        'uuid', 'user_id', 'audience', 'type', 'title', 'body', 'data',
        'scheduled_for', 'sent_at', 'read_at', 'dedupe_key',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'scheduled_for' => 'datetime',
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
