<?php

use App\Http\Controllers\Admin\BookingManagementController;
use App\Http\Controllers\Admin\BusinessSettingController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PromoCampaignController;
use App\Http\Controllers\Admin\ServiceCatalogController;
use App\Http\Controllers\Admin\StaffScheduleController;
use App\Http\Controllers\Admin\VoucherController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BookingCheckoutController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\Customer\MyBookingsController;
use App\Http\Controllers\Customer\ProfileController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\VoucherPreviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BookingController::class, 'index'])->name('home');
Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
Route::post('/vouchers/preview', VoucherPreviewController::class)
    ->middleware('throttle:30,1')
    ->name('vouchers.preview');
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

Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/newsletter/unsubscribe/{user}', [NewsletterController::class, 'show'])->name('newsletter.unsubscribe.show');
    Route::post('/newsletter/unsubscribe/{user}', [NewsletterController::class, 'store'])->name('newsletter.unsubscribe.store');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('register.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/verify-email', [EmailVerificationController::class, 'show'])->name('verification.notice');
    Route::post('/verify-email', [EmailVerificationController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('verification.verify');
    Route::post('/verify-email/resend', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:5,1')
        ->name('verification.resend');

    Route::middleware('email.verified')->group(function () {
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
            ->middleware('throttle:10,1')
            ->name('profile.password');
        Route::get('/my-bookings', [MyBookingsController::class, 'index'])->name('my-bookings.index');
    });
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/bookings/{booking:booking_code}/complete', [DashboardController::class, 'complete'])->name('bookings.complete');
    Route::post('/bookings/{booking:booking_code}/no-show', [DashboardController::class, 'noShow'])->name('bookings.no-show');
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/vouchers', [VoucherController::class, 'index'])->name('vouchers.index');
    Route::get('/campaigns', [PromoCampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/services', [ServiceCatalogController::class, 'index'])->name('services.index');
    Route::get('/staff', [StaffScheduleController::class, 'index'])->name('staff.index');
    Route::get('/bookings', [BookingManagementController::class, 'index'])->name('bookings.index');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/settings', [BusinessSettingController::class, 'show'])->name('settings.show');

    Route::middleware('owner')->group(function () {
        Route::put('/settings', [BusinessSettingController::class, 'update'])->name('settings.update');
        Route::patch('/bookings/{booking}/reschedule', [BookingManagementController::class, 'reschedule'])->name('bookings.reschedule');
        Route::patch('/bookings/{booking}/internal-note', [BookingManagementController::class, 'updateInternalNote'])->name('bookings.internal-note');
        Route::post('/bookings/{booking}/payments/balance', [BookingManagementController::class, 'recordBalance'])->name('bookings.payments.balance');

        Route::post('/staff', [StaffScheduleController::class, 'store'])->name('staff.store');
        Route::put('/staff/{staff}', [StaffScheduleController::class, 'update'])->name('staff.update');
        Route::patch('/staff/{staff}/toggle', [StaffScheduleController::class, 'toggle'])->name('staff.toggle');
        Route::put('/staff/{staff}/schedules', [StaffScheduleController::class, 'updateSchedules'])->name('staff.schedules.update');
        Route::put('/business-hours', [StaffScheduleController::class, 'updateBusinessHours'])->name('business-hours.update');
        Route::post('/time-offs', [StaffScheduleController::class, 'storeTimeOff'])->name('time-offs.store');
        Route::delete('/time-offs/{timeOff}', [StaffScheduleController::class, 'destroyTimeOff'])->name('time-offs.destroy');

        Route::post('/services', [ServiceCatalogController::class, 'store'])->name('services.store');
        Route::put('/services/{service}', [ServiceCatalogController::class, 'update'])->name('services.update');
        Route::patch('/services/{service}/status', [ServiceCatalogController::class, 'updateStatus'])->name('services.status');
        Route::post('/services/{service}/duplicate', [ServiceCatalogController::class, 'duplicate'])->name('services.duplicate');

        Route::post('/service-categories', [ServiceCatalogController::class, 'storeCategory'])->name('service-categories.store');
        Route::put('/service-categories/{category}', [ServiceCatalogController::class, 'updateCategory'])->name('service-categories.update');
        Route::patch('/service-categories/{category}/toggle', [ServiceCatalogController::class, 'toggleCategory'])->name('service-categories.toggle');

        Route::post('/vouchers', [VoucherController::class, 'store'])->name('vouchers.store');
        Route::put('/vouchers/{voucher}', [VoucherController::class, 'update'])->name('vouchers.update');
        Route::patch('/vouchers/{voucher}/toggle', [VoucherController::class, 'toggle'])->name('vouchers.toggle');
        Route::get('/campaigns/preview-count', [PromoCampaignController::class, 'previewCount'])
            ->middleware('throttle:30,1')
            ->name('campaigns.preview-count');
        Route::post('/campaigns', [PromoCampaignController::class, 'store'])->name('campaigns.store');
        Route::post('/campaigns/{campaign}/send', [PromoCampaignController::class, 'send'])->name('campaigns.send');
    });
});
