<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CompostBatchController;
use App\Http\Controllers\FarmController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\HarvestController;
use App\Http\Controllers\MachineLearningController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RotationRuleController;
use App\Http\Controllers\StockItemController;
use App\Http\Controllers\TeamController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Breeze redirige ici après la connexion : on envoie vers la liste des exploitations
Route::get('/dashboard', fn () => redirect()->route('farms.index'))
    ->middleware('auth')
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    // Profil (Breeze)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::post('/notifications/read-all', function (Request $request) {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    })->name('notifications.read-all');

    // Mes exploitations
    Route::get('/farms', [FarmController::class, 'index'])->name('farms.index');

    // Tout ce qui est DANS une exploitation passe par le middleware d'appartenance (RM01)
    Route::middleware('farm.member')->prefix('farms/{farm}')->group(function () {
        Route::get('/dashboard', [FarmController::class, 'dashboard'])->name('farms.dashboard');

        Route::prefix('machine-learning')->name('ml.')->group(function () {
            Route::get('/', [MachineLearningController::class, 'index'])->name('index');
            Route::post('/compost', [MachineLearningController::class, 'compost'])->name('compost');
            Route::post('/maturation', [MachineLearningController::class, 'maturation'])->name('maturation');
            Route::post('/inventory', [MachineLearningController::class, 'inventory'])->name('inventory');
            Route::post('/yield', [MachineLearningController::class, 'yield'])->name('yield');
            Route::post('/waste', [MachineLearningController::class, 'waste'])->name('waste');
            Route::post('/farms/segmentation', [MachineLearningController::class, 'farmSegmentation'])->name('farms.segmentation');
            Route::post('/train', [MachineLearningController::class, 'train'])->name('train');
            Route::post('/sync', [MachineLearningController::class, 'sync'])->name('sync');
            Route::post('/weather/location', [MachineLearningController::class, 'saveWeatherLocation'])
                ->name('weather.location');
            Route::post('/weather/sync', [MachineLearningController::class, 'syncWeather'])
                ->middleware('throttle:10,1')
                ->name('weather.sync');
        });

        Route::get('/calendar/events', [CalendarController::class, 'events'])->name('calendar.events');

        Route::prefix('compost')->name('compost.')->group(function () {
            Route::get('/', [CompostBatchController::class, 'index'])->name('index');
            Route::get('/create', [CompostBatchController::class, 'create'])->name('create');
            Route::post('/', [CompostBatchController::class, 'store'])->name('store');
            Route::get('/{batch}', [CompostBatchController::class, 'show'])->whereNumber('batch')->name('show');
            Route::post('/{batch}/checks', [CompostBatchController::class, 'storeCheck'])->whereNumber('batch')->name('checks.store');
            Route::post('/{batch}/to-check', [CompostBatchController::class, 'toCheck'])->whereNumber('batch')->name('to-check');
            Route::post('/{batch}/approve', [CompostBatchController::class, 'approve'])->whereNumber('batch')->name('approve');
            Route::post('/{batch}/reject', [CompostBatchController::class, 'reject'])->whereNumber('batch')->name('reject');
            Route::post('/{batch}/use', [CompostBatchController::class, 'useCompost'])->whereNumber('batch')->name('use');
        });

        Route::prefix('campaigns')->name('campaigns.')->group(function () {
            Route::get('/', [CampaignController::class, 'index'])->name('index');
            Route::get('/create', [CampaignController::class, 'create'])->name('create');
            Route::get('/rotation-check', [CampaignController::class, 'rotationCheck'])->name('rotation-check');
            Route::post('/', [CampaignController::class, 'store'])->name('store');
            Route::get('/{campaign}', [CampaignController::class, 'show'])->whereNumber('campaign')->name('show');
            Route::post('/{campaign}/transition', [CampaignController::class, 'transition'])->whereNumber('campaign')->name('transition');
        });

        Route::prefix('rotation-rules')->name('rotation.')->group(function () {
            Route::get('/', [RotationRuleController::class, 'index'])->name('index');
            Route::post('/', [RotationRuleController::class, 'store'])->name('store');
            Route::post('/{rule}/toggle', [RotationRuleController::class, 'toggle'])->whereNumber('rule')->name('toggle');
        });

        Route::prefix('stocks')->name('stocks.')->group(function () {
            Route::get('/', [StockItemController::class, 'index'])->name('index');
            Route::post('/', [StockItemController::class, 'store'])->name('store');
            Route::get('/{item}', [StockItemController::class, 'show'])->whereNumber('item')->name('show');
            Route::post('/{item}/movements', [StockItemController::class, 'move'])->whereNumber('item')->name('movements.store');
        });

        Route::prefix('finances')->name('finances.')->group(function () {
            Route::get('/', [FinanceController::class, 'index'])->name('index');
            Route::post('/', [FinanceController::class, 'store'])->name('store');
            Route::post('/{transaction}/reverse', [FinanceController::class, 'reverse'])->whereNumber('transaction')->name('reverse');
        });

        Route::prefix('activities')->name('activities.')->group(function () {
            Route::get('/', [ActivityController::class, 'index'])->name('index');
            Route::post('/', [ActivityController::class, 'store'])->name('store');
            Route::post('/{activity}/annul', [ActivityController::class, 'annul'])->whereNumber('activity')->name('annul');
        });

        Route::prefix('harvests')->name('harvests.')->group(function () {
            Route::get('/', [HarvestController::class, 'index'])->name('index');
            Route::post('/', [HarvestController::class, 'store'])->name('store');
            Route::post('/{output}/annul', [HarvestController::class, 'annul'])->whereNumber('output')->name('annul');
        });

        Route::prefix('team')->name('team.')->group(function () {
            Route::get('/', [TeamController::class, 'index'])->name('index');
            Route::post('/invite', [TeamController::class, 'invite'])->name('invite');
            Route::post('/{member}/role', [TeamController::class, 'role'])->whereNumber('member')->name('role');
            Route::post('/{member}/status', [TeamController::class, 'status'])->whereNumber('member')->name('status');
        });
    });
});

require __DIR__.'/auth.php';
