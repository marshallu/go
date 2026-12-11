<?php

namespace App\Console\Commands;

use App\Models\Url;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DeleteOldRedirects extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'go:delete-old';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'This will delete redirects that have not been used in the last 2 years.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $cutoff = now()->subYears(2);
        $deletedCount = 0;

        while (true) {
            $ids = Url::query()
                ->where('last_redirected_at', '<', $cutoff)
                ->limit(500)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deletedCount += Url::query()->whereIn('id', $ids)->delete();

            foreach ($ids as $id) {
                Cache::forget(Url::redirectCacheKey((string) $id));
            }
        }

        $this->info("Cleared {$deletedCount} old redirects.");

        return self::SUCCESS;
    }
}
