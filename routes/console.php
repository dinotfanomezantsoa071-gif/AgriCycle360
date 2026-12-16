<?php

use App\Jobs\CheckCompostMaturityJob;
use App\Jobs\RetrainMachineLearningJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new CheckCompostMaturityJob)->dailyAt('06:00');
Schedule::job(new RetrainMachineLearningJob('hybrid'))->dailyAt('03:00')->withoutOverlapping();
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
