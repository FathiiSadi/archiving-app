<?php

use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware('guest')->prefix('auth/google')->name('auth.google.')->group(function () {
    Route::get('redirect', [GoogleLoginController::class, 'redirect'])->name('redirect');
    Route::get('callback', [GoogleLoginController::class, 'callback'])->name('callback');
});
