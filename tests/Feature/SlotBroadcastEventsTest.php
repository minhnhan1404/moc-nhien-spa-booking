<?php

namespace Tests\Feature;

use App\Actions\Booking\CancelBookingAction;
use App\Actions\Booking\CreateBookingAction;
use App\Actions\Booking\RescheduleBookingAction;
use App\Actions\Payment\PayBookingDepositAction;
use App\Actions\Payment\ProcessPaymentWebhookAction;
use App\Events\SlotBooked;
use App\Events\SlotHeld;
use App\Events\SlotReleased;
use App\Models\Booking;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Channel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class SlotBroadcastEventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createBooking(CarbonImmutable $startAtUtc, ?StaffProfile $staff = null): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff ??= StaffProfile::query()->orderBy('id')->firstOrFail();

        return (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startAtUtc,
            'customer_name' => 'Khách Riêng Tư',
            'customer_phone' => '0901234567',
            'customer_email' => 'secret@example.com',
        ]);
    }

    public function test_create_booking_dispatches_slot_held_on_public_channel_without_pii(): void
    {
        Event::fake([SlotHeld::class]);

        // 07:00 UTC = 14:00 GMT+7
        $startAtUtc = CarbonImmutable::now('UTC')->addDays(2)->setTime(7, 0);
        $booking = $this->createBooking($startAtUtc);
        $localDate = $startAtUtc->setTimezone('Asia/Ho_Chi_Minh')->toDateString();

        Event::assertDispatched(SlotHeld::class, function (SlotHeld $event) use ($booking, $localDate): bool {
            $channels = $event->broadcastOn();
            $payload = $event->broadcastWith();
            $json = json_encode($payload);

            return count($channels) === 1
                && $channels[0] instanceof Channel
                && $channels[0]->name === "slots.{$booking->staff_profile_id}.{$localDate}"
                && $payload['staff_profile_id'] === $booking->staff_profile_id
                && $payload['date'] === $localDate
                && $payload['status'] === 'held'
                && isset($payload['start_time'], $payload['end_time'])
                && ! str_contains((string) $json, '0901234567')
                && ! str_contains((string) $json, 'secret@example.com')
                && ! str_contains((string) $json, 'Khách Riêng Tư');
        });
    }

    public function test_webhook_confirm_dispatches_slot_booked(): void
    {
        $startAtUtc = CarbonImmutable::now('UTC')->addDays(2)->setTime(8, 0);
        $booking = $this->createBooking($startAtUtc);
        $localDate = $startAtUtc->setTimezone('Asia/Ho_Chi_Minh')->toDateString();

        Event::fake([SlotBooked::class]);

        app(ProcessPaymentWebhookAction::class)->execute([
            'event_id' => 'evt-broadcast-001',
            'booking_code' => $booking->booking_code,
            'gateway_ref' => 'GW-BROADCAST-001',
            'amount' => $booking->deposit_amount,
            'status' => 'succeeded',
            'provider' => 'mock',
        ]);

        Event::assertDispatched(SlotBooked::class, function (SlotBooked $event) use ($booking, $localDate): bool {
            $channels = $event->broadcastOn();
            $payload = $event->broadcastWith();

            return count($channels) === 1
                && $channels[0]->name === "slots.{$booking->staff_profile_id}.{$localDate}"
                && $payload['staff_profile_id'] === $booking->staff_profile_id
                && $payload['date'] === $localDate
                && $payload['status'] === 'booked';
        });
    }

    public function test_cancel_booking_dispatches_slot_released(): void
    {
        $startAtUtc = CarbonImmutable::now('UTC')->addDays(2)->setTime(9, 0);
        $booking = $this->createBooking($startAtUtc);
        $localDate = $startAtUtc->setTimezone('Asia/Ho_Chi_Minh')->toDateString();

        Event::fake([SlotReleased::class]);

        app(CancelBookingAction::class)->execute($booking->booking_code, 'Đổi kế hoạch');

        Event::assertDispatched(SlotReleased::class, function (SlotReleased $event) use ($booking, $localDate): bool {
            $channels = $event->broadcastOn();
            $payload = $event->broadcastWith();

            return count($channels) === 1
                && $channels[0]->name === "slots.{$booking->staff_profile_id}.{$localDate}"
                && $payload['staff_profile_id'] === $booking->staff_profile_id
                && $payload['date'] === $localDate
                && $payload['status'] === 'available';
        });
    }

    public function test_reschedule_dispatches_slot_released_for_old_and_slot_booked_for_new(): void
    {
        $staff = StaffProfile::query()->orderBy('id')->get();
        $oldStaff = $staff[0];
        $newStaff = $staff[1];

        $oldStartUtc = CarbonImmutable::now('UTC')->addDays(2)->setTime(7, 0);
        $newStartUtc = CarbonImmutable::now('UTC')->addDays(3)->setTime(9, 0);

        $booking = $this->createBooking($oldStartUtc, $oldStaff);
        app(PayBookingDepositAction::class)->execute($booking->booking_code, 'pay-resched-bc-001');

        $oldDate = $oldStartUtc->setTimezone('Asia/Ho_Chi_Minh')->toDateString();
        $newDate = $newStartUtc->setTimezone('Asia/Ho_Chi_Minh')->toDateString();

        Event::fake([SlotReleased::class, SlotBooked::class]);

        app(RescheduleBookingAction::class)->execute(
            $booking->booking_code,
            $newStaff->id,
            $newStartUtc,
            'Đổi lịch test broadcast'
        );

        Event::assertDispatched(SlotReleased::class, function (SlotReleased $event) use ($oldStaff, $oldDate): bool {
            return $event->broadcastOn()[0]->name === "slots.{$oldStaff->id}.{$oldDate}"
                && $event->broadcastWith()['status'] === 'available';
        });

        Event::assertDispatched(SlotBooked::class, function (SlotBooked $event) use ($newStaff, $newDate): bool {
            return $event->broadcastOn()[0]->name === "slots.{$newStaff->id}.{$newDate}"
                && $event->broadcastWith()['status'] === 'booked';
        });
    }
}
