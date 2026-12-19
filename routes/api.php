<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\CompostBatchController;
use App\Http\Controllers\Api\V1\FarmController;
use App\Http\Controllers\Api\V1\MachineLearningController;
use App\Http\Controllers\Api\V1\MachineLearningDataController;
use App\Http\Controllers\Api\V1\WeatherController;
use Illuminate\Support\Facades\Route;

// Le préfixe /api est ajouté automatiquement : les URL commencent par /api/v1
Route::prefix('v1')->name('api.v1.')->group(function () {

    // Obtenir un token : limité à 5 essais par minute (protection contre les attaques par force brute)
    Route::post('/auth/token', [AuthTokenController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('auth.token.store');

    // Export réservé au service Django via un jeton partagé indépendant de Sanctum.
    Route::post('/ml/export', [MachineLearningDataController::class, 'export'])
        ->middleware('throttle:30,1')
        ->name('ml.export');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('/auth/token', [AuthTokenController::class, 'destroy'])->name('auth.token.destroy');
        Route::get('/farms', [FarmController::class, 'index'])->name('farms.index');
        Route::get('/ml/models', [MachineLearningController::class, 'models'])->name('ml.models.index');
        Route::get('/ml/status', [MachineLearningController::class, 'status'])->name('ml.status');
        Route::get('/ml/training/status', [MachineLearningController::class, 'trainingStatus'])->name('ml.training.status');
        Route::post('/ml/training/start', [MachineLearningController::class, 'train'])->name('ml.training.start');
        Route::post('/ml/integration/sync', [MachineLearningController::class, 'sync'])->name('ml.integration.sync');
        Route::get('/ml/integration/status', [MachineLearningController::class, 'integrationStatus'])->name('ml.integration.status');

        // Même middleware d'isolation que le site web (RM01)
        Route::middleware('farm.member')->prefix('farms/{farm}')->group(function () {
            Route::prefix('ml/predictions')->name('ml.predictions.')->group(function () {
                Route::post('/compost/quality', [MachineLearningController::class, 'predictCompostQuality'])->name('compost.quality');
                Route::post('/compost/maturation', [MachineLearningController::class, 'predictCompostMaturation'])->name('compost.maturation');
                Route::post('/inventory', [MachineLearningController::class, 'predictInventory'])->name('inventory');
                Route::post('/agriculture/yield', [MachineLearningController::class, 'predictYield'])->name('agriculture.yield');
            });

            Route::prefix('weather')->name('weather.')->group(function () {
                Route::get('/', [WeatherController::class, 'summary'])->name('summary');
                Route::get('/status', [WeatherController::class, 'status'])->name('status');
                Route::get('/history', [WeatherController::class, 'history'])->name('history');
                Route::get('/ml/context', [WeatherController::class, 'mlContext'])->name('ml.context');
                Route::put('/location', [WeatherController::class, 'updateLocation'])->name('location.update');
                Route::post('/sync', [WeatherController::class, 'sync'])
                    ->middleware('throttle:10,1')
                    ->name('sync');
            });

            Route::prefix('compost-batches')->name('compost.')->group(function () {
                Route::get('/', [CompostBatchController::class, 'index'])->name('index');
                Route::post('/', [CompostBatchController::class, 'store'])->name('store');
                Route::get('/{batch}', [CompostBatchController::class, 'show'])->whereNumber('batch')->name('show');
                Route::post('/{batch}/checks', [CompostBatchController::class, 'storeCheck'])->whereNumber('batch')->name('checks.store');
                Route::post('/{batch}/approve', [CompostBatchController::class, 'approve'])->whereNumber('batch')->name('approve');
                Route::post('/{batch}/reject', [CompostBatchController::class, 'reject'])->whereNumber('batch')->name('reject');
                Route::post('/{batch}/use', [CompostBatchController::class, 'useCompost'])->whereNumber('batch')->name('use');
            });
        });
    });
});
