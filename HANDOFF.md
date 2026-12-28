# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `f5b067f` (các thay đổi `AvailabilityService` & **P4-05** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`f5b067f`)
- `f5b067f fix(booking): validate phone and email formats and clean old flash modal`
- `d2a8eef feat(cancel): add cancellation policy, refund ledger and cancel modal`
- `2f71169 feat(payment): add idempotent webhook handler and late_payment_review`
- `d5b0159 feat(payment): add payments ledger, mock checkout gateway and signed URLs`

## Mới hoàn tất ở lượt này (chưa commit)
1. **Tách `AvailabilityService.php`:**
   - `app/Services/AvailabilityService.php`: `BASE_TIMES`, `upcomingDates()`, `getSlotsForDate()` (hỗ trợ `$excludeBookingId`), `hasOverlap()`.
   - `app/Http/Controllers/BookingController.php`: gọi `AvailabilityService` thay cho `buildSlots()`.
   - `tests/Feature/AvailabilityServiceTest.php`: 3 test (buffer, `pending_payment` hết hạn/còn hạn, biên ngày UTC/GMT+7, `$excludeBookingId`).
2. **P4-05 — Đổi lịch nguyên tử (TDD RED → GREEN):**
   - `app/Services/CancellationPolicyService.php`: thêm `evaluateReschedule()` (chỉ `confirmed`, tối đa `max_reschedules` = 1 lần, trước giờ hẹn ≥ `reschedule_hours_before` = 12h).
   - `app/Actions/Booking/RescheduleBookingAction.php`: `DB::transaction()` khóa `staff_profiles` theo thứ tự ID tăng dần → khóa `bookings` (chống AB-BA deadlock), check policy, check overlap loại trừ chính đơn đó, cập nhật slot/nhân viên nguyên tử, ghi `booking_status_logs` với tiền tố `rescheduled:`.
   - `routes/web.php` & `app/Http/Controllers/BookingCheckoutController.php`: thêm `POST /bookings/{booking:booking_code}/reschedule` (`signed`) và `GET /bookings/{booking:booking_code}/reschedule-slots` (`hasValidSignatureWhileIgnoring(['date', 'staff_id'])`), truyền props `reschedulePreview`, `rescheduleDates`, `rescheduleStaffProfiles`, `rescheduleUrl`, `rescheduleSlotsUrl`.
   - `resources/js/Components/Booking/RescheduleBookingModal.jsx` (Escape đóng modal, chọn nhân viên/ngày, tải slot thật, khóa nút khi `processing`) & gắn vào `resources/js/Pages/Booking/Checkout.jsx`.
   - `tests/Feature/RescheduleBookingTest.php`: 7 kịch bản (TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan test`: **41 passed (196 assertions)** (2.21s)
- `npm run build`: **PASS** (3.09s)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Nợ kỹ thuật nhỏ
- Chưa verify trực quan Modal đổi lịch trên Chrome DevTools (desktop & `375px`).
- Chưa test đổi lịch đồng thời 2 request đảo nhân viên A ↔ B trên MySQL 8 InnoDB thật.
- Chưa bổ sung `$this->assertSame(4, Booking::query()->count());` sau vòng lặp email lỗi trong `tests/Feature/BookingPageTest.php`.
- Thay các `// shortcut:` mock payment/refund driver bằng cổng thật (PayOS/VNPay) trước khi deploy production.

## Bước tiếp theo
1. Kiểm tra diff và commit `AvailabilityService` + **P4-05** lên `main`.
2. Bắt đầu **Phase 5**: Laravel Reverb (`SlotHeld`/`SlotBooked`/`SlotReleased` qua `DB::afterCommit()`), DomPDF biên nhận + Mail Queue, Task Scheduling giải phóng slot hết hạn & nhắc lịch 24h/2h.
