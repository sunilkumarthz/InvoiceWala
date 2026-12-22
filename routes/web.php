<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectInvoiceController;
use App\Http\Controllers\TimeEntryController;
use Illuminate\Support\Facades\Route;

// Opening the site goes straight to the login screen (or dashboard when already logged in).
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
});

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::get('/invoices/next-number', [InvoiceController::class, 'nextNumber'])->name('invoices.next-number');
    Route::get('/invoices/{invoice}/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::patch('/invoices/{invoice}/status', [InvoiceController::class, 'status'])->name('invoices.status');
    Route::post('/invoices/{invoice}/convert', [InvoiceController::class, 'convert'])->name('invoices.convert');
    Route::resource('invoices', InvoiceController::class);

    Route::resource('clients', ClientController::class);
    Route::resource('businesses', BusinessController::class)->except('show');

    // Projects & Time Tracking
    Route::get('/projects/{project}/invoice', [ProjectInvoiceController::class, 'create'])->name('projects.invoice');
    Route::post('/projects/{project}/invoice', [ProjectInvoiceController::class, 'store'])->name('projects.invoice.store');
    Route::resource('projects', ProjectController::class);

    Route::get('/time/export', [TimeEntryController::class, 'export'])->name('time.export');
    Route::get('/time/weekly', [TimeEntryController::class, 'weekly'])->name('time.weekly');
    Route::get('/time/weekly/export', [TimeEntryController::class, 'weeklyExport'])->name('time.weekly.export');
    Route::resource('time', TimeEntryController::class)->except('show');

    Route::get('/media', [MediaController::class, 'index'])->name('media.index');
    Route::get('/media/picker', [MediaController::class, 'picker'])->name('media.picker');
    Route::post('/media', [MediaController::class, 'store'])->name('media.store');
    Route::delete('/media', [MediaController::class, 'bulkDestroy'])->name('media.bulk-destroy');
    Route::patch('/media/{media}', [MediaController::class, 'update'])->name('media.update');
    Route::delete('/media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');

    Route::get('/account', [AccountController::class, 'edit'])->name('account');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::post('/account/tokens', [AccountController::class, 'storeToken'])->name('account.tokens.store');
    Route::delete('/account/tokens/{token}', [AccountController::class, 'destroyToken'])->name('account.tokens.destroy');
});
