<?php

use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/payments/mock', [PaymentWebhookController::class, 'handleMock'])
    ->middleware('throttle:60,1')
    ->name('webhooks.payments.mock');
