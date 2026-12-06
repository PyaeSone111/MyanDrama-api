<?php

namespace App\Console\Commands;

use App\Services\Subscription\SubscriptionService;
use Illuminate\Console\Command;

class SubscriptionsSyncStatusCommand extends Command
{
    protected $signature = 'subscriptions:sync-status';

    protected $description = 'Activate due scheduled subscriptions and expire ended active subscriptions';

    public function handle(SubscriptionService $subscriptions): int
    {
        $activated = $subscriptions->activateScheduledDue();
        $expired = $subscriptions->syncExpiredSubscriptions();

        $this->info("Activated scheduled: {$activated}");
        $this->info("Marked expired: {$expired}");

        return self::SUCCESS;
    }
}
