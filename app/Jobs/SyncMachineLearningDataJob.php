<?php

namespace App\Jobs;

use App\Services\MachineLearningClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncMachineLearningDataJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $farmId, private readonly string $domain = 'all') {}

    public function handle(MachineLearningClient $ml): void
    {
        if ($this->domain === 'all') {
            foreach (['compost', 'compost_maturation', 'inventory', 'agriculture', 'farms', 'waste'] as $domain) {
                $ml->post('integration/sync/', ['domain' => $domain, 'farm_id' => $this->farmId]);
            }

            return;
        }

        $ml->post('integration/sync/', ['domain' => $this->domain, 'farm_id' => $this->farmId]);
    }
}
