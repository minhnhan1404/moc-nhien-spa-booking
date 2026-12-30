<?php

namespace Tests\Feature;

use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Enums\VoucherDiscountType;
use App\Jobs\SendPromoCampaignMailJob;
use App\Mail\PromoCampaignMail;
use App\Models\Booking;
use App\Models\Business;
use App\Models\PromoCampaign;
use App\Models\PromoCampaignLog;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\User;
use App\Models\Voucher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PromoCampaignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function makeUser(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'email_verified_at' => now(),
            'password' => 'Password123!',
        ], array_intersect_key($overrides, array_flip(['name', 'email', 'phone', 'email_verified_at', 'password']))));

        $user->role = $overrides['role'] ?? UserRole::Customer;
        $user->loyalty_points = $overrides['loyalty_points'] ?? 0;
        $user->membership_tier = $overrides['membership_tier'] ?? MembershipTier::Member;
        $user->marketing_opt_in = $overrides['marketing_opt_in'] ?? false;
        $user->marketing_opt_in_at_utc = $overrides['marketing_opt_in_at_utc'] ?? null;
        $user->marketing_unsubscribed_at_utc = $overrides['marketing_unsubscribed_at_utc'] ?? null;
        $user->last_login_at_utc = $overrides['last_login_at_utc'] ?? null;
        $user->save();

        return $user;
    }

    public function test_register_defaults_opt_in_false_and_profile_toggles_without_mass_assign(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name' => 'Khách Mặc Định',
            'phone' => '0901234567',
            'email' => 'default@yahoo.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect('/verify-email');

        $user = User::query()->where('email', 'default@yahoo.com')->firstOrFail();
        $this->assertFalse($user->marketing_opt_in);
        $this->assertNull($user->marketing_opt_in_at_utc);
        $this->assertNotNull($user->last_login_at_utc);

        auth()->logout();

        $this->post('/register', [
            'name' => 'Khách Đồng Ý',
            'phone' => '0901234568',
            'email' => 'optin@yahoo.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'marketing_opt_in' => true,
        ])->assertRedirect('/verify-email');

        $optInUser = User::query()->where('email', 'optin@yahoo.com')->firstOrFail();
        $this->assertTrue($optInUser->marketing_opt_in);
        $this->assertNotNull($optInUser->marketing_opt_in_at_utc);

        $optInUser->email_verified_at = now();
        $optInUser->save();
        $oldLoginAt = CarbonImmutable::now('UTC')->subDays(30)->startOfSecond();
        $optInUser->last_login_at_utc = $oldLoginAt;
        $optInUser->save();

        $this->actingAs($optInUser)->put('/profile', [
            'name' => 'Khách Đồng Ý',
            'phone' => '0901234568',
            'email' => 'optin@yahoo.com',
            'marketing_opt_in' => false,
            'role' => 'owner',
            'last_login_at_utc' => now()->toDateTimeString(),
        ])->assertRedirect();

        $optInUser->refresh();
        $this->assertFalse($optInUser->marketing_opt_in);
        $this->assertNotNull($optInUser->marketing_unsubscribed_at_utc);
        $this->assertSame(UserRole::Customer, $optInUser->role);
        $this->assertSame($oldLoginAt->toIso8601String(), CarbonImmutable::instance($optInUser->last_login_at_utc)->utc()->toIso8601String());
    }

    public function test_login_updates_last_login_at_utc(): void
    {
        $user = $this->makeUser([
            'email' => 'login@yahoo.com',
            'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(40),
        ]);

        $this->post('/login', [
            'email' => 'login@yahoo.com',
            'password' => 'Password123!',
        ])->assertRedirect('/my-bookings');

        $this->assertTrue(
            CarbonImmutable::instance($user->fresh()->last_login_at_utc)->greaterThan(CarbonImmutable::now('UTC')->subMinutes(2))
        );
    }

    public function test_audience_filters_only_verified_opted_in_inactive_customers_of_tier(): void
    {
        $eligible = $this->makeUser([
            'email' => 'eligible@yahoo.com',
            'marketing_opt_in' => true,
            'membership_tier' => MembershipTier::Silver,
            'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(20),
        ]);
        $eligibleNullLogin = $this->makeUser([
            'email' => 'nulllogin@yahoo.com',
            'marketing_opt_in' => true,
            'membership_tier' => MembershipTier::Gold,
            'last_login_at_utc' => null,
        ]);

        // Should all be excluded:
        $this->makeUser(['email' => 'owner@spa.test', 'role' => UserRole::Owner, 'marketing_opt_in' => true, 'membership_tier' => MembershipTier::Vip, 'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(30)]);
        $this->makeUser(['email' => 'staff@spa.test', 'role' => UserRole::Staff, 'marketing_opt_in' => true, 'membership_tier' => MembershipTier::Vip, 'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(30)]);
        $this->makeUser(['email' => 'unverified@yahoo.com', 'email_verified_at' => null, 'marketing_opt_in' => true, 'membership_tier' => MembershipTier::Silver, 'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(30)]);
        $this->makeUser(['email' => 'optout@yahoo.com', 'marketing_opt_in' => false, 'membership_tier' => MembershipTier::Silver, 'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(30)]);
        $this->makeUser(['email' => 'recent@yahoo.com', 'marketing_opt_in' => true, 'membership_tier' => MembershipTier::Silver, 'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(3)]);
        $this->makeUser(['email' => 'lowtier@yahoo.com', 'marketing_opt_in' => true, 'membership_tier' => MembershipTier::Member, 'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(30)]);

        // Guest booking email must never be picked up.
        $business = Business::query()->firstOrFail();
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        Booking::query()->create([
            'business_id' => $business->id,
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'booking_code' => 'BK-GUEST-01',
            'customer_name' => 'Khách Vãng Lai',
            'customer_phone' => '0909998887',
            'customer_email' => 'guest-only@yahoo.com',
            'start_at_utc' => CarbonImmutable::now('UTC')->addDay(),
            'end_at_utc' => CarbonImmutable::now('UTC')->addDay()->addHour(),
            'status' => 'confirmed',
            'total_amount' => 300000,
            'deposit_amount' => 100000,
        ]);

        $owner = $this->makeUser(['role' => UserRole::Owner, 'email' => 'boss@spa.test']);

        $this->actingAs($owner)
            ->getJson('/admin/campaigns/preview-count?inactive_days=14&min_tier=silver')
            ->assertOk()
            ->assertJson(['count' => 2]);

        $this->actingAs($owner)->post('/admin/campaigns', [
            'title' => 'Ưu đãi trở lại',
            'subject' => 'Nhớ bạn quá!',
            'body' => 'Ghé spa nhé!',
            'inactive_days' => 14,
            'min_tier' => 'silver',
        ])->assertRedirect();

        $campaign = PromoCampaign::query()->firstOrFail();

        Queue::fake();
        $this->actingAs($owner)->post("/admin/campaigns/{$campaign->id}/send")->assertRedirect();

        Queue::assertPushed(SendPromoCampaignMailJob::class, 2);
        Queue::assertPushed(SendPromoCampaignMailJob::class, fn (SendPromoCampaignMailJob $j) => $j->userId === $eligible->id);
        Queue::assertPushed(SendPromoCampaignMailJob::class, fn (SendPromoCampaignMailJob $j) => $j->userId === $eligibleNullLogin->id);
    }

    public function test_role_authorization_for_admin_campaigns(): void
    {
        $owner = $this->makeUser(['role' => UserRole::Owner, 'email' => 'owner2@spa.test']);
        $staff = $this->makeUser(['role' => UserRole::Staff, 'email' => 'staff2@spa.test']);
        $customer = $this->makeUser(['role' => UserRole::Customer, 'email' => 'cust2@yahoo.com']);
        $business = Business::query()->firstOrFail();

        $campaign = PromoCampaign::query()->create([
            'business_id' => $business->id,
            'title' => 'Nháp',
            'subject' => 'Test',
            'body' => 'Body',
            'inactive_days' => 14,
            'status' => 'draft',
            'created_by' => $owner->id,
        ]);

        $this->actingAs($customer)->get('/admin/campaigns')->assertForbidden();
        $this->actingAs($staff)->get('/admin/campaigns')->assertOk();
        $this->actingAs($staff)->post('/admin/campaigns', ['title' => 'X', 'subject' => 'X', 'body' => 'X', 'inactive_days' => 14])->assertForbidden();
        $this->actingAs($staff)->post("/admin/campaigns/{$campaign->id}/send")->assertForbidden();
    }

    public function test_double_send_and_job_retry_are_deduplicated(): void
    {
        $owner = $this->makeUser(['role' => UserRole::Owner, 'email' => 'owner3@spa.test']);
        $target = $this->makeUser([
            'email' => 'target@yahoo.com',
            'marketing_opt_in' => true,
            'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(25),
        ]);
        $business = Business::query()->firstOrFail();

        $campaign = PromoCampaign::query()->create([
            'business_id' => $business->id,
            'title' => 'Flash Sale',
            'subject' => 'Giảm 20%',
            'body' => 'Nội dung test',
            'inactive_days' => 14,
            'status' => 'draft',
            'created_by' => $owner->id,
        ]);

        Queue::fake();
        $this->actingAs($owner)->post("/admin/campaigns/{$campaign->id}/send")->assertRedirect();
        $this->actingAs($owner)->post("/admin/campaigns/{$campaign->id}/send")->assertSessionHasErrors('campaign');
        Queue::assertPushed(SendPromoCampaignMailJob::class, 1);

        Mail::fake();
        (new SendPromoCampaignMailJob($campaign->id, $target->id))->handle();
        (new SendPromoCampaignMailJob($campaign->id, $target->id))->handle();

        Mail::assertSent(PromoCampaignMail::class, 1);
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(1, PromoCampaignLog::query()->where('campaign_id', $campaign->id)->where('user_id', $target->id)->where('status', 'sent')->count());
    }

    public function test_job_skips_when_user_unsubscribed_while_queued(): void
    {
        $target = $this->makeUser([
            'email' => 'lateunsub@yahoo.com',
            'marketing_opt_in' => false,
            'last_login_at_utc' => CarbonImmutable::now('UTC')->subDays(25),
        ]);
        $business = Business::query()->firstOrFail();

        $campaign = PromoCampaign::query()->create([
            'business_id' => $business->id,
            'title' => 'Sale',
            'subject' => 'Sale',
            'body' => 'Body',
            'inactive_days' => 14,
            'status' => 'queued',
            'total_recipients' => 1,
        ]);

        Mail::fake();
        (new SendPromoCampaignMailJob($campaign->id, $target->id))->handle();

        Mail::assertNothingSent();
        $this->assertDatabaseHas('promo_campaign_logs', [
            'campaign_id' => $campaign->id,
            'user_id' => $target->id,
            'status' => 'skipped',
        ]);
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_one_click_signed_unsubscribe_does_not_leak_pii_and_rejects_bad_signature(): void
    {
        $user = $this->makeUser([
            'name' => 'Nguyễn Riêng Tư',
            'email' => 'private-user@yahoo.com',
            'marketing_opt_in' => true,
        ]);

        $this->get("/newsletter/unsubscribe/{$user->id}")->assertForbidden();
        $this->post("/newsletter/unsubscribe/{$user->id}")->assertForbidden();

        $getUrl = URL::signedRoute('newsletter.unsubscribe.show', ['user' => $user->id]);
        $this->get($getUrl)
            ->assertOk()
            ->assertDontSee('private-user@yahoo.com')
            ->assertDontSee('Nguyễn Riêng Tư');

        $this->assertTrue($user->fresh()->marketing_opt_in);

        $postUrl = URL::signedRoute('newsletter.unsubscribe.store', ['user' => $user->id]);
        $this->post($postUrl)->assertOk();
        $this->assertFalse($user->fresh()->marketing_opt_in);
        $this->assertNotNull($user->fresh()->marketing_unsubscribed_at_utc);
    }

    public function test_promo_mail_escapes_xss_and_includes_unsubscribe_and_voucher(): void
    {
        $business = Business::query()->firstOrFail();
        $voucher = Voucher::query()->create([
            'business_id' => $business->id,
            'code' => 'COMEBACK20',
            'name' => 'Giảm 20%',
            'discount_type' => VoucherDiscountType::Percent,
            'discount_value' => 20,
            'min_order_amount' => 0,
            'is_active' => true,
        ]);
        $user = $this->makeUser(['marketing_opt_in' => true]);
        $campaign = PromoCampaign::query()->create([
            'business_id' => $business->id,
            'title' => 'Ưu đãi XSS',
            'subject' => 'Test XSS',
            'body' => "Xin chào\n<script>alert('xss')</script>",
            'voucher_id' => $voucher->id,
            'inactive_days' => 14,
            'status' => 'queued',
            'total_recipients' => 1,
        ]);
        $campaign->load(['business', 'voucher']);

        $html = (new PromoCampaignMail($campaign, $user))->render();

        $this->assertStringNotContainsString("<script>alert('xss')</script>", $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('COMEBACK20', $html);
        $this->assertStringContainsString('/newsletter/unsubscribe/', $html);
        $this->assertStringContainsString('signature=', $html);
    }
}
