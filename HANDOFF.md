# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 30/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · P8-01 đã commit (các thay đổi **P8-02** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã hoàn tất trước đó
- **P8-01 (đã migrate `[8] Ran` & commit):** Xác thực email đăng ký bằng OTP 6 ký tự chữ & số qua Queue (`email_verification_codes`, `EmailVerificationCode`, `SendEmailOtpAction`, `VerifyEmailOtpAction`, `EmailVerificationOtpMail`, `EnsureEmailVerified`, `VerifyEmail.jsx`). Tất cả 6 test `EmailOtpVerificationTest` đã **PASS**.
- **P7-03 (`891792e`):** Phân quyền `owner` vs `staff`, `CompleteBookingAction`, `MarkNoShowAction`, CRUD Voucher (không xóa cứng), `/admin/customers`.
- **P7-02 (`a834b29`):** `loyalty_point_logs`, `vouchers`, `voucher_redemptions`, `VoucherService`, `AwardLoyaltyPointsAction`, `POST /vouchers/preview`.
- **P7-01 (`35603cf`):** Đăng ký, `/profile`, `/my-bookings`, `MembershipTier`, `PhoneNumber`.

## Mới hoàn tất — P8-02: Email giao dịch đặt lịch (chưa commit)
1. **Chống gửi trùng nguyên tử (`app/Models/NotificationLog.php`):**
   - Thêm `NotificationLog::claim(int $bookingId, string $type, string $recipient): ?self` bắt an toàn `UniqueConstraintViolationException` và `QueryException` duplicate key (`23000` / `1062` MySQL / `19` SQLite).
   - Cả 3 job email giữ slot trước khi gửi và xóa claim nếu `Mail::send()` ném lỗi để Queue retry (`$tries = 3`) hoạt động đúng.
   - Giữ nguyên schema `notification_logs` hiện có (`UNIQUE(booking_id, type)`, không thêm cột/migration mới).
2. **Xác nhận đặt lịch kèm PDF (`BookingConfirmedMail`, `SendBookingConfirmedMailJob`, `booking-confirmed*.blade.php`):**
   - Bổ sung bản plain-text `resources/views/emails/booking-confirmed-text.blade.php`.
   - Hiển thị giá gốc, mã voucher, số tiền giảm (khi `discount_amount > 0`), tổng sau giảm, tiền cọc đã thanh toán, **còn lại thanh toán tại tiệm**, nút **Signed URL** (`bookings.checkout`, hạn 7 ngày) và đính kèm PDF (nếu file tồn tại trên disk `local`).
   - `CreateBookingAction.php` (đơn giảm 100%) và `ProcessPaymentWebhookAction.php`: chỉ chain `SendBookingConfirmedMailJob` khi `customer_email` không rỗng; nếu không có email chỉ dispatch `GenerateReceiptPdfJob`.
3. **Hủy lịch & hoàn cọc (`BookingCancelledMail`, `SendBookingCancelledMailJob`, `booking-cancelled*.blade.php`):**
   - Tạo `app/Mail/BookingCancelledMail.php` + HTML/plain-text tiếng Việt (subject `[Mộc Nhiên Spa] Xác nhận hủy lịch hẹn #{booking_code}`, khung giờ đã giải phóng `Asia/Ho_Chi_Minh`, lý do hủy escape `{{ }}`, số tiền cọc hoàn tính từ sổ cái `payments` — ghi rõ `0đ` khi không phát sinh hoàn, thời gian xử lý dự kiến 3–5 ngày làm việc, nút đặt lại lịch mới).
   - Tạo `app/Jobs/SendBookingCancelledMailJob.php` (`ShouldQueue`, `tries = 3`, `type = 'cancelled'`).
   - `CancelBookingAction.php`: dispatch `SendBookingCancelledMailJob` trong `DB::afterCommit()` khi `customer_email` không rỗng (giữ nguyên thứ tự khóa `staff_profiles -> vouchers -> bookings` và `SlotReleased`).
4. **Nhắc hẹn 24h / 2h (`BookingReminderMail`, `SendBookingReminderJob`, `booking-reminder*.blade.php`):**
   - Bổ sung `resources/views/emails/booking-reminder-text.blade.php`.
   - Thêm số tiền còn lại thanh toán tại tiệm (tính từ sổ cái `payments`), nút **Signed URL** xem/đổi lịch sớm, và dùng `NotificationLog::claim()`.
5. **Lưu ý về địa chỉ/hotline:**
   - Bảng `businesses` hiện chưa có cột `address`/`phone`; các template chỉ render dòng địa chỉ/hotline khi tồn tại giá trị thật trên model (không hardcode thông tin giả).
6. **Tests:**
   - Thêm `tests/Feature/BookingEmailsTest.php` (6 test, TDD RED → GREEN).

## Trạng thái kiểm thử
- `php artisan migrate:status`: đủ 10/10 migration đã **Ran** (bao gồm `2026_12_30_000001_create_email_verification_codes_table`).
- `php artisan view:clear`: **PASS**.
- `php artisan test`: **92 passed (558 assertions)** (5.99s).
- `git status -s`: sạch `.env` và `public/hot`.

## Chưa kiểm chứng / Lưu ý
- Chưa gửi thử SMTP thật qua `queue:work` (test dùng `MAIL_MAILER=array` + `Mail::fake()`).
- Chưa chạy `npm run build` ở lượt này (P8-02 không sửa JS/CSS).
- `BookingConfirmedMail`, `BookingCancelledMail`, `BookingReminderMail` không tự gắn `ShouldQueue` vì các Job bao ngoài đã `implements ShouldQueue` (tránh queue lồng 2 lần và giữ tương thích `Mail::assertSent` của test P5).
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra diff và commit **P8-02** lên `main`.
2. Nếu muốn hiển thị địa chỉ & hotline tiệm trong email, thêm 2 cột `address`, `phone` (nullable) vào bảng `businesses` và cập nhật Seeder/Admin.
3. Chạy thử thực tế 1 vòng SMTP sandbox + `php artisan queue:work` + `php artisan schedule:work` trên môi trường local/staging.
