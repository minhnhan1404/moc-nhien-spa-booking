<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\SendEmailOtpAction;
use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function store(Request $request, SendEmailOtpAction $sendEmailOtpAction): RedirectResponse
    {
        $request->merge([
            'phone' => PhoneNumber::clean($request->input('phone')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'phone' => PhoneNumber::rules(),
            'password' => ['required', 'string', 'confirmed', 'min:8'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ], array_merge([
            'name.required' => 'Vui lòng nhập họ tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email này đã được đăng ký.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
        ], PhoneNumber::messages('phone')));

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => $validated['password'],
        ]);
        // Explicitly force lowest privilege & default loyalty attributes; never trust client input.
        $optIn = (bool) ($validated['marketing_opt_in'] ?? false);
        $nowUtc = now('UTC');
        $user->role = UserRole::Customer;
        $user->loyalty_points = 0;
        $user->membership_tier = MembershipTier::Member;
        $user->marketing_opt_in = $optIn;
        $user->marketing_opt_in_at_utc = $optIn ? $nowUtc : null;
        $user->last_login_at_utc = $nowUtc;
        $user->save();

        Auth::login($user);
        $request->session()->regenerate();

        $sendEmailOtpAction->execute($user);

        return redirect('/verify-email')->with('success', 'Đăng ký thành công. Vui lòng nhập mã xác nhận đã gửi tới email của bạn.');
    }
}
