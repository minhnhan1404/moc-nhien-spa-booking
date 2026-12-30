<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
use App\Actions\Payment\PayBookingDepositAction;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RescheduleBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-30 03:00:00', 'UTC'));
        $this->seed();
        // Relative-hour reschedule tests must pass at any clock hour.
        \App\Models\BusinessHour::query()->update(['is_open' => true, 'open_time' => '00:00:00', 'close_time' => '23:59:00']);
        \App\Models\StaffSchedule::query()->update(['is_working' => true, 'start_time' => '00:00:00', 'end_time' => '23:59:00']);
    }

    private function createBookingHoursFromNow(int $hours, ?StaffProfile $staff = null, bool $confirmed = true): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff ??= StaffProfile::query()->orderBy('id')->firstOrFail();

        $booking = (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addHours($hours)->startOfMinute(),
            'customer_name' => 'Khách Đổi Lịch',
            'customer_phone' => '0901234567',
        ]);

        if ($confirmed) {
            app(PayBookingDepositAction::class)->execute($booking->booking_code, 'pay-' . $booking->booking_code);
            $booking->refresh();
        }

        return $booking;
    }

    private function rescheduleUrl(Booking $booking, int $minutesValid = 15): string
    {
        return URL::temporarySignedRoute(
            'bookings.reschedule',
            now('UTC')->addMinutes($minutesValid),
            ['booking' => $booking->booking_code]
        );
    }

    public function test_reschedules_confirmed_booking_atomically_to_new_slot_and_staff(): void
    {
        $staff = StaffProfile::query()->orderBy('id')->get();
        $oldStaff = $staff[0];
        $newStaff = $staff[1];

        $booking = $this->createBookingHoursFromNow(30, $oldStaff, true);
        $newStartUtc = CarbonImmutable::now('UTC')->addHours(48)->setTime(9, 0)->startOfMinute();

        $response = $this->post($this->rescheduleUrl($booking), [
            'staff_profile_id' => $newStaff->id,
            'start_at_utc' => $newStartUtc->toIso8601String(),
            'reason' => 'Đổi sang buổi chiều',
        ]);

        $response->assertRedirect();
        $fresh = $booking->fresh();
        $this->assertSame(BookingStatus::Confirmed, $fresh->status);
        $this->assertSame($newStaff->id, $fresh->staff_profile_id);
        $this->assertTrue($fresh->start_at_utc->equalTo($newStartUtc));
        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $booking->id,
            'from_status' => BookingStatus::Confirmed->value,
            'to_status' => BookingStatus::Confirmed->value,
        ]);
        $this->assertSame(
            1,
            $booking->statusLogs()->where('reason', 'like', 'rescheduled:%')->count()
        );
    }

    public function test_rejects_second_reschedule_when_max_reschedules_reached(): void
    {
        $booking = $this->createBookingHoursFromNow(30, null, true);
        $firstNewStart = CarbonImmutable::now('UTC')->addHours(48)->setTime(7, 0);
        $secondNewStart = CarbonImmutable::now('UTC')->addHours(72)->setTime(8, 0);

        $this->post($this->rescheduleUrl($booking), [
            'staff_profile_id' => $booking->staff_profile_id,
            'start_at_utc' => $firstNewStart->toIso8601String(),
        ])->assertRedirect();

        $second = $this->post($this->rescheduleUrl($booking), [
            'staff_profile_id' => $booking->staff_profile_id,
            'start_at_utc' => $secondNewStart->toIso8601String(),
        ]);

        $second->assertSessionHasErrors('reschedule');
        $this->assertTrue($booking->fresh()->start_at_utc->equalTo($firstNewStart));
    }

    public function test_rejects_reschedule_under_12_hours_before_appointment(): void
    {
        $booking = $this->createBookingHoursFromNow(8, null, true);
        $originalStart = $booking->start_at_utc;
        $newStart = CarbonImmutable::now('UTC')->addHours(36)->setTime(7, 0);

        $response = $this->post($this->rescheduleUrl($booking), [
            'staff_profile_id' => $booking->staff_profile_id,
            'start_at_utc' => $newStart->toIso8601String(),
        ]);

        $response->assertSessionHasErrors('reschedule');
        $this->assertTrue($booking->fresh()->start_at_utc->equalTo($originalStart));
    }

    public function test_rejects_reschedule_into_overlapping_slot_and_keeps_old_slot(): void
    {
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();
        $booking = $this->createBookingHoursFromNow(30, $staff, true);
        $originalStart = $booking->start_at_utc;

        $conflictStart = CarbonImmutable::now('UTC')->addHours(50)->setTime(7, 0);
        (new CreateBookingAction())->execute([
            'service_id' => $booking->service_id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $conflictStart,
            'customer_name' => 'Khách Đang Giữ',
            'customer_phone' => '0909999888',
        ]);

        $response = $this->post($this->rescheduleUrl($booking), [
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $conflictStart->addMinutes(30)->toIso8601String(),
        ]);

        $response->assertSessionHasErrors('reschedule');
        $this->assertTrue($booking->fresh()->start_at_utc->equalTo($originalStart));
    }

    public function test_rejects_reschedule_for_non_confirmed_bookings(): void
    {
        $pending = $this->createBookingHoursFromNow(30, null, false);
        $newStart = CarbonImmutable::now('UTC')->addHours(48)->setTime(7, 0);

        $this->post($this->rescheduleUrl($pending), [
            'staff_profile_id' => $pending->staff_profile_id,
            'start_at_utc' => $newStart->toIso8601String(),
        ])->assertSessionHasErrors('reschedule');
    }

    public function test_missing_or_expired_signature_returns_403(): void
    {
        $booking = $this->createBookingHoursFromNow(30, null, true);
        $payload = [
            'staff_profile_id' => $booking->staff_profile_id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addHours(48)->toIso8601String(),
        ];

        $this->post("/bookings/{$booking->booking_code}/reschedule", $payload)->assertForbidden();
        $this->post($this->rescheduleUrl($booking, -1), $payload)->assertForbidden();
    }

    public function test_signed_reschedule_slots_endpoint_excludes_own_booking(): void
    {
        $booking = $this->createBookingHoursFromNow(30, null, true);
        $tz = 'Asia/Ho_Chi_Minh';
        $dateKey = $booking->start_at_utc->setTimezone($tz)->toDateString();

        $baseSignedUrl = URL::temporarySignedRoute(
            'bookings.reschedule-slots',
            now('UTC')->addMinutes(15),
            ['booking' => $booking->booking_code]
        );
        $slotsUrl = "{$baseSignedUrl}&date={$dateKey}&staff_id={$booking->staff_profile_id}";

        $this->getJson($slotsUrl)
            ->assertOk()
            ->assertJsonStructure(['slots']);

        $this->getJson("/bookings/{$booking->booking_code}/reschedule-slots?date={$dateKey}")
            ->assertForbidden();
    }
}
