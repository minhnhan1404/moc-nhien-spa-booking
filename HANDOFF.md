# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `f003870` (các thay đổi **P5-03** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`f003870`)
- `f003870 feat(receipt): generate private pdf receipts and send confirmation mail via queue`
- `adca74f feat(realtime): install Reverb and broadcast slot events after commit`
- `18201c4 feat(reschedule): add atomic reschedule action, policy and modal`
- `e9ee35c refactor(slot): extract AvailabilityService from BookingController`
- `f5b067f fix(booking): validate phone and email formats and clean old flash modal`
- `d2a8eef feat(cancel): add cancellation policy, refund ledger and cancel modal`
- `2f71169 feat(payment): add idempotent webhook handler and late_payment_review`
- `d5b0159 feat(payment): add payments ledger, mock checkout gateway and signed URLs`

## Mới hoàn tất ở lượt này — P5-03 (chưa commit)
1. **Thu hồi booking hết hạn:**
   - `app/Actions/Booking/ExpireStaleBookingsAction.php`: quét đơn `pending_payment` có `hold_expires_at <= now('UTC')`, xử lý từng đơn trong `DB::transaction()` (khóa `staff_profiles` → `bookings` bằng `lockForUpdate()`, kiểm tra lại trạng thái & hạn tránh race với webhook), chuyển sang `expired`, ghi `booking_status_logs`, phát `SlotReleased` qua `DB::afterCommit()`.
   - `app/Console/Commands/ExpireStaleBookingsCommand.php` (`bookings:expire-stale`).
2. **Nhắc lịch tự động (24h & 2h, chống gửi trùng):**
   - `resources/views/emails/booking-reminder.blade.php` + `app/Mail/BookingReminderMail.php` (tiếng Việt, `Asia/Ho_Chi_Minh`).
   - `app/Jobs/SendBookingReminderJob.php` (`ShouldQueue`, `tries = 3`, chỉ gửi cho `confirmed` có email, chống gửi trùng bằng `notification_logs` theo `(booking_id, type)`).
   - `app/Console/Commands/SendBookingRemindersCommand.php` (`bookings:send-reminders`, khung 24h `[+23h30m, +24h30m]` và 2h `[+1h30m, +2h30m]` theo UTC, loại trừ đơn đã có log).
3. **Lịch chạy (`routes/console.php`):**
   - `Schedule::command('bookings:expire-stale')->everyMinute()->withoutOverlapping();`
   - `Schedule::command('bookings:send-reminders')->everyFiveMinutes()->withoutOverlapping();`
4. **Tests:** `tests/Feature/BookingSchedulingTest.php` (4 kịch bản, TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan test`: **53 passed (226 assertions)** (4.71s)
- `npm run build`: **PASS** (2.70s)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa chạy `php artisan schedule:work` / `php artisan queue:work` thực tế trên Laragon.
- Chưa chạy `composer audit` (Composer báo *2 security vulnerability advisories affecting 1 package*).
- Chưa cài `laravel-echo` + `pusher-js` ở frontend (**P5-04**).

## Bước tiếp theo
1. Kiểm tra diff và commit **P5-03** lên `main`.
2. Triển khai **P5-04**: cài `laravel-echo` + `pusher-js`, gắn vào `resources/js/Pages/Booking/Home.jsx` qua `useEffect` (lắng nghe `SlotHeld`/`SlotBooked`/`SlotReleased` trên kênh `slots.{staffId}.{date}` và cleanup `window.Echo.leave(...)` khi đổi ngày/nhân viên hoặc rời trang).
3. Sau đó sang **Phase 6**: Dashboard Admin React, audit bảo mật/Lighthouse, cấu hình deploy.
