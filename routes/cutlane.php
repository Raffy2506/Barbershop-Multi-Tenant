<?php

use App\Http\Controllers\CutlanePageController;
use Illuminate\Support\Facades\Route;

// Inertia pages and JSON endpoints are separate. All mutations still go through
// the original /backend controllers and their policies.
Route::inertia('/barbershops', 'cutlane/Explore')->name('cutlane.explore');
Route::get('/barbershops/{tenantSlug}', fn (string $tenantSlug) => \Inertia\Inertia::render('cutlane/Shop', ['slug' => $tenantSlug]))->middleware('booking-tenant')->name('cutlane.shop');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/workspace', [CutlanePageController::class, 'workspace'])->defaults('area', 'switcher')->name('cutlane.workspace');
    Route::get('/notifications', [CutlanePageController::class, 'workspace'])->defaults('area', 'shared')->defaults('section', 'notifications')->name('cutlane.notifications');
    Route::get('/invitations', [CutlanePageController::class, 'workspace'])->defaults('area', 'shared')->defaults('section', 'invitations')->name('cutlane.invitations');
    Route::prefix('customer')->name('cutlane.customer.')->group(function () {
        foreach (['overview', 'reservations'] as $section) {
            Route::get($section === 'overview' ? '/' : $section, [CutlanePageController::class, 'workspace'])->defaults('area', 'customer')->defaults('section', $section)->name($section);
        }
        Route::get('book/{tenantSlug}', [CutlanePageController::class, 'workspace'])->middleware('booking-tenant')->defaults('area', 'customer')->defaults('section', 'booking')->name('booking');
        Route::get('reservations/{tenantSlug}/{reference}', [CutlanePageController::class, 'workspace'])->middleware('booking-tenant')->whereUuid('reference')->defaults('area', 'customer')->defaults('section', 'detail')->name('detail');
    });
    Route::prefix('admin')->name('cutlane.admin.')->group(function () {
        foreach (['overview', 'tenants', 'users'] as $section) {
            Route::get($section === 'overview' ? '/' : $section, [CutlanePageController::class, 'workspace'])->defaults('area', 'admin')->defaults('section', $section)->name($section);
        }
    });
    foreach (['partner' => ['overview', 'bookings', 'branches', 'services', 'barbers', 'staff', 'schedules', 'reports', 'audit'], 'barber' => ['overview', 'bookings', 'schedules']] as $area => $sections) {
        Route::prefix($area.'/{tenantSlug}')->name('cutlane.'.$area.'.')->middleware('tenant')->group(function () use ($area, $sections) {
            foreach ($sections as $section) {
                Route::get($section === 'overview' ? '/' : $section, [CutlanePageController::class, 'workspace'])->defaults('area', $area)->defaults('section', $section)->name($section);
            }
            Route::get('bookings/{reference}', [CutlanePageController::class, 'workspace'])->whereUuid('reference')->defaults('area', $area)->defaults('section', 'detail')->name('detail');
        });
    }
});
