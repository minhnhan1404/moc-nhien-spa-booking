<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Mail\BookingConfirmedMail;
use App\Models\Business;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StaffProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminServiceCatalogAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_role_authorization_for_services_and_settings(): void
    {
        $customer = User::factory()->create(['role' => UserRole::Customer]);
        $staff = User::factory()->create(['role' => UserRole::Staff]);
        $service = Service::query()->firstOrFail();

        $this->actingAs($customer)->get('/admin/services')->assertForbidden();
        $this->actingAs($customer)->get('/admin/settings')->assertForbidden();

        $this->actingAs($staff)->get('/admin/services')->assertOk();
        $this->actingAs($staff)->get('/admin/settings')->assertOk();
        $this->actingAs($staff)->put('/admin/settings', ['name' => 'Hack'])->assertForbidden();
        $this->actingAs($staff)->post('/admin/services', ['name' => 'Hack'])->assertForbidden();
        $this->actingAs($staff)->patch("/admin/services/{$service->id}/status", ['status' => 'hidden'])->assertForbidden();
        $this->actingAs($staff)->post("/admin/services/{$service->id}/duplicate")->assertForbidden();
        $this->actingAs($staff)->post('/admin/service-categories', ['name' => 'Cat'])->assertForbidden();
    }

    public function test_owner_crud_category_service_and_validation_rules(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->actingAs($owner)->post('/admin/service-categories', [
            'name' => 'Trị liệu đầu',
            'sort_order' => 1,
        ])->assertRedirect();

        $category = ServiceCategory::query()->where('slug', 'tri-lieu-dau')->firstOrFail();

        // Invalid percent deposit > 100
        $this->actingAs($owner)->post('/admin/services', [
            'name' => 'Test Percent',
            'duration_minutes' => 60,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 10,
            'price' => 300000,
            'surcharge_amount' => 0,
            'deposit_type' => 'percent',
            'deposit_value' => 120,
            'status' => 'active',
        ])->assertSessionHasErrors('deposit_value');

        // Invalid fixed deposit > price + surcharge
        $this->actingAs($owner)->post('/admin/services', [
            'name' => 'Test Fixed',
            'duration_minutes' => 60,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 10,
            'price' => 200000,
            'surcharge_amount' => 50000,
            'deposit_type' => 'fixed',
            'deposit_value' => 300000,
            'status' => 'active',
        ])->assertSessionHasErrors('deposit_value');

        // Non-image upload rejected
        $this->actingAs($owner)->post('/admin/services', [
            'name' => 'Test Bad File',
            'duration_minutes' => 60,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 10,
            'price' => 200000,
            'surcharge_amount' => 0,
            'deposit_type' => 'fixed',
            'deposit_value' => 50000,
            'status' => 'active',
            'image' => UploadedFile::fake()->create('malware.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('image');

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);

        // Valid service creation with image upload
        $this->actingAs($owner)->post('/admin/services', [
            'category_id' => $category->id,
            'code' => 'goi-vip',
            'name' => 'Gội Đầu Thảo Mộc VIP',
            'short_description' => 'Thư giãn chuyên sâu 75 phút',
            'duration_minutes' => 75,
            'buffer_before_minutes' => 5,
            'buffer_after_minutes' => 15,
            'price' => 450000,
            'surcharge_amount' => 50000,
            'deposit_type' => 'fixed',
            'deposit_value' => 150000,
            'status' => 'active',
            'sort_order' => 2,
            'image' => UploadedFile::fake()->createWithContent('spa.png', $pngBytes),
        ])->assertRedirect();

        $created = Service::query()->where('code', 'GOI-VIP')->firstOrFail();
        $this->assertTrue($created->is_active);
        $this->assertNotNull($created->image_path);
        Storage::disk('public')->assertExists($created->image_path);
    }

    public function test_duplicate_creates_hidden_service_with_unique_code(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $service = Service::query()->firstOrFail();
        $service->update(['code' => 'SVC-01']);

        $this->actingAs($owner)->post("/admin/services/{$service->id}/duplicate")->assertRedirect();

        $copy = Service::query()->where('id', '!=', $service->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame('hidden', $copy->status);
        $this->assertFalse($copy->is_active);
        $this->assertNotSame($service->code, $copy->code);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('services', fn ($items) => ! collect($items)->pluck('id')->contains($copy->id))
        );
    }

    public function test_hidden_service_cannot_be_booked_and_old_booking_keeps_snapshot(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();

        $originalName = $service->name;
        $originalPrice = $service->price;
        $originalDeposit = $service->computeDepositAmount();

        $booking = (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addDays(2)->setTime(9, 0),
            'customer_name' => 'Khách Snapshot',
            'customer_phone' => '0901234567',
        ]);

        $this->assertSame($originalName, $booking->service_name_snapshot);
        $this->assertSame($originalPrice, $booking->service_unit_price_snapshot);
        $this->assertSame($originalDeposit, $booking->service_deposit_snapshot);

        // Hide and change service price/name
        $this->actingAs($owner)->patch("/admin/services/{$service->id}/status", [
            'status' => 'hidden',
        ])->assertRedirect();

        $service->update([
            'name' => 'Tên Mới Đã Đổi',
            'price' => 999000,
        ]);

        // Old booking snapshot stays intact
        $booking->refresh();
        $this->assertSame($originalName, $booking->service_name_snapshot);
        $this->assertSame($originalPrice, $booking->service_unit_price_snapshot);

        // Hidden service missing from public home
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('services', fn ($items) => ! collect($items)->pluck('id')->contains($service->id))
        );

        // CreateBookingAction rejects hidden service
        $this->expectException(ModelNotFoundException::class);
        (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addDays(3)->setTime(9, 0),
            'customer_name' => 'Khách Mới',
            'customer_phone' => '0901234568',
        ]);
    }

    public function test_owner_updates_business_settings_applied_to_hold_and_emails(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->actingAs($owner)->put('/admin/settings', [
            'name' => 'Mộc Nhiên Spa',
            'tagline' => 'Dưỡng Sinh Thảo Mộc',
            'address' => '123 Đường Hoa Sứ, Phú Nhuận, TP.HCM',
            'phone' => '028 3822 9999',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'policy_text' => 'Hủy trước 24h hoàn 100%',
            'booking_advance_days' => 21,
            'slot_interval_minutes' => 30,
            'hold_minutes' => 25,
            'max_bookings_per_staff_slot' => 1,
            'allow_staff_selection' => true,
            'guide_before_booking' => 'Vui lòng đến trước 10 phút.',
            'guide_after_booking' => 'Mang theo mã đặt lịch.',
        ])->assertRedirect();

        $business = Business::query()->firstOrFail();
        $this->assertSame('123 Đường Hoa Sứ, Phú Nhuận, TP.HCM', $business->address);
        $this->assertSame(25, $business->hold_minutes);
        $this->assertSame(21, $business->booking_advance_days);

        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $before = CarbonImmutable::now('UTC');
        $booking = (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addDays(2)->setTime(10, 0),
            'customer_name' => 'Khách Setting',
            'customer_phone' => '0901234567',
            'customer_email' => 'setting@yahoo.com',
        ]);

        $holdMinutesActual = (int) round($before->diffInMinutes($booking->hold_expires_at, false));
        $this->assertGreaterThanOrEqual(24, $holdMinutesActual);
        $this->assertLessThanOrEqual(26, $holdMinutesActual);

        $booking->load(['business', 'service', 'staffProfile']);
        $html = (new BookingConfirmedMail($booking, 0))->render();
        $this->assertStringContainsString('123 Đường Hoa Sứ, Phú Nhuận, TP.HCM', $html);
        $this->assertStringContainsString('028 3822 9999', $html);
    }

    public function test_no_delete_route_exists_for_services(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $service = Service::query()->firstOrFail();

        $response = $this->actingAs($owner)->delete("/admin/services/{$service->id}");
        $this->assertContains($response->getStatusCode(), [404, 405]);
    }
}
