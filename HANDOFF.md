# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 30/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `891792e` (các thay đổi **P8-01** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`891792e`)
- `891792e thong tin khach hang p2` (P7-03: `EnsureOwnerRole`, `CompleteBookingAction`, `MarkNoShowAction`, `Admin/VoucherController`, `Admin/CustomerController`, `AdminLayout.jsx`, `Dashboard.jsx`, `Vouchers/Index.jsx`, `Customers/Index.jsx`, `AdminVoucherAndCustomerTest.php` — 80 passed / 495 assertions, `composer audit` 0 advisories)
- `a834b29 thong tin khach hang` (P7-02: `loyalty_point_logs`, `vouchers`, `voucher_redemptions`, `VoucherService`, `AwardLoyaltyPointsAction`, `POST /vouchers/preview`, UI voucher, Seeder `CHAO10`/`THANTHIET50`/`VIP100`)
- `35603cf cap nhat them bang khach vang lai` (P7-01: Đăng ký, `/profile`, `/my-bookings`, Header Auth, `MembershipTier`, `PhoneNumber`, auto-fill `Home.jsx`)

## Đang hoàn thiện — P8-01: Xác thực email OTP 6 ký tự (chưa commit)
1. **Database & Model:**
   - `database/migrations/2026_12_30_000001_create_email_verification_codes_table.php` (InnoDB, `code_hash` string 64, `expires_at_utc`, `attempts` default 0, `sent_at_utc`, `consumed_at_utc` nullable, index `(user_id, consumed_at_utc)`).
   - `app/Models/EmailVerificationCode.php` (ẩn `code_hash`, cast `*_utc` sang `datetime`, quan hệ `belongsTo(User::class)`).
   - `User.php`: không đưa `email_verified_at` vào `$fillable`.
2. **Actions & Mailable (Queue):**
   - `app/Actions/Auth/SendEmailOtpAction.php` (bảng ký tự `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` dùng `random_int(0, 31)`, HMAC-SHA256 từ `config('app.key')`, `DB::transaction()` khóa `users`, cooldown 60s, vô hiệu mã cũ, queue mail sau `DB::afterCommit()`, không log mã thô).
   - `app/Actions/Auth/VerifyEmailOtpAction.php` (chuẩn hóa uppercase & bỏ khoảng trắng, `DB::transaction()` khóa `users`, `hash_equals`, return mảng lỗi để commit tăng `attempts`, khóa mã sau 5 lần sai, gán tường minh `email_verified_at`).
   - `app/Mail/EmailVerificationOtpMail.php` (`implements ShouldQueue`) + `resources/views/emails/auth/verification-otp.blade.php` & `verification-otp-text.blade.php`.
3. **Middleware, Routes & Controllers:**
   - `app/Http/Middleware/EnsureEmailVerified.php` (alias `'email.verified'` trong `bootstrap/app.php`; chưa login → `/login`, chưa verify → `/verify-email` hoặc `403` JSON).
   - `app/Http/Controllers/Auth/EmailVerificationController.php` (`GET /verify-email`, `POST /verify-email` `throttle:10,1`, `POST /verify-email/resend` `throttle:5,1`).
   - Gắn `'email.verified'` cho `/profile`, `/profile/password`, `/my-bookings` (giữ `['auth', 'admin']` cho `/admin/*`).
   - `RegisterController.php`: tạo user chưa verify, gọi `SendEmailOtpAction`, redirect `/verify-email`.
   - `LoginController.php`: `customer` chưa verify → redirect `/verify-email`.
   - `HandleInertiaRequests.php`: chia sẻ `auth.user.email_verified` & `flash.retry_after`.
   - `VoucherService.php`: voucher `min_tier !== null` yêu cầu `$user->hasVerifiedEmail()`.
   - `.env.example`: cập nhật `MAIL_FROM_ADDRESS="no-reply@mocnhienspa.test"` và thêm comment mẫu SMTP (không có secret thật).
4. **Frontend React:**
   - `resources/js/Pages/Auth/VerifyEmail.jsx` (1 ô 6 ký tự, `autoComplete="one-time-code"`, tự uppercase & bỏ khoảng trắng, `useForm`, `noValidate`, `aria-invalid`, `role="alert"`, đếm ngược cooldown có `clearInterval`, nút Đăng xuất).
   - `resources/js/Layouts/PublicLayout.jsx` (thanh nhắc nhỏ khi đã đăng nhập nhưng chưa `email_verified`, dẫn tới `/verify-email`).
5. **Tests:**
   - `tests/Feature/EmailOtpVerificationTest.php` (6 test mới).
   - `tests/Feature/CustomerAuthAndProfileTest.php` (cập nhật 2 assertion redirect sau `/register` sang `/verify-email`).

## Trạng thái kiểm thử
- `php -l` trên toàn bộ 15 file PHP mới/sửa: **PASS (0 lỗi cú pháp)**.
- `npm run build` (không còn `public\hot`): **PASS** (2.99s, 0 cảnh báo chunk > 500 kB: `app` `106.83 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`).
- `php artisan migrate --force`, `php artisan view:clear`, `php artisan test`: **ĐANG BỊ CHẶN** bởi lỗi parse `.env`:
  `The environment file is invalid! Failed to parse dotenv file. Encountered unexpected whitespace...`
  (Do có giá trị chứa khoảng trắng chưa bọc dấu ngoặc kép `"..."` trong `.env` — agent không đọc/sửa `.env` để giữ an toàn bí mật.)

## Chưa kiểm chứng / Lưu ý
- Chưa chạy được `migrate`, `view:clear`, `php artisan test` do lỗi format `.env` ở trên.
- Chưa kiểm thử trực quan `/verify-email` và các màn Admin mới trên Chrome DevTools.
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Người dùng tự kiểm tra `.env` và bọc giá trị có chứa khoảng trắng (thường là mật khẩu ứng dụng SMTP) vào trong dấu ngoặc kép `"..."`.
2. Sau khi sửa xong `.env`, chạy:
   - `php artisan migrate --force`
   - `php artisan view:clear`
   - `php artisan test` (kỳ vọng xanh toàn bộ 86 test, gồm 6 test mới trong `EmailOtpVerificationTest.php`)
3. Cập nhật lại `HANDOFF.md` với kết quả test cuối cùng trước khi commit **P8-01**.
