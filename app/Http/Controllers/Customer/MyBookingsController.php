<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class MyBookingsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $business = Business::query()->first();
        $timezone = $business?->timezone ?: 'Asia/Ho_Chi_Minh';

        // Strict IDOR protection: only return bookings explicitly linked to this authenticated user_id.
        $bookings = Booking::query()
            ->where('user_id', $user->id)
            ->with([
                'service:id,name,duration_minutes',
                'staffProfile:id,name',
            ])
            ->latest('start_at_utc')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Booking $booking): array => [
                'id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'service_name' => $booking->service?->name ?? '—',
                'duration_minutes' => $booking->service?->duration_minutes ?? 0,
                'staff_name' => $booking->staffProfile?->name ?? '—',
                'start_at_local' => CarbonImmutable::instance($booking->start_at_utc)
                    ->setTimezone($timezone)
                    ->format('H:i d/m/Y'),
                'status' => $booking->status->value,
                'total_amount' => $booking->total_amount,
                'deposit_amount' => $booking->deposit_amount,
                'checkout_url' => URL::temporarySignedRoute(
                    'bookings.checkout',
                    now('UTC')->addMinutes(30),
                    ['booking' => $booking->booking_code]
                ),
            ]);

        return Inertia::render('Customer/MyBookings', [
            'bookings' => $bookings,
            'timezone' => $timezone,
        ]);
    }
}
