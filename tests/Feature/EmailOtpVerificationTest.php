<?php

namespace Tests\Feature;

use App\Actions\Auth\SendEmailOtpAction;
use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Mail\EmailVerificationOtpMail;
use App\Models\EmailVerificationCode;
use App\Models\Service;
use App\Models\User;
use App\Services\VoucherService;
use App\Models\Voucher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class EmailOtpVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_register_creates_hashed_otp_queues_mail_and_redirects_to_verify_email(): void
    {
        Mail::fake();

        $response = $this->post('/register', [
            'name' => 'Nguyễn Thảo',
            'email' => 'thao@yahoo.com',
            'phone' => '0901234567',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $response->assertRedirect('/verify-email');

        $user = User::query()->where('email', 'thao@yahoo.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);

        $otp = EmailVerificationCode::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(64, strlen($otp->code_hash));

        Mail::assertQueued(EmailVerificationOtpMail::class, function (EmailVerificationOtpMail $mail) use ($user, $otp): bool {
            return $mail->hasTo($user->email)
                && strlen($mail->code) === 6
                && $otp->code_hash !== $mail->code
                && hash_equals($otp->code_hash, SendEmailOtpAction::hashCode($mail->code));
        });
    }

    public function test_verify_otp_accepts_lowercase_with_spaces_and_allows_my_bookings(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create(['role' => UserRole::Customer]);
        $sentCode = null;

        app(SendEmailOtpAction::class)->execute($user);
        Mail::assertQueued(EmailVerificationOtpMail::class, function (EmailVerificationOtpMail $mail) use (&$sentCode): bool {
            $sentCode = $mail->code;
            return true;
        });

        $messyCode = strtolower(substr($sentCode, 0, 3)) . '  ' . strtolower(substr($sentCode, 3, 3));

        $this->actingAs($user)
            ->post('/verify-email', ['code' => $messyCode])
            ->assertRedirect('/my-bookings');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNotNull(EmailVerificationCode::query()->where('user_id', $user->id)->firstOrFail()->consumed_at_utc);

        $this->actingAs($user->fresh())->get('/my-bookings')->assertOk();
    }

    public function test_five_wrong_attempts_commit_and_consume_otp(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create(['role' => UserRole::Customer]);
        app(SendEmailOtpAction::class)->execute($user);

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($user)
                ->post('/verify-email', ['code' => 'AAAAAA'])
                ->assertSessionHasErrors('code');
        }

        $record = EmailVerificationCode::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(5, $record->attempts);
        $this->assertNotNull($record->consumed_at_utc);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_expired_otp_is_rejected(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create(['role' => UserRole::Customer]);
        $sentCode = null;
        app(SendEmailOtpAction::class)->execute($user);

        Mail::assertQueued(EmailVerificationOtpMail::class, function (EmailVerificationOtpMail $mail) use (&$sentCode): bool {
            $sentCode = $mail->code;
            return true;
        });

        EmailVerificationCode::query()
            ->where('user_id', $user->id)
            ->update(['expires_at_utc' => CarbonImmutable::now('UTC')->subMinute()]);

        $this->actingAs($user)
            ->post('/verify-email', ['code' => $sentCode])
            ->assertSessionHasErrors('code');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_resend_enforces_60s_cooldown_and_invalidates_old_code(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create(['role' => UserRole::Customer]);
        app(SendEmailOtpAction::class)->execute($user);

        // Immediate resend blocked by 60s cooldown
        $blocked = $this->actingAs($user)->post('/verify-email/resend');
        $blocked->assertSessionHasErrors('resend');

        // Move sent_at_utc back >60s and resend
        $first = EmailVerificationCode::query()->where('user_id', $user->id)->firstOrFail();
        $first->update(['sent_at_utc' => CarbonImmutable::now('UTC')->subSeconds(65)]);

        $this->actingAs($user)->post('/verify-email/resend')->assertRedirect();

        $this->assertNotNull($first->fresh()->consumed_at_utc);
        $this->assertSame(2, EmailVerificationCode::query()->where('user_id', $user->id)->count());
    }

    public function test_unverified_customer_is_gated_from_profile_my_bookings_and_member_vouchers(): void
    {
        $unverified = User::factory()->unverified()->create(['role' => UserRole::Customer]);

        $this->actingAs($unverified)->get('/profile')->assertRedirect('/verify-email');
        $this->actingAs($unverified)->get('/my-bookings')->assertRedirect('/verify-email');
        $this->actingAs($unverified)->getJson('/my-bookings')->assertForbidden();

        // Login redirects unverified customer to /verify-email
        $this->post('/logout');
        $this->post('/login', [
            'email' => $unverified->email,
            'password' => 'password',
        ])->assertRedirect('/verify-email');

        // Member voucher blocked for unverified user
        $voucher = Voucher::query()->where('code', 'THANTHIET50')->firstOrFail();
        $service = Service::query()->orderBy('price', 'desc')->firstOrFail();

        $this->expectException(RuntimeException::class);
        app(VoucherService::class)->evaluate(
            $voucher,
            $service->price,
            $unverified,
            '0901234567',
            CarbonImmutable::now('UTC')
        );
    }
}
