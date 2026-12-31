<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

require __DIR__.'/install.php';

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/search', GlobalSearchController::class)->name('search');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');

    // Pinged by the WFH idle-logout timer (resources/js/wfh-idle-logout.js)
    // on genuine mouse/keyboard activity, not just page navigation - the
    // EnforceWfhIdleLogout middleware (registered on the whole 'web'
    // group) does the actual work of refreshing or expiring the session,
    // this route just needs to be a request that passes through it.
    Route::post('/heartbeat', fn () => response()->noContent())->name('heartbeat');

    require __DIR__.'/modules.php';
});

require __DIR__.'/auth.php';
