<?php

namespace App\Services\Engagement;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationService
{
    public function paginate(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return AppNotification::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere(function ($inner) {
                        $inner->whereNull('user_id')->where('audience', 'all');
                    });
            })
            ->latest('id')
            ->paginate($perPage);
    }

    public function markRead(User $user, AppNotification $notification): AppNotification
    {
        if ($notification->user_id && (int) $notification->user_id !== (int) $user->id) {
            abort(403);
        }

        if (! $notification->read_at) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification->fresh();
    }
}
