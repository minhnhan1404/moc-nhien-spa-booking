<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\AdminRescheduleBookingAction;
use App\Actions\Admin\RecordBalancePaymentAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Business;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

class BookingManagementController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->firstOrFail();
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';
        $nowLocal = CarbonImmutable::now($timezone);

        $requestedView = (string) $request->query('view', 'list');
        $view = in_array($requestedView, ['list', 'day', 'week'], true) ? $requestedView : 'list';

        $dateStr = (string) $request->query('date', $nowLocal->toDateString());
        $parsedDate = CarbonImmutable::createFromFormat('Y-m-d', $dateStr);
        $anchorLocal = ($parsedDate !== false && $parsedDate->format('Y-m-d') === $dateStr)
            ? $parsedDate->startOfDay()
            : $nowLocal->startOfDay();
        $selectedDate = $anchorLocal->toDateString();

        $allowedStatuses = array_map(static fn (BookingStatus $s): string => $s->value, BookingStatus::cases());
        $requestedStatus = (string) $request->query('status', '');
        $status = in_array($requestedStatus, $allowedStatuses, true) ? $requestedStatus : '';

        $staffFilter = is_numeric($request->query('staff_profile_id')) ? (int) $request->query('staff_profile_id') : null;
        $search = trim((string) $request->query('q', ''));
        if (mb_strlen($search) > 64) {
            $search = mb_substr($search, 0, 64);
        }

        $query = Booking::query()
            ->where('business_id', $business->id)
            ->with([
                'service:id,name,duration_minutes',
                'staffProfile:id,name,initials',
                'payments:id,booking_id,type,status,amount,provider,paid_at_utc',
                'statusLogs' => fn ($q) => $q->latest('id')->limit(10),
            ])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($staffFilter !== null, fn ($q) => $q->where('staff_profile_id', $staffFilter))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('booking_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            });

        $weekDays = [];
        if ($view === 'day') {
            $fromUtc = $anchorLocal->startOfDay()->utc();
            $toUtc = $anchorLocal->endOfDay()->utc();
            $query->whereBetween('start_at_utc', [$fromUtc, $toUtc])->orderBy('start_at_utc');
        } elseif ($view === 'week') {
            $weekStartLocal = $anchorLocal->startOfWeek();
            $weekEndLocal = $weekStartLocal->addDays(6)->endOfDay();
            $query->whereBetween('start_at_utc', [$weekStartLocal->utc(), $weekEndLocal->utc()])->orderBy('start_at_utc');
            for ($i = 0; $i < 7; $i++) {
                $d = $weekStartLocal->addDays($i);
                $weekDays[] = [
                    'date' => $d->toDateString(),
                    'label' => $d->format('d/m'),
                    'dow' => ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][$d->dayOfWeek],
                ];
            }
        } else {
            $query->orderByDesc('start_at_utc');
        }

        $transform = static function (Booking $booking) use ($timezone): array {
            $depositPaid = 0;
            $balancePaid = 0;
            $refundPaid = 0;

            foreach ($booking->payments as $p) {
                if ($p->status !== PaymentStatus::Succeeded) {
                    continue;
                }
                if ($p->type === PaymentType::Deposit) {
                    $depositPaid += (int) $p->amount;
                } elseif ($p->type === PaymentType::Balance) {
                    $balancePaid += (int) $p->amount;
                } elseif ($p->type === PaymentType::Refund) {
                    $refundPaid += (int) $p->amount;
                }
            }

            $netPaid = $depositPaid + $balancePaid - $refundPaid;
            $remainingAmount = max(0, (int) $booking->total_amount - $netPaid);
            $startLocal = CarbonImmutable::instance($booking->start_at_utc)->setTimezone($timezone);

            return [
                'id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'service_id' => $booking->service_id,
                'service_name' => $booking->service_name_snapshot ?: ($booking->service?->name ?? '—'),
                'duration_minutes' => (int) ($booking->service_duration_snapshot ?: ($booking->service?->duration_minutes ?? 60)),
                'staff_profile_id' => $booking->staff_profile_id,
                'staff_name' => $booking->staffProfile?->name ?? '—',
                'staff_initials' => $booking->staffProfile?->initials ?? '',
                'customer_name' => $booking->customer_name,
                'customer_phone' => $booking->customer_phone,
                'customer_email' => $booking->customer_email,
                'date_local' => $startLocal->toDateString(),
                'time_local' => $startLocal->format('H:i'),
                'start_at_local' => $startLocal->format('H:i d/m/Y'),
                'start_at_input' => $startLocal->format('Y-m-d\TH:i'),
                'status' => $booking->status->value,
                'subtotal_amount' => (int) ($booking->subtotal_amount ?? $booking->total_amount),
                'discount_amount' => (int) ($booking->discount_amount ?? 0),
                'voucher_code' => $booking->voucher_code,
                'total_amount' => (int) $booking->total_amount,
                'deposit_amount' => (int) $booking->deposit_amount,
                'deposit_paid' => $depositPaid,
                'balance_paid' => $balancePaid,
                'refund_paid' => $refundPaid,
                'remaining_amount' => $remainingAmount,
                'internal_note' => $booking->internal_note ?? '',
                'status_logs' => $booking->statusLogs->map(fn ($log): array => [
                    'id' => $log->id,
                    'from_status' => $log->from_status,
                    'to_status' => $log->to_status,
                    'reason' => $log->reason,
                    'at_local' => $log->created_at
                        ? CarbonImmutable::instance($log->created_at)->setTimezone($timezone)->format('H:i d/m/Y')
                        : '',
                ])->values()->all(),
            ];
        };

        if ($view === 'list') {
            $bookings = $query->paginate(15)->withQueryString()->through($transform);
        } else {
            $bookings = [
                'data' => $query->limit(200)->get()->map($transform)->values()->all(),
                'links' => [],
                'total' => 0,
            ];
        }

        $staffProfiles = StaffProfile::query()
            ->where('business_id', $business->id)
            ->with('services:id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'initials'])
            ->map(fn (StaffProfile $st): array => [
                'id' => $st->id,
                'name' => $st->name,
                'initials' => $st->initials,
                'service_ids' => $st->services->pluck('id')->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Bookings/Index', [
            'view' => $view,
            'selectedDate' => $selectedDate,
            'weekDays' => $weekDays,
            'bookings' => $bookings,
            'staffProfiles' => $staffProfiles,
            'statusOptions' => $allowedStatuses,
            'filters' => [
                'view' => $view,
                'date' => $selectedDate,
                'status' => $status,
                'staff_profile_id' => $staffFilter ? (string) $staffFilter : '',
                'q' => $search,
            ],
            'canManage' => $request->user()?->role === UserRole::Owner,
            'timezone' => $timezone,
        ]);
    }

    public function reschedule(Request $request, Booking $booking, AdminRescheduleBookingAction $action): RedirectResponse
    {
        $business = Business::query()->findOrFail($booking->business_id);
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';

        $validated = $request->validate([
            'staff_profile_id' => ['required', 'integer', 'exists:staff_profiles,id'],
            'start_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'staff_profile_id.required' => 'Vui lòng chọn chuyên viên.',
            'start_at.required' => 'Vui lòng chọn thời gian hẹn mới.',
        ]);

        $startAtUtc = CarbonImmutable::parse($validated['start_at'], $timezone)->utc();

        try {
            $action->execute(
                $booking->id,
                (int) $validated['staff_profile_id'],
                $startAtUtc,
                $validated['reason'] ?? null,
                $request->user()?->id
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['reschedule' => $e->getMessage()]);
        }

        return back()->with('success', "Đã đổi lịch hẹn cho đơn {$booking->booking_code}.");
    }

    public function updateInternalNote(Request $request, Booking $booking): RedirectResponse
    {
        $validated = $request->validate([
            'internal_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $booking->update([
            'internal_note' => $validated['internal_note'] ?? null,
        ]);

        return back()->with('success', "Đã lưu ghi chú nội bộ cho đơn {$booking->booking_code}.");
    }

    public function recordBalance(Request $request, Booking $booking, RecordBalancePaymentAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'method' => ['required', Rule::in(RecordBalancePaymentAction::ALLOWED_METHODS)],
            'amount' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'method.required' => 'Vui lòng chọn phương thức thanh toán.',
            'amount.min' => 'Số tiền phải lớn hơn 0.',
        ]);

        try {
            $payment = $action->execute(
                $booking->id,
                $validated['method'],
                isset($validated['amount']) ? (int) $validated['amount'] : null,
                $validated['idempotency_key'],
                $request->user()?->id,
                $validated['note'] ?? null
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withErrors(['balance' => $e->getMessage()]);
        }

        $formatted = number_format($payment->amount, 0, ',', '.');

        return back()->with('success', "Đã ghi nhận thu {$formatted}đ cho đơn {$booking->booking_code}.");
    }
}
