<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Booking\CompleteBookingAction;
use App\Actions\Booking\MarkNoShowAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->first();
        $timezone = $business?->timezone ?: 'Asia/Ho_Chi_Minh';
        $nowLocal = CarbonImmutable::now($timezone);

        $defaultFrom = $nowLocal->subDays(6)->toDateString();
        $defaultTo = $nowLocal->toDateString();

        $from = $this->validDateOrDefault($request->query('from'), $defaultFrom);
        $to = $this->validDateOrDefault($request->query('to'), $defaultTo);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $allowedStatuses = array_map(static fn (BookingStatus $s): string => $s->value, BookingStatus::cases());
        $requestedStatus = (string) $request->query('status', '');
        $status = in_array($requestedStatus, $allowedStatuses, true) ? $requestedStatus : '';

        $search = trim((string) $request->query('q', ''));
        if (mb_strlen($search) > 64) {
            $search = mb_substr($search, 0, 64);
        }

        $fromUtc = CarbonImmutable::parse($from . ' 00:00:00', $timezone)->utc();
        $toUtc = CarbonImmutable::parse($to . ' 23:59:59', $timezone)->utc();

        $rangeBookingQuery = Booking::query()
            ->when($business !== null, fn ($q) => $q->where('business_id', $business->id))
            ->whereBetween('start_at_utc', [$fromUtc, $toUtc]);

        $statusCounts = (clone $rangeBookingQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $grossDeposit = (int) Payment::query()
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->whereBetween('paid_at_utc', [$fromUtc, $toUtc])
            ->sum('amount');

        $refunded = (int) Payment::query()
            ->where('type', PaymentType::Refund->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->whereBetween('paid_at_utc', [$fromUtc, $toUtc])
            ->sum('amount');

        $stats = [
            'total' => (int) $statusCounts->sum(),
            'confirmed' => (int) ($statusCounts[BookingStatus::Confirmed->value] ?? 0),
            'pending_payment' => (int) ($statusCounts[BookingStatus::PendingPayment->value] ?? 0),
            'cancelled' => (int) ($statusCounts[BookingStatus::Cancelled->value] ?? 0),
            'expired' => (int) ($statusCounts[BookingStatus::Expired->value] ?? 0),
            'late_payment_review' => (int) ($statusCounts[BookingStatus::LatePaymentReview->value] ?? 0),
            'gross_deposit' => $grossDeposit,
            'refunded' => $refunded,
            'net_deposit' => max(0, $grossDeposit - $refunded),
        ];

        $bookings = (clone $rangeBookingQuery)
            ->with([
                'service:id,name',
                'staffProfile:id,name',
            ])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('booking_code', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->select([
                'id',
                'booking_code',
                'service_id',
                'staff_profile_id',
                'customer_name',
                'customer_phone',
                'start_at_utc',
                'end_at_utc',
                'status',
                'subtotal_amount',
                'discount_amount',
                'voucher_code',
                'total_amount',
                'deposit_amount',
            ])
            ->orderByDesc('start_at_utc')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Booking $booking): array => [
                'id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'customer_name' => $booking->customer_name,
                'customer_phone' => $booking->customer_phone,
                'service_name' => $booking->service?->name ?? '—',
                'staff_name' => $booking->staffProfile?->name ?? '—',
                'start_at_local' => CarbonImmutable::instance($booking->start_at_utc)
                    ->setTimezone($timezone)
                    ->format('H:i d/m/Y'),
                'status' => $booking->status->value,
                'subtotal_amount' => $booking->subtotal_amount ?? $booking->total_amount,
                'discount_amount' => (int) ($booking->discount_amount ?? 0),
                'voucher_code' => $booking->voucher_code,
                'total_amount' => $booking->total_amount,
                'deposit_amount' => $booking->deposit_amount,
            ]);

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'bookings' => $bookings,
            'filters' => [
                'from' => $from,
                'to' => $to,
                'status' => $status,
                'q' => $search,
            ],
            'statusOptions' => $allowedStatuses,
            'timezone' => $timezone,
        ]);
    }

    private function validDateOrDefault(mixed $value, string $default): string
    {
        if (! is_string($value)) {
            return $default;
        }

        $parsed = CarbonImmutable::createFromFormat('Y-m-d', $value);
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            return $default;
        }

        return $value;
    }

    public function complete(Request $request, Booking $booking, CompleteBookingAction $action): RedirectResponse
    {
        try {
            $result = $action->execute($booking->booking_code, $request->user()?->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        $message = $result['points_awarded'] > 0
            ? "Đã hoàn thành đơn {$booking->booking_code} và cộng {$result['points_awarded']} điểm tích lũy."
            : "Đã hoàn thành đơn {$booking->booking_code}.";

        return back()->with('success', $message);
    }

    public function noShow(Request $request, Booking $booking, MarkNoShowAction $action): RedirectResponse
    {
        try {
            $action->execute($booking->booking_code, $request->user()?->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        return back()->with('success', "Đã đánh dấu không đến cho đơn {$booking->booking_code}.");
    }
}
