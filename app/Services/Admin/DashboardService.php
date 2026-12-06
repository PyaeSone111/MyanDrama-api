<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Enums\PublicationStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use App\Models\UserSubscription;

class DashboardService
{
    /**
     * @return array<string, int>
     */
    public function stats(): array
    {
        $activePremiumUsers = User::query()
            ->whereHas('subscriptions', function ($query) {
                $query->where('status', SubscriptionStatus::Active->value)
                    ->where('starts_at', '<=', now())
                    ->where('ends_at', '>', now());
            })
            ->count();

        return [
            'total_users' => User::query()->count(),
            'normal_users' => User::query()
                ->role('user')
                ->where('status', AccountStatus::Active->value)
                ->count(),
            'active_premium_users' => $activePremiumUsers,
            'expired_subscriptions' => UserSubscription::query()
                ->where('status', SubscriptionStatus::Expired->value)
                ->count(),
            'subscriptions_expiring_soon' => UserSubscription::query()
                ->where('status', SubscriptionStatus::Active->value)
                ->whereBetween('ends_at', [now(), now()->addDays(7)])
                ->count(),
            'new_users_today' => User::query()
                ->whereDate('created_at', now()->toDateString())
                ->count(),
            'total_series' => Series::query()->count(),
            'published_series' => Series::query()
                ->where('publication_status', PublicationStatus::Published->value)
                ->count(),
            'total_episodes' => Episode::query()->count(),
            'video_processing_failures' => Episode::query()
                ->where('video_processing_status', VideoProcessingStatus::Failed->value)
                ->count(),
            'videos_processing' => Episode::query()
                ->whereIn('video_processing_status', [
                    VideoProcessingStatus::Uploading->value,
                    VideoProcessingStatus::Uploaded->value,
                    VideoProcessingStatus::Processing->value,
                    VideoProcessingStatus::Pending->value,
                ])
                ->whereNotNull('bunny_video_id')
                ->count(),
        ];
    }
}
