<?php

use Illuminate\Support\Facades\Route;
Route::post('payments/doku/notify', [\App\Http\Controllers\Backend\PaymentController::class, 'webhook'])->middleware('throttle:doku-webhook');
