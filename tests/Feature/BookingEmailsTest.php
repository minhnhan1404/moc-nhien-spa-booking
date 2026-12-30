<?php

namespace Tests\Feature;

use App\Actions\Booking\CancelBookingAction;
use App\Actions\Booking\CreateBookingAction;
use App\Actions\Payment\PayBookingDepositAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\VoucherDiscountType;
use App\Jobs\GenerateReceiptPdfJob;
use App\Jobs\SendBookingCancelledMailJob;
use App\Jobs\SendBookingConfirmedMailJob;
use App\Jobs\SendBookingReminderJob;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReminderMail;
use App\Models\Booking;
use App\Models\Business;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\User;
use App\Models\Voucher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class BookingEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createBooking(
        CarbonImmutable $startAtUtc,
        ?string $email = 'khach@yahoo.com',
        ?int $userId = null,
        ?string $voucherCode = null,
        bool $payDeposit = false,
    ): Booking {
        $service = Service::query()->orderBy('id')->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();

        $booking = (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startAtUtc,
            'customer_name' => 'Nguyễn Lan Anh',
            'customer_phone' => '0901234567',
            'customer_email' => $email,
            'user_id' => $userId,
            'voucher_code' => $voucherCode,
        ]);

        if ($payDeposit && $booking->status === BookingStatus::PendingPayment) {
            app(PayBookingDepositAction::class)->execute($booking->booking_code, 'pay-' . $booking->booking_code);
            $booking->refresh();
        }

        return $booking;
    }

    public function test_confirmed_mail_includes_voucher_remaining_amount_signed_url_and_deduplicates(): void
    {
        Storage::fake('local');
        Mail::fake();

        $booking = $this->createBooking(
            CarbonImmutable::now('UTC')->addDays(2)->setTime(7, 0),
            'lananh@yahoo.com',
            null,
            'CHAO10',
            true
        );

        $paidDeposit = (int) $booking->payments()
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');
        $remaining = max(0, $booking->total_amount - $paidDeposit);

        Storage::disk('local')->put("receipts/{$booking->booking_code}.pdf", '%PDF-1.4 receipt');

        (new SendBookingConfirmedMailJob($booking->id))->handle();
        (new SendBookingConfirmedMailJob($booking->id))->handle();

        Mail::assertSent(BookingConfirmedMail::class, 1);
        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($booking, $remaining): bool {
            $html = $mail->render();

            return $mail->hasTo('lananh@yahoo.com')
                && str_contains($html, $booking->booking_code)
                && str_contains($html, 'CHAO10')
                && str_contains($html, number_format($booking->subtotal_amount, 0, ',', '.') . 'đ')
                && str_contains($html, number_format($booking->discount_amount, 0, ',', '.') . 'đ')
                && str_contains($html, number_format($remaining, 0, ',', '.') . 'đ')
                && str_contains($html, 'signature=')
                && count($mail->attachments()) === 1;
        });

        $this->assertSame(
            1,
            NotificationLog::query()->where('booking_id', $booking->id)->where('type', 'receipt')->count()
        );
    }

    public function test_zero_due_booking_still_queues_confirmed_mail_chain(): void
    {
        $business = Business::query()->firstOrFail();
        Voucher::query()->create([
            'business_id' => $business->id,
            'code' => 'FREE100',
            'name' => 'Miễn phí 100%',
            'discount_type' => VoucherDiscountType::Percent,
            'discount_value' => 100,
            'max_discount_amount' => null,
            'min_order_amount' => 0,
            'usage_limit' => 5,
            'per_user_limit' => 1,
            'min_tier' => null,
            'is_active' => true,
        ]);

        Bus::fake([GenerateReceiptPdfJob::class, SendBookingConfirmedMailJob::class]);

        $booking = $this->createBooking(
            CarbonImmutable::now('UTC')->addDays(3)->setTime(8, 0),
            'vip@yahoo.com',
            null,
            'FREE100',
            false
        );

        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(0, $booking->deposit_amount);

        Bus::assertChained([
            GenerateReceiptPdfJob::class,
            SendBookingConfirmedMailJob::class,
        ]);
    }

    public function test_cancelled_mail_sent_for_guest_and_member_with_refund_and_zero_refund_and_deduplicates(): void
    {
        Queue::fake([SendBookingCancelledMailJob::class]);

        $member = User::factory()->create(['email_verified_at' => now()]);
        $guestBooking = $this->createBooking(
            CarbonImmutable::now('UTC')->addDays(3)->setTime(9, 0),
            'guest@yahoo.com',
            null,
            null,
            true
        );
        $memberUnpaid = $this->createBooking(
            CarbonImmutable::now('UTC')->addDays(3)->setTime(11, 0),
            'member@yahoo.com',
            $member->id,
            null,
            false
        );

        app(CancelBookingAction::class)->execute($guestBooking->booking_code, 'Bận công tác');
        app(CancelBookingAction::class)->execute($memberUnpaid->booking_code, 'Đổi kế hoạch');

        Queue::assertPushed(SendBookingCancelledMailJob::class, function (SendBookingCancelledMailJob $job) use ($guestBooking): bool {
            return $job->bookingId === $guestBooking->id;
        });
        Queue::assertPushed(SendBookingCancelledMailJob::class, function (SendBookingCancelledMailJob $job) use ($memberUnpaid): bool {
            return $job->bookingId === $memberUnpaid->id;
        });

        Mail::fake();
        (new SendBookingCancelledMailJob($guestBooking->id, 'Bận công tác'))->handle();
        (new SendBookingCancelledMailJob($guestBooking->id, 'Bận công tác'))->handle();
        (new SendBookingCancelledMailJob($memberUnpaid->id, 'Đổi kế hoạch'))->handle();

        Mail::assertSent(BookingCancelledMail::class, 2);
        Mail::assertSent(BookingCancelledMail::class, function (BookingCancelledMail $mail) use ($guestBooking): bool {
            $html = $mail->render();

            return $mail->hasTo('guest@yahoo.com')
                && str_contains($html, $guestBooking->booking_code)
                && str_contains($html, number_format($guestBooking->deposit_amount, 0, ',', '.') . 'đ')
                && str_contains($html, 'Bận công tác');
        });
        Mail::assertSent(BookingCancelledMail::class, function (BookingCancelledMail $mail) use ($memberUnpaid): bool {
            $html = $mail->render();

            return $mail->hasTo('member@yahoo.com')
                && str_contains($html, $memberUnpaid->booking_code)
                && str_contains($html, '0đ');
        });

        $this->assertSame(
            1,
            NotificationLog::query()->where('booking_id', $guestBooking->id)->where('type', 'cancelled')->count()
        );
        $this->assertSame(
            1,
            NotificationLog::query()->where('booking_id', $memberUnpaid->id)->where('type', 'cancelled')->count()
        );
    }

    public function test_missing_email_does_not_queue_mail_or_throw(): void
    {
        $business = Business::query()->firstOrFail();
        Voucher::query()->create([
            'business_id' => $business->id,
            'code' => 'ZEROEMAIL',
            'name' => 'Miễn phí 100%',
            'discount_type' => VoucherDiscountType::Percent,
            'discount_value' => 100,
            'min_order_amount' => 0,
            'is_active' => true,
        ]);

        Bus::fake([GenerateReceiptPdfJob::class, SendBookingConfirmedMailJob::class]);
        Queue::fake([SendBookingCancelledMailJob::class]);

        $zeroBooking = $this->createBooking(
            CarbonImmutable::now('UTC')->addDays(2)->setTime(10, 0),
            null,
            null,
            'ZEROEMAIL',
            false
        );

        Bus::assertNotDispatched(SendBookingConfirmedMailJob::class);

        $paidBooking = $this->createBooking(
            CarbonImmutable::now('UTC')->addDays(3)->setTime(13, 0),
            null,
            null,
            null,
            true
        );

        app(CancelBookingAction::class)->execute($paidBooking->booking_code, 'Không có email');
        Queue::assertNotPushed(SendBookingCancelledMailJob::class);

        $this->assertSame(BookingStatus::Confirmed, $zeroBooking->fresh()->status);
        $this->assertSame(BookingStatus::Cancelled, $paidBooking->fresh()->status);
    }

    public function test_reminder_mail_has_signed_url_remaining_amount_deduplicates_and_skips_non_confirmed(): void
    {
        Mail::fake();

        $confirmed = $this->createBooking(
            CarbonImmutable::now('UTC')->addHours(24),
            'remind@yahoo.com',
            null,
            null,
            true
        );
        $cancelled = $this->createBooking(
            CarbonImmutable::now('UTC')->addHours(2),
            'cancel@yahoo.com',
            null,
            null,
            false
        );
        app(CancelBookingAction::class)->execute($cancelled->booking_code, 'Hủy trước khi nhắc');

        $paidDeposit = (int) Payment::query()
            ->where('booking_id', $confirmed->id)
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');
        $remaining = max(0, $confirmed->total_amount - $paidDeposit);

        (new SendBookingReminderJob($confirmed->id, 'reminder_24h'))->handle();
        (new SendBookingReminderJob($confirmed->id, 'reminder_24h'))->handle();
        (new SendBookingReminderJob($cancelled->id, 'reminder_2h'))->handle();

        Mail::assertSent(BookingReminderMail::class, 1);
        Mail::assertSent(BookingReminderMail::class, function (BookingReminderMail $mail) use ($confirmed, $remaining): bool {
            $html = $mail->render();

            return $mail->hasTo('remind@yahoo.com')
                && str_contains($html, $confirmed->booking_code)
                && str_contains($html, 'signature=')
                && str_contains($html, number_format($remaining, 0, ',', '.') . 'đ');
        });
    }

    public function test_rolled_back_cancel_transaction_does_not_dispatch_cancelled_mail(): void
    {
        Queue::fake([SendBookingCancelledMailJob::class]);

        $booking = $this->createBooking(
            CarbonImmutable::now('UTC')->addDays(2)->setTime(14, 0),
            'rollback@yahoo.com',
            null,
            null,
            true
        );

        try {
            DB::transaction(function () use ($booking): void {
                app(CancelBookingAction::class)->execute($booking->booking_code, 'Sẽ rollback');
                throw new RuntimeException('Simulated failure');
            });
        } catch (RuntimeException) {
            // Expected rollback.
        }

        Queue::assertNotPushed(SendBookingCancelledMailJob::class);
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }
}
