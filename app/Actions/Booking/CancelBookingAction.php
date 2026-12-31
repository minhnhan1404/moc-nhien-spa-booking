<?php

namespace App\Actions\Booking;

use App\Actions\Payment\IssueRefundAction;
use App\Enums\BookingStatus;
use App\Events\SlotReleased;
use App\Jobs\SendBookingCancelledMailJob;
use App\Models\Booking;
use App\Models\StaffProfile;
use App\Models\Voucher;
use App\Services\CancellationPolicyService;
use App\Services\VoucherService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CancelBookingAction
{
    public function __construct(
        private readonly CancellationPolicyService $policyService,
        private readonly IssueRefundAction $issueRefundAction,
    ) {}

    /**
     * @return array{booking: Booking, refund_amount: int, refund_percent: int, rule_label: string}
     */
    public function execute(string $bookingCode, ?string $reason = null, ?int $changedBy = null): array
    {
        // Read staff_profile_id and voucher_id outside transaction for canonical lock order:
        // staff_profiles -> vouchers -> bookings.
        $lookup = Booking::query()
            ->where('booking_code', $bookingCode)
            ->firstOrFail(['id', 'staff_profile_id', 'voucher_id']);

        return DB::transaction(function () use ($lookup, $reason, $changedBy): array {
            StaffProfile::query()
                ->whereKey($lookup->staff_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lookup->voucher_id !== null) {
                Voucher::query()->whereKey($lookup->voucher_id)->lockForUpdate()->first();
            }

            $booking = Booking::query()
                ->with('business')
                ->whereKey($lookup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($booking->status, [BookingStatus::PendingPayment, BookingStatus::Confirmed], true)) {
                throw new RuntimeException("Không thể hủy đơn ở trạng thái {$booking->status->value}.");
            }

            $fromStatus = $booking->status;
            $refundableBalance = $fromStatus === BookingStatus::Confirmed
                ? $this->issueRefundAction->refundableBalance($booking)
                : 0;

            $evaluation = $this->policyService->evaluate($booking, $refundableBalance);
            $refundAmount = $fromStatus === BookingStatus::Confirmed ? $evaluation['refund_amount'] : 0;

            if ($refundAmount > 0) {
                $this->issueRefundAction->execute(
                    $booking,
                    $refundAmount,
                    "refund:{$booking->booking_code}",
                    $reason
                );
            }

            $booking->update([
                'status' => BookingStatus::Cancelled,
                'hold_expires_at' => null,
            ]);

            if ($booking->voucher_id !== null) {
                app(VoucherService::class)->releaseForBooking($booking, CarbonImmutable::now('UTC'));
            }

            $logReason = trim(($reason ? "{$reason} · " : '') . "Hoàn cọc: {$refundAmount}đ ({$evaluation['refund_percent']}%)");
            $booking->statusLogs()->create([
                'from_status' => $fromStatus->value,
                'to_status' => BookingStatus::Cancelled->value,
                'reason' => $logReason,
                'changed_by' => $changedBy,
            ]);

            $timezone = $booking->business?->timezone ?: 'Asia/Ho_Chi_Minh';
            DB::afterCommit(static function () use ($booking, $timezone, $reason): void {
                SlotReleased::dispatch(
                    $booking->staff_profile_id,
                    $booking->start_at_utc,
                    $booking->end_at_utc,
                    $timezone
                );

                if (! empty($booking->customer_email)) {
                    SendBookingCancelledMailJob::dispatch($booking->id, $reason);
                }

                app(\App\Services\AdminNotificationService::class)->record(
                    $booking->business_id,
                    'booking_cancelled',
                    "Đơn {$booking->booking_code} đã hủy",
                    "{$booking->customer_name} đã hủy lịch hẹn.",
                    $booking->id,
                    "/admin/bookings?q={$booking->booking_code}",
                    "booking_cancelled:{$booking->id}"
                );
            });

            return [
                'booking' => $booking->fresh(),
                'refund_amount' => $refundAmount,
                'refund_percent' => $evaluation['refund_percent'],
                'rule_label' => $evaluation['rule_label'],
            ];
        });
    }
}
