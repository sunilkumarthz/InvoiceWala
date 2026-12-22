<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\TimeEntryController;
use Illuminate\Support\Facades\Route;

// API for the InvoiceWala Timer & Desktop client. Requests sign in with a token from the Account page.
Route::prefix('v1')->name('api.v1.')->middleware(['auth.token', 'throttle:api'])->group(function () {
    Route::get('/me', [AccountController::class, 'show'])->name('me');
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/time-entries', [TimeEntryController::class, 'index'])->name('time-entries.index');
    Route::post('/time-entries/sync', [TimeEntryController::class, 'sync'])->name('time-entries.sync');
    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('/businesses', [BusinessController::class, 'index'])->name('businesses.index');
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
});
