<?php

use App\Http\Controllers\VoteController;
use Illuminate\Support\Facades\Route;

// Public vote routes
Route::prefix('vote')->name('vote.')->group(function () {
    Route::get('/', [VoteController::class, 'index'])->name('index');
    // Numeric ids only, so POST /vote/callback (rsps-list.com posts) reaches the callback below
    Route::post('/{site}', [VoteController::class, 'vote'])->whereNumber('site')->name('submit');
    Route::any('/callback', [VoteController::class, 'callback'])->name('callback');
    Route::get('/stats', [VoteController::class, 'stats'])->name('stats');
    Route::get('/user-votes', [VoteController::class, 'getUserVotes'])->name('user-votes');
});