<?php

namespace App\Actions\Auth;

use App\Mail\EmailVerificationOtpMail;
use App\Models\Business;
use App\Models\EmailVerificationCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class SendEmailOtpAction
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // 32 chars (no 0/O/1/I/L)
    public const CODE_LENGTH = 6;
    public const EXPIRES_MINUTES = 10;
    public const COOLDOWN_SECONDS = 60;

    public static function hashCode(string $normalizedCode): string
    {
        $key = (string) config('app.key', '');
        if ($key === '') {
            throw new RuntimeException('APP_KEY chưa được cấu hình để băm mã OTP.');
        }

        return hash_hmac('sha256', $normalizedCode, $key);
    }

    /**
     * @return array{ok: bool, retry_after?: int, already_verified?: bool}
     */
    public function execute(User $user): array
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $rawCode = $this->generateCode();
        $codeHash = self::hashCode($rawCode);
        $brandName = Business::query()->value('name') ?: 'Mộc Nhiên Spa';

        $result = DB::transaction(function () use ($user, $nowUtc, $codeHash, $rawCode, $brandName): array {
            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->email_verified_at !== null) {
                return ['ok' => true, 'already_verified' => true];
            }

            $latest = EmailVerificationCode::query()
                ->where('user_id', $lockedUser->id)
                ->latest('sent_at_utc')
                ->first();

            if ($latest !== null) {
                $elapsed = $nowUtc->getTimestamp() - CarbonImmutable::instance($latest->sent_at_utc)->getTimestamp();
                if ($elapsed < self::COOLDOWN_SECONDS) {
                    return [
                        'ok' => false,
                        'retry_after' => max(1, self::COOLDOWN_SECONDS - $elapsed),
                    ];
                }
            }

            EmailVerificationCode::query()
                ->where('user_id', $lockedUser->id)
                ->whereNull('consumed_at_utc')
                ->update(['consumed_at_utc' => $nowUtc]);

            EmailVerificationCode::query()->create([
                'user_id' => $lockedUser->id,
                'code_hash' => $codeHash,
                'expires_at_utc' => $nowUtc->addMinutes(self::EXPIRES_MINUTES),
                'attempts' => 0,
                'sent_at_utc' => $nowUtc,
            ]);

            $email = $lockedUser->email;
            $name = $lockedUser->name;

            DB::afterCommit(static function () use ($email, $name, $rawCode, $brandName): void {
                Mail::to($email)->queue(
                    new EmailVerificationOtpMail($name, $rawCode, $brandName, self::EXPIRES_MINUTES)
                );
            });

            return ['ok' => true, 'retry_after' => self::COOLDOWN_SECONDS];
        });

        return $result;
    }

    private function generateCode(): string
    {
        $max = strlen(self::ALPHABET) - 1; // 31
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }
}
