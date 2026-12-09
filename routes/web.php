<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReminderLogController;
use App\Http\Controllers\SettingsGeneralController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VendorController;
use App\Models\Item;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

// auth.session: sesi lain ter-logout bila password lokal berubah (sejak M14 password dikelola Bausec).
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/calendar', CalendarController::class)->name('calendar');
    Route::get('/panduan', [ManualController::class, 'show'])->name('manual.show');
    Route::get('/panduan/pdf', [ManualController::class, 'pdf'])->name('manual.pdf');
    Route::prefix('panduan')->name('manual.')->middleware('can:admin')->controller(ManualController::class)->group(function () {
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/bab/{file}', 'update')->name('update');
        Route::delete('/bab/{file}', 'reset')->name('reset');
        Route::post('/preview', 'preview')->name('preview');
    });

    // Export didaftarkan sebelum route {item}/{payment} agar `export` tidak dibaca sebagai id.
    Route::get('/items/export', [ExportController::class, 'items'])->name('items.export');
    Route::get('/payments/export', [ExportController::class, 'payments'])->name('payments.export');
    Route::resource('items', ItemController::class)
        ->middlewareFor(['create', 'store'], 'can:create,'.Item::class)
        ->middlewareFor(['edit', 'update'], 'can:update,item')
        ->middlewareFor('destroy', 'can:delete,item');
    Route::prefix('items/{item}')->name('items.')->middleware('can:update,item')->group(function () {
        Route::post('/in-progress', [ItemController::class, 'markInProgress'])->name('in-progress');
        Route::delete('/in-progress', [ItemController::class, 'cancelInProgress'])->name('cancel-progress');
        Route::post('/stop', [ItemController::class, 'stop'])->name('stop');
        Route::post('/reactivate', [ItemController::class, 'reactivate'])->name('reactivate');
    });

    Route::middleware('can:manage-items')->group(function () {
        Route::get('/items/{item}/pay', [PaymentController::class, 'create'])->name('payments.create');
        Route::post('/items/{item}/pay', [PaymentController::class, 'store'])->name('payments.store');
    });
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::resource('payments', PaymentController::class)->only(['edit', 'update', 'destroy'])->middleware('can:admin');

    // Bukti bayar: semua role (plan/m11 U4, A1); restore perlu menemukan baris yang sudah di backup.
    Route::post('/payments/{payment}/attachments', [AttachmentController::class, 'store'])->name('payments.attachments.store');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
    Route::get('/attachments/{attachment}/download', [AttachmentController::class, 'download'])->name('attachments.download');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
    Route::post('/attachments/{attachment}/restore', [AttachmentController::class, 'restore'])->withTrashed()->name('attachments.restore');

    Route::get('/reminders', [ReminderLogController::class, 'index'])->name('reminders.index');
    Route::post('/reminders/{log}/retry', [ReminderLogController::class, 'retry'])->middleware('can:admin')->name('reminders.retry');

    Route::prefix('settings')->name('settings.')->middleware('can:admin')->group(function () {
        Route::get('/general', [SettingsGeneralController::class, 'edit'])->name('general.edit');
        Route::put('/general', [SettingsGeneralController::class, 'update'])->name('general.update');
        Route::post('/general/test', [SettingsGeneralController::class, 'test'])->name('general.test');
        Route::post('/general/test-email', [SettingsGeneralController::class, 'testEmail'])->name('general.test-email');
        Route::post('/general/health', [SettingsGeneralController::class, 'health'])->name('general.health');
        Route::post('/general/restart-whatsapp', [SettingsGeneralController::class, 'restartWhatsApp'])->name('general.restart-whatsapp');
        // User dibuat otomatis saat login Bausec pertama (plan/m14).
        Route::resource('users', UserController::class)->except(['show', 'create', 'store']);
    });

    Route::prefix('master')->name('master.')->group(function () {
        Route::resource('categories', CategoryController::class)->except('show');
        Route::resource('vendors', VendorController::class)->except('show');
        Route::resource('departments', DepartmentController::class)->except('show');
    });
});
