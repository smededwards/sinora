<?php

namespace App\Console\Commands;

use App\Models\FeedRefresh;
use App\Models\SyncMutation;
use Illuminate\Console\Command;

class PruneSyncMutations extends Command
{
    protected $signature = 'sinora:prune-sync-mutations {--days=30 : Number of days to retain acknowledged mutations}';

    protected $description = 'Remove acknowledged sync mutations older than the replay window';

    /**
     * Remove mutation records that are outside the replay window.
     *
     * @return int The command exit status.
     */
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $deleted = SyncMutation::query()
            ->where('applied_at', '<', now()->subDays($days))
            ->delete();
        $refreshes = FeedRefresh::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Pruned {$deleted} sync mutations and {$refreshes} feed refreshes older than {$days} days.");

        return self::SUCCESS;
    }
}
