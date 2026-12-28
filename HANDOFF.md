# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `18201c4` (các thay đổi **P5-01** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`18201c4`)
- `18201c4 feat(reschedule): add atomic reschedule action, policy and modal`
- `e9ee35c refactor(slot): extract AvailabilityService from BookingController`
- `f5b067f fix(booking): validate phone and email formats and clean old flash modal`
- `d2a8eef feat(cancel): add cancellation policy, refund ledger and cancel modal`
- `2f71169 feat(payment): add idempotent webhook handler and late_payment_review`
- `d5b0159 feat(payment): add payments ledger, mock checkout gateway and signed URLs`

## Mới hoàn tất ở lượt này — P5-01 (chưa commit)
1. **Cài đặt & cấu hình Laravel Reverb:**
   - `composer.json` / `composer.lock`: cài `laravel/reverb` `^1.15` (`v1.15.0`).
   - Xuất `config/broadcasting.php` và `config/reverb.php`.
   - `.env.example`: thêm placeholder `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`, `VITE_REVERB_*`.
2. **3 Broadcast Events (public channel `slots.{staffProfileId}.{date}` theo `Asia/Ho_Chi_Minh`, không chứa PII):**
   - `app/Events/SlotHeld.php` (`status: 'held'`)
   - `app/Events/SlotBooked.php` (`status: 'booked'`)
   - `app/Events/SlotReleased.php` (`status: 'available'`)
   - Payload tối giản: `staff_profile_id`, `date`, `start_time`, `end_time`, `status`.
3. **Dispatch sau `DB::afterCommit()`:**
   - `app/Actions/Booking/CreateBookingAction.php` → `SlotHeld`
   - `app/Actions/Payment/ProcessPaymentWebhookAction.php` → `SlotBooked` (cả nhánh xác nhận bình thường lẫn `recovered_from_late_payment`)
   - `app/Actions/Booking/CancelBookingAction.php` → `SlotReleased`
   - `app/Actions/Booking/RescheduleBookingAction.php` → `SlotReleased` (slot cũ) + `SlotBooked` (slot mới)
4. **Tests:** `tests/Feature/SlotBroadcastEventsTest.php` (4 kịch bản, TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan test`: **45 passed (201 assertions)** (3.04s)
- `npm run build`: **PASS** (2.75s)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa chạy `php artisan reverb:start` thực tế và chưa cài/gắn `laravel-echo` + `pusher-js` ở frontend (thuộc **P5-04**).
- `composer require` báo *2 security vulnerability advisories affecting 1 package* — nên chạy `composer audit` khi rà soát bảo mật trước khi ship.
- `PayBookingDepositAction` (checkout mock nội bộ) chưa phát `SlotBooked` (đề bài chỉ yêu cầu ở `ProcessPaymentWebhookAction`); có thể bổ sung khi dọn mock driver.
- Chưa test tay Modal đổi lịch & Modal hủy trên viewport `375px`.

## Bước tiếp theo
1. Kiểm tra diff và commit **P5-01** lên `main`.
2. Tiếp tục **P5-02** (DomPDF biên nhận + Mail qua Queue), **P5-03** (Task Scheduling nhả booking hết hạn + phát `SlotReleased` & nhắc lịch 24h/2h chống gửi trùng), **P5-04** (gắn Laravel Echo vào React `useEffect` có cleanup).
