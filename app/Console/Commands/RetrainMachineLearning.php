<?php

namespace App\Console\Commands;

use App\Jobs\RetrainMachineLearningJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:retrain-machine-learning')]
#[Description('Command description')]
class RetrainMachineLearning extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('La file Laravel planifie maintenant la demande périodique vers Django.');
        dispatch(new RetrainMachineLearningJob);

        return self::SUCCESS;
    }
}
