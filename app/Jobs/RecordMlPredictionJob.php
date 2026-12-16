<?php

namespace App\Jobs;

use App\Models\MlPrediction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecordMlPredictionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly array $data) {}

    public function handle(): void
    {
        MlPrediction::create($this->data);
    }
}
