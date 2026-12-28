<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BookingCheckoutController;
use App\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;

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

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
});
