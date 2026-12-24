<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Booking/Home');
})->name('home');

// shortcut: route xem trước AdminLayout ở P0-04; bắt buộc gắn auth + role middleware ở P1-01
Route::get('/admin', function () {
    return Inertia::render('Admin/Dashboard');
})->name('admin.dashboard');
