<?php

use Anslet\Http\Controllers\FaqController;
use Anslet\Http\Controllers\FaqEditorController;
use Anslet\Http\Controllers\KnowledgeBaseController;
use Anslet\Http\Controllers\RoleController;
use Anslet\Http\Controllers\RoleUserController;
use Anslet\Http\Controllers\SectionController;
use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanManageRoles;
use Anslet\Http\Middleware\EnsureFaqSection;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', EnsureAdmin::class])
    ->prefix(config('anslet.dashboard.path'))
    ->name('anslet.')
    ->group(function () {
        Route::get('/', [SectionController::class, 'index'])->name('dashboard');
        Route::middleware(EnsureCanManageRoles::class)->group(function () {
            Route::resource('roles', RoleController::class)->except('show');
            Route::get('roles/{role}/delete', [RoleController::class, 'confirmDeletion'])->name('roles.delete');
            Route::get('roles/{role}/users', [RoleUserController::class, 'index'])->name('roles.users');
            Route::post('roles/{role}/users', [RoleUserController::class, 'update'])->name('roles.users.update');
        });
        Route::post('sections', [SectionController::class, 'store'])->name('sections.store');
        Route::get('assets/faq-editor', FaqEditorController::class)->name('faqs.editor');

        Route::prefix('sections/{section}/knowledge-base')->name('knowledge-base.')->group(function () {
            Route::get('/', [KnowledgeBaseController::class, 'index'])->name('index');
            Route::get('{path}', [KnowledgeBaseController::class, 'show'])->where('path', '.+')->name('show');
        });

        Route::prefix('sections/{section}')->scopeBindings()->middleware(EnsureFaqSection::class)->group(function () {
            Route::resource('faqs', FaqController::class)->except('show');
            Route::patch('faqs/{faq}/publication', [FaqController::class, 'publication'])->name('faqs.publication');
            Route::get('faqs/{faq}/delete', [FaqController::class, 'confirmDeletion'])->name('faqs.delete');
        });
    });
