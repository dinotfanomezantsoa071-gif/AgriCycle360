<?php

namespace App\Events;

use App\Models\CompostBatch;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CompostBatchReachedMaturity
{
    use Dispatchable, SerializesModels;

    public function __construct(public CompostBatch $batch) {}
}
