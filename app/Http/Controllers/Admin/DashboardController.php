<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Booking\CompleteBookingAction;
use App\Actions\Booking\MarkNoShowAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingStatusLog;
use App\Models\Business;
use App\Models\Payment;
use App\Models\StaffProfile;
use App\Models\User;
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

        $requestedRange = (string) $request->query('range', '7d');
        $range = in_array($requestedRange, ['7d', '30d', 'month'], true) ? $requestedRange : '7d';

        $revenueFromLocal = match ($range) {
            '30d' => $nowLocal->startOfDay()->subDays(29),
            'month' => $nowLocal->startOfMonth(),
            default => $nowLocal->startOfDay()->subDays(6),
        };
        $revenueToLocal = $nowLocal->endOfDay();

        $seriesPayments = Payment::query()
            ->whereIn('type', [PaymentType::Deposit->value, PaymentType::Refund->value])
            ->where('status', PaymentStatus::Succeeded->value)
            ->whereBetween('paid_at_utc', [$revenueFromLocal->utc(), $revenueToLocal->utc()])
            ->get(['type', 'amount', 'paid_at_utc']);

        $dailyAmounts = [];
        $cursor = $revenueFromLocal;
        while ($cursor->lessThanOrEqualTo($revenueToLocal)) {
            $dailyAmounts[$cursor->toDateString()] = 0;
            $cursor = $cursor->addDay();
        }

        foreach ($seriesPayments as $payment) {
            if ($payment->paid_at_utc === null) {
                continue;
            }
            $dayKey = CarbonImmutable::instance($payment->paid_at_utc)
                ->setTimezone($timezone)
                ->toDateString();
            if (! array_key_exists($dayKey, $dailyAmounts)) {
                continue;
            }
            $delta = $payment->type === PaymentType::Refund ? -(int) $payment->amount : (int) $payment->amount;
            $dailyAmounts[$dayKey] += $delta;
        }

        $revenueSeries = [];
        foreach ($dailyAmounts as $dateKey => $amount) {
            $revenueSeries[] = [
                'date' => $dateKey,
                'label' => CarbonImmutable::createFromFormat('Y-m-d', $dateKey)->format('d/m'),
                'amount' => $amount,
            ];
        }

        $serviceCounts = (clone $rangeBookingQuery)
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->with('service:id,name')
            ->selectRaw('service_id, COUNT(*) as aggregate')
            ->groupBy('service_id')
            ->orderByDesc('aggregate')
            ->get();

        $totalServiceOrders = (int) $serviceCounts->sum('aggregate');
        $topServices = [];
        if ($totalServiceOrders > 0) {
            $topThree = $serviceCounts->take(3);
            $otherCount = (int) $serviceCounts->slice(3)->sum('aggregate');
            foreach ($topThree as $row) {
                $count = (int) $row->aggregate;
                $topServices[] = [
                    'name' => $row->service?->name ?? 'Dịch vụ khác',
                    'count' => $count,
                    'percent' => (int) round(($count / $totalServiceOrders) * 100),
                ];
            }
            if ($otherCount > 0) {
                $topServices[] = [
                    'name' => 'Khác',
                    'count' => $otherCount,
                    'percent' => (int) round(($otherCount / $totalServiceOrders) * 100),
                ];
            }
        }

        $todayStartUtc = $nowLocal->startOfDay()->utc();
        $todayEndUtc = $nowLocal->endOfDay()->utc();
        $yesterdayStartUtc = $nowLocal->subDay()->startOfDay()->utc();
        $yesterdayEndUtc = $nowLocal->subDay()->endOfDay()->utc();

        $bookingsToday = Booking::query()
            ->when($business !== null, fn ($q) => $q->where('business_id', $business->id))
            ->whereBetween('start_at_utc', [$todayStartUtc, $todayEndUtc])
            ->count();
        $bookingsYesterday = Booking::query()
            ->when($business !== null, fn ($q) => $q->where('business_id', $business->id))
            ->whereBetween('start_at_utc', [$yesterdayStartUtc, $yesterdayEndUtc])
            ->count();

        $kpiComparison = [
            'bookings_today' => $bookingsToday,
            'bookings_delta' => $bookingsToday - $bookingsYesterday,
            'customers_total' => User::query()->where('role', UserRole::Customer->value)->count(),
            'staff_active_count' => StaffProfile::query()
                ->when($business !== null, fn ($q) => $q->where('business_id', $business->id))
                ->where('is_active', true)
                ->count(),
        ];

        $recentActivities = BookingStatusLog::query()
            ->with(['booking:id,booking_code,customer_name,service_id', 'booking.service:id,name'])
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(function (BookingStatusLog $log) use ($timezone): array {
                $labelMap = [
                    'pending_payment' => 'Giữ chỗ mới',
                    'confirmed' => 'Đã xác nhận đơn',
                    'completed' => 'Hoàn thành dịch vụ',
                    'cancelled' => 'Đã hủy lịch',
                    'expired' => 'Đơn hết hạn giữ chỗ',
                    'no_show' => 'Khách không đến',
                    'late_payment_review' => 'Cần rà soát thanh toán trễ',
                ];
                $code = $log->booking?->booking_code ?? '—';
                $serviceName = $log->booking?->service?->name;
                $atLocal = $log->created_at
                    ? CarbonImmutable::instance($log->created_at)->setTimezone($timezone)
                    : CarbonImmutable::now($timezone);

                return [
                    'id' => $log->id,
                    'type' => $log->to_status,
                    'title' => ($labelMap[$log->to_status] ?? $log->to_status) . " · {$code}",
                    'subtitle' => $serviceName ?: ($log->reason ?: 'Cập nhật trạng thái'),
                    'at_human' => $atLocal->format('H:i d/m'),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'bookings' => $bookings,
            'filters' => [
                'from' => $from,
                'to' => $to,
                'status' => $status,
                'q' => $search,
            ],
            'range' => $range,
            'revenueSeries' => $revenueSeries,
            'topServices' => $topServices,
            'kpiComparison' => $kpiComparison,
            'recentActivities' => $recentActivities,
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
