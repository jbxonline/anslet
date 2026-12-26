<?php

use Anslet\Http\Controllers\SectionController;
use Anslet\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', EnsureAdmin::class])
    ->prefix(config('anslet.dashboard.path'))
    ->name('anslet.')
    ->group(function () {
        Route::get('/', [SectionController::class, 'index'])->name('dashboard');
        Route::post('sections', [SectionController::class, 'store'])->name('sections.store');
    });
