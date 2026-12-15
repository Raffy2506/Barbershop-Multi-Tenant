<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

Route::prefix('backend/tenants/{tenantSlug}')->middleware(['auth', 'verified', 'throttle:cutlane-read', 'booking-tenant'])->group(function () {
    Route::post('bookings/{reference}/payment', [\App\Http\Controllers\Backend\PaymentController::class, 'start'])->whereUuid('reference')->middleware('throttle:payment-write');
    Route::post('bookings/{reference}/payment/refresh', [\App\Http\Controllers\Backend\PaymentController::class, 'refresh'])->whereUuid('reference')->middleware('throttle:payment-refresh');
    Route::get('bookings', [\App\Http\Controllers\Backend\BookingController::class, 'index']);
    Route::post('bookings', [\App\Http\Controllers\Backend\BookingController::class, 'store'])->middleware('throttle:booking-write');
    Route::get('bookings/{reference}', [\App\Http\Controllers\Backend\BookingController::class, 'show'])->whereUuid('reference');
    Route::patch('bookings/{reference}/status', [\App\Http\Controllers\Backend\BookingController::class, 'transition'])->whereUuid('reference');
});

Route::prefix('backend')->middleware('throttle:cutlane-read')->group(function () {
    Route::get('tenants', [\App\Http\Controllers\Backend\TenantController::class, 'discover']);
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::post('tenants', [\App\Http\Controllers\Backend\TenantController::class, 'create'])->middleware('throttle:tenant-create');
        Route::get('invitations', [\App\Http\Controllers\Backend\TenantController::class, 'invitations']);
        Route::post('invitations/{reference}/accept', [\App\Http\Controllers\Backend\TenantController::class, 'accept'])->whereUuid('reference');
    });
    Route::prefix('tenants/{tenantSlug}')->middleware('booking-tenant')->group(function () {
        Route::get('catalog', [\App\Http\Controllers\Backend\TenantController::class, 'catalog']);
        Route::get('barbers/{profile}/catalog', [\App\Http\Controllers\Backend\TenantController::class, 'barberCatalog'])->whereNumber('profile');
    });
    Route::prefix('tenants/{tenantSlug}')->middleware(['auth', 'verified', 'tenant'])->group(function () {
        Route::get('staff', [\App\Http\Controllers\Backend\TenantController::class, 'staff']);
        Route::post('invitations', [\App\Http\Controllers\Backend\TenantController::class, 'invite'])->middleware('throttle:invite-write');
        Route::post('branches', [\App\Http\Controllers\Backend\TenantController::class, 'branch']);
        Route::post('services', [\App\Http\Controllers\Backend\TenantController::class, 'service']);
        Route::post('barbers', [\App\Http\Controllers\Backend\TenantController::class, 'profile']);
        Route::post('barbers/{profile}/services', [\App\Http\Controllers\Backend\TenantController::class, 'assignService'])->whereNumber('profile');
        Route::post('barbers/{profile}/schedules', [\App\Http\Controllers\Backend\TenantController::class, 'schedule'])->whereNumber('profile');
        Route::post('barbers/{profile}/time-off', [\App\Http\Controllers\Backend\TenantController::class, 'timeOff'])->whereNumber('profile');
    });
});

Route::prefix('backend')->middleware(['auth', 'verified', 'throttle:cutlane-read'])->group(function () {
    Route::get('me', [\App\Http\Controllers\Backend\OperationsController::class, 'me']);
    Route::get('me/bookings', [\App\Http\Controllers\Backend\OperationsController::class, 'history']);
    Route::get('notifications', [\App\Http\Controllers\Backend\OperationsController::class, 'inbox']);
    Route::patch('notifications/{id}/read', [\App\Http\Controllers\Backend\OperationsController::class, 'markRead'])->whereUuid('id');
    Route::prefix('tenants/{tenantSlug}')->middleware('booking-tenant')->group(function () {
        Route::post('bookings/{reference}/confirm-at-venue', [\App\Http\Controllers\Backend\OperationsController::class, 'confirm'])->whereUuid('reference');
        Route::patch('bookings/{reference}/reschedule', [\App\Http\Controllers\Backend\OperationsController::class, 'reschedule'])->whereUuid('reference')->middleware('throttle:reschedule');
    });
    Route::prefix('tenants/{tenantSlug}')->middleware('tenant')->group(function () {
        Route::get('manage/{resource}', [\App\Http\Controllers\Backend\OperationsController::class, 'resources'])->whereIn('resource', ['branches', 'services', 'barbers']);
        Route::get('barbers/{profile}/hours', [\App\Http\Controllers\Backend\OperationsController::class, 'barberHours'])->whereNumber('profile');
        Route::patch('{resource}/{id}', [\App\Http\Controllers\Backend\OperationsController::class, 'updateResource'])->whereIn('resource', ['branches', 'services', 'barbers'])->whereNumber('id');
        Route::delete('barbers/{profile}/schedules/{schedule}', [\App\Http\Controllers\Backend\OperationsController::class, 'removeSchedule'])->whereNumber(['profile', 'schedule']);
        Route::delete('barbers/{profile}/time-off/{timeOff}', [\App\Http\Controllers\Backend\OperationsController::class, 'removeTimeOff'])->whereNumber(['profile', 'timeOff']);
        Route::delete('barbers/{profile}/services/{service}', [\App\Http\Controllers\Backend\OperationsController::class, 'removeService'])->whereNumber(['profile', 'service']);
        Route::patch('memberships/{id}', [\App\Http\Controllers\Backend\OperationsController::class, 'membership'])->whereNumber('id');
        Route::get('reports/bookings', [\App\Http\Controllers\Backend\OperationsController::class, 'report']);
        Route::get('audit', [\App\Http\Controllers\Backend\OperationsController::class, 'audit']);
    });
});
Route::get('backend/tenants/{tenantSlug}/barbers/{profile}/availability', [\App\Http\Controllers\Backend\OperationsController::class, 'availability'])->whereNumber('profile')->middleware(['booking-tenant', 'throttle:availability']);

Route::prefix('backend/admin')->middleware(['auth', 'verified', 'throttle:admin-read'])->group(function () {
    Route::get('tenants', [\App\Http\Controllers\Backend\AdminController::class, 'tenants']);
    Route::get('users', [\App\Http\Controllers\Backend\AdminController::class, 'users']);
    Route::patch('tenants/{slug}/status', [\App\Http\Controllers\Backend\AdminController::class, 'tenantStatus']);
    Route::patch('users/{id}/status', [\App\Http\Controllers\Backend\AdminController::class, 'userStatus'])->whereNumber('id');
});

require __DIR__.'/cutlane.php';
