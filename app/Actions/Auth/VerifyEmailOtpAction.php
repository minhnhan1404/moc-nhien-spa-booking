<?php

namespace App\Actions\Auth;

use App\Models\EmailVerificationCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class VerifyEmailOtpAction
{
    public const MAX_ATTEMPTS = 5;

    /**
     * @return array{ok: bool, message?: string, already_verified?: bool}
     */
    public function execute(User $user, string $rawCode): array
    {
        $normalized = strtoupper((string) preg_replace('/\s+/', '', $rawCode));
        $expectedHash = SendEmailOtpAction::hashCode($normalized);
        $nowUtc = CarbonImmutable::now('UTC');

        return DB::transaction(function () use ($user, $expectedHash, $nowUtc): array {
            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->email_verified_at !== null) {
                return ['ok' => true, 'already_verified' => true];
            }

            $record = EmailVerificationCode::query()
                ->where('user_id', $lockedUser->id)
                ->whereNull('consumed_at_utc')
                ->latest('id')
                ->first();

            if ($record === null) {
                return [
                    'ok' => false,
                    'message' => 'Không tìm thấy mã xác nhận còn hiệu lực. Vui lòng bấm gửi lại mã.',
                ];
            }

            if ($record->expires_at_utc->lt($nowUtc)) {
                $record->update(['consumed_at_utc' => $nowUtc]);

                return [
                    'ok' => false,
                    'message' => 'Mã xác nhận đã hết hạn. Vui lòng bấm gửi lại mã mới.',
                ];
            }

            if ($record->attempts >= self::MAX_ATTEMPTS) {
                $record->update(['consumed_at_utc' => $nowUtc]);

                return [
                    'ok' => false,
                    'message' => 'Bạn đã nhập sai quá 5 lần. Vui lòng bấm gửi lại mã mới.',
                ];
            }

            if (! hash_equals($record->code_hash, $expectedHash)) {
                $newAttempts = $record->attempts + 1;
                $updates = ['attempts' => $newAttempts];
                if ($newAttempts >= self::MAX_ATTEMPTS) {
                    $updates['consumed_at_utc'] = $nowUtc;
                }
                $record->update($updates);

                $remaining = max(0, self::MAX_ATTEMPTS - $newAttempts);
                $message = $remaining > 0
                    ? "Mã xác nhận không chính xác. Bạn còn {$remaining} lần thử."
                    : 'Bạn đã nhập sai quá 5 lần. Vui lòng bấm gửi lại mã mới.';

                // Return error array instead of throwing so attempt counter commits!
                return [
                    'ok' => false,
                    'message' => $message,
                ];
            }

            $record->update(['consumed_at_utc' => $nowUtc]);
            $lockedUser->email_verified_at = $nowUtc;
            $lockedUser->save();

            return ['ok' => true];
        });
    }
}
