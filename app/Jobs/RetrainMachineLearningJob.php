<?php

namespace App\Jobs;

use App\Services\MachineLearningClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RetrainMachineLearningJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $mode = 'hybrid') {}

    public function handle(MachineLearningClient $ml): void
    {
        $ml->post('training/start/', ['source' => $this->mode]);
    }
}
