<?php

use App\Http\Controllers\BookingCheckoutController;
use App\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [BookingController::class, 'index'])->name('home');
Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
Route::get('/bookings/{booking:booking_code}/checkout', [BookingCheckoutController::class, 'show'])
    ->middleware('signed')
    ->name('bookings.checkout');
Route::post('/bookings/{booking:booking_code}/pay', [BookingCheckoutController::class, 'pay'])
    ->middleware('signed')
    ->name('bookings.pay');
Route::post('/bookings/{booking:booking_code}/cancel', [BookingCheckoutController::class, 'cancel'])
    ->middleware('signed')
    ->name('bookings.cancel');
Route::get('/bookings/{booking:booking_code}/reschedule-slots', [BookingCheckoutController::class, 'rescheduleSlots'])
    ->name('bookings.reschedule-slots');
Route::post('/bookings/{booking:booking_code}/reschedule', [BookingCheckoutController::class, 'reschedule'])
    ->middleware('signed')
    ->name('bookings.reschedule');

// shortcut: route xem trước AdminLayout ở P0-04; bắt buộc gắn auth + role middleware ở P1-01
Route::get('/admin', function () {
    return Inertia::render('Admin/Dashboard');
})->name('admin.dashboard');
