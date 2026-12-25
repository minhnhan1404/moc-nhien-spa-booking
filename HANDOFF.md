# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 25/12/2026 (13:24 GMT+7)
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `2f71169` (các thay đổi P4-04 & fix validation bên dưới đang chờ commit/push)
- **Môi trường:** Laragon (`http://booking-system.test` → 200), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Kết quả Bước 0 — Rà soát P4-03 (đã commit tại `2f71169`)
- `PaymentWebhookController.php` từ chối `401` khi `MOCK_WEBHOOK_SECRET` rỗng/trống (`if ($secret === '' || $signature === '')`).
- `HANDOFF.md` có được Git track (`git ls-files HANDOFF.md`).

## Đã xong trên đĩa (chưa commit — 12 file gồm `HANDOFF.md`, không có `.env`)

### 1. P4-04 — Hủy lịch & Hoàn cọc (TDD RED → GREEN)
- `app/Services/CancellationPolicyService.php`: tính `hours_before` bằng `now('UTC')` so với `start_at_utc`, đọc rule từ `cancellation_policies` (≥24h: 100%, 6h–<24h: 50%, <6h: 0%), trả `hours_before`, `refund_percent`, `refund_amount` (int VND), `rule_label`.
- `app/Actions/Payment/IssueRefundAction.php`: gắn `// shortcut: Mock refund driver cho P4-04, thay bang API hoan tien PayOS/VNPay sau`, tính số dư `SUM(deposit succeeded) - SUM(refund pending|succeeded)`, chặn vượt số dư hoặc ≤ 0, ghi `payments` append-only (`type=refund`, `UNIQUE idempotency_key="refund:{booking_code}"`, `status=succeeded`).
- `app/Actions/Booking/CancelBookingAction.php`: đọc trước `staff_profile_id`, mở `DB::transaction()` khóa đúng thứ tự `staff_profiles` → `bookings` bằng `lockForUpdate()`, chỉ cho hủy `pending_payment` hoặc `confirmed`, từ chối các trạng thái khác, ghi `booking_status_logs`.
- `routes/web.php` & `app/Http/Controllers/BookingCheckoutController.php`: thêm `POST /bookings/{booking:booking_code}/cancel` gắn middleware `signed` (chống IDOR), thêm props `cancellationPreview`, `paidDepositAmount`, `refundedAmount`, `cancelUrl`.
- `resources/js/Components/Booking/CancelBookingModal.jsx`: hỗ trợ Escape, hiển thị mốc chính sách & số tiền hoàn dự kiến từ server, cảnh báo có thể đổi qua mốc giờ, khóa nút khi `processing`.
- `resources/js/Pages/Booking/Checkout.jsx`: gắn nút "Hủy lịch hẹn" + Modal cho `pending_payment` / `confirmed`, hiển thị trạng thái `cancelled` + số tiền đã thu/đã hoàn.
- `tests/Feature/CancelBookingTest.php`: 9 kịch bản (TDD RED → GREEN).

### 2. Sửa validation SĐT/Email & dọn code cũ `Home.jsx` (TDD RED → GREEN)
- `app/Http/Controllers/BookingController.php`: kiểm tra `is_string($rawPhone) && mb_strlen($rawPhone) <= 32` rồi chuẩn hóa (bỏ khoảng trắng, `.`, `-`, `(`, `)`), áp rule `customer_phone` `['required', 'string', 'max:32', 'regex:/^(0|\+84)[1-9][0-9]{8,9}$/']`; `customer_email` `['nullable', 'string', 'max:255', 'email:rfc', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/']` (giữ tùy chọn `nullable`, không ép `@gmail.com`, không dùng `dns`); bổ sung đầy đủ thông báo tiếng Việt.
- `resources/js/Pages/Booking/Home.jsx`: thêm `noValidate` lên `<form>`, `type="tel"` + `inputMode="tel"`, đổi placeholder email sang `ten@domain.com`, gắn `aria-invalid`, `aria-describedby`, `role="alert"` và chữ lỗi đỏ `text-red-700` cho `customer_name`, `customer_phone`, `customer_email`; dọn sạch nhánh modal/state/effect cũ (`flash?.booking`, `createdBooking`, `countdown`, `formatCountdown`, `secondsRemaining`); đã bỏ `preserveState: true` khỏi `form.post('/bookings', { preserveScroll: true })`.
- `tests/Feature/BookingPageTest.php`: thêm 3 test mới (`test_invalid_customer_phone_values_are_rejected`, `test_valid_customer_phone_formats_are_accepted`, `test_customer_email_accepts_non_gmail_and_nullable_but_rejects_invalid`).

## Trạng thái kiểm thử & Build
- `php artisan test`: **31 passed (165 assertions)** (1.74s) — gồm `BookingCheckoutTest` (7), `BookingPageTest` (4), `CancelBookingTest` (9), `CreateBookingActionTest` (3), `PaymentWebhookTest` (6), `ExampleTest` (2).
- `npm run build`: **PASS** (`vite v7.3.8`, 1.93s; `public/build/assets/app-BuPMER7-.css`, `app-CvdY7oe7.js`).
- `php artisan view:clear`: **PASS** (`public\hot` không tồn tại).
- Test tay trên `http://booking-system.test`: đặt lịch và hủy lịch hoạt động OK.

## Chưa kiểm chứng / Lưu ý kỹ thuật
- Chưa chạy Chrome DevTools MCP (lượt trước Antigravity bị ngắt `Individual quota reached` trước bước MCP và cập nhật `HANDOFF.md`). Khi cấu hình MCP, ưu tiên `--isolated`, **không** gắn `--autoConnect` vào Chrome cá nhân có extension/đăng nhập.
- Chưa kiểm tra trực tiếp trên trình duyệt: modal có tự đóng không khi nhập SĐT `"a"` (do đã bỏ `preserveState: true`), layout mobile `375px`, Console sạch lỗi `booking-system.test` (bỏ qua thẻ của Grammarly/TransOver), và sửa `signature=` trả `403`.
- Chưa chạy test hủy đồng thời 2 request trên MySQL 8 InnoDB thật (mới verify trên SQLite `:memory:` với thứ tự khóa `staff_profiles` → `bookings`).
- Ghi chú nhỏ cần dọn sau:
  - Thêm `$this->assertSame(4, Booking::query()->count());` sau vòng lặp email lỗi trong `tests/Feature/BookingPageTest.php`.
  - Chuẩn hóa đồng nhất đầu số `+84...` ↔ `0...` trước khi làm chức năng `Tra cứu lịch hẹn` (và có thể đổi `$` → `\z` trong regex email).
  - Các `// shortcut:` mock payment driver (P4-02) & mock refund driver (P4-04) cần thay bằng cổng thật (PayOS/VNPay) trước khi deploy production.

## Bước tiếp theo
1. Commit tách 2 mốc (**P4-04** và **fix validation + dọn `Home.jsx` + `HANDOFF.md`**) rồi `git push origin main`.
2. Tách `BookingController::buildSlots()` sang `app/Services/AvailabilityService.php` (dùng chung UTC ↔ `Asia/Ho_Chi_Minh`, kèm test biên qua ngày/buffer/expired hold).
3. Triển khai **P4-05**: `RescheduleBookingAction` nguyên tử trong `DB::transaction()` (khóa `staff_profiles` theo thứ tự ID tăng dần, kiểm đổi tối đa 1 lần trước ≥12h từ `cancellation_policies`, route `signed`), `RescheduleBookingModal.jsx`, và `RescheduleBookingTest.php`.
