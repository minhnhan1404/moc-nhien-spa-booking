<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\SendEmailOtpAction;
use App\Actions\Auth\VerifyEmailOtpAction;
use App\Http\Controllers\Controller;
use App\Models\EmailVerificationCode;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->email_verified_at !== null) {
            return redirect($user->role?->canAccessAdmin() ? '/admin' : '/my-bookings');
        }

        $latest = EmailVerificationCode::query()
            ->where('user_id', $user->id)
            ->latest('sent_at_utc')
            ->first();

        $retryAfter = 0;
        if ($latest !== null) {
            $elapsed = CarbonImmutable::now('UTC')->getTimestamp() - CarbonImmutable::instance($latest->sent_at_utc)->getTimestamp();
            $retryAfter = max(0, SendEmailOtpAction::COOLDOWN_SECONDS - $elapsed);
        }

        return Inertia::render('Auth/VerifyEmail', [
            'email' => $user->email,
            'retryAfter' => $retryAfter,
        ]);
    }

    public function verify(Request $request, VerifyEmailOtpAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ], [
            'code.required' => 'Vui lòng nhập mã xác nhận 6 ký tự.',
        ]);

        $result = $action->execute($request->user(), $validated['code']);
        if (! $result['ok']) {
            return back()->withErrors(['code' => $result['message'] ?? 'Mã xác nhận không hợp lệ.']);
        }

        $target = $request->user()->role?->canAccessAdmin() ? '/admin' : '/my-bookings';

        return redirect($target)->with('success', 'Xác thực email thành công.');
    }

    public function resend(Request $request, SendEmailOtpAction $action): RedirectResponse
    {
        $result = $action->execute($request->user());

        if (! $result['ok']) {
            $wait = $result['retry_after'] ?? SendEmailOtpAction::COOLDOWN_SECONDS;
            return back()
                ->withErrors(['resend' => "Vui lòng đợi {$wait} giây trước khi gửi lại mã mới."])
                ->with('retry_after', $wait);
        }

        return back()
            ->with('success', 'Đã gửi lại mã xác nhận mới tới email của bạn.')
            ->with('retry_after', $result['retry_after'] ?? SendEmailOtpAction::COOLDOWN_SECONDS);
    }
}
