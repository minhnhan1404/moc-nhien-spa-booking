# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 25/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `594f775` (chỉ các thay đổi P4-01, P4-02 và `HandleInertiaRequests.php` chưa commit)
- **Môi trường:** Laragon (`http://booking-system.test` → 200), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js

## Đã hoàn tất trong lượt này

### Phần 1 — Rà soát trước P4
1. Đã đổi `APP_NAME="Mộc Yên Spa"` → `"Mộc Nhiên Spa"` trong `.env` (không commit) và `app/Http/Middleware/HandleInertiaRequests.php`.
2. Đã xác nhận `php artisan test` giữ đủ `CreateBookingActionTest.php` và `BookingPageTest.php` và đều **PASS**.
3. Đã kiểm tra `SHOW COLUMNS FROM bookings` trên MySQL 8: có đủ `customer_name` (`varchar(255)`), `customer_phone` (`varchar(32)`), `customer_email` (`varchar(255) NULL`), `deposit_amount` (`int unsigned`), `id` (`bigint unsigned PRI`).
   - **Ghi nhận:** Logic sinh slot/timezone hiện đang nằm trong `BookingController::buildSlots()`, chưa tách sang `AvailabilityService`.

### Phần 2 — P4-01 & P4-02 (TDD RED → GREEN)
- **P4-01:**
  - `app/Enums/PaymentType.php` (`deposit`, `refund`), `app/Enums/PaymentStatus.php` (`pending`, `succeeded`, `failed`).
  - Xác nhận `app/Enums/BookingStatus.php` đã đủ `pending_payment`, `confirmed`, `expired`, `late_payment_review`.
  - `database/migrations/2026_12_25_000002_create_payments_and_cancellation_policies_tables.php` (InnoDB, `payments` append-only có `UNIQUE idempotency_key`, khớp FK `bigint unsigned` và `amount` `int unsigned` với `bookings.deposit_amount`; `cancellation_policies` cấu hình ≥24h hoàn 100%, 6h–24h hoàn 50%, <6h hoàn 0%, đổi lịch 1 lần trước ≥12h).
  - Đã chạy `php artisan migrate --force` (xác nhận cả 2 bảng `ENGINE=InnoDB`) và `php artisan db:seed --force` (seed policy mặc định idempotent trong `DatabaseSeeder.php`).
  - `app/Models/Payment.php`, `app/Models/CancellationPolicy.php` + quan hệ trên `Booking.php` (`payments()`) và `Business.php` (`cancellationPolicies()`).
- **P4-02:**
  - `app/Contracts/PaymentGateway.php` + `app/Services/Payments/MockPaymentGateway.php` (gắn `// shortcut: Mock payment driver cho P4-02, thay bang PayOS/VNPay sandbox sau`), bind trong `app/Providers/AppServiceProvider.php`.
  - `app/Actions/Payment/PayBookingDepositAction.php`: `DB::transaction()` + `lockForUpdate()` trên `bookings`, kiểm tra `idempotency_key` chống ghi trùng, luôn lấy `$booking->deposit_amount` từ server, kiểm tra `status === pending_payment` và `hold_expires_at > now('UTC')`, ghi `payments` append-only + `booking_status_logs` khi chuyển `confirmed`.
  - `app/Http/Controllers/BookingCheckoutController.php` + routes `GET /bookings/{booking:booking_code}/checkout` & `POST /bookings/{booking:booking_code}/pay` đều gắn middleware `signed` (chống IDOR).
  - `app/Http/Controllers/BookingController.php`: `POST /bookings` redirect sang Signed URL checkout.
  - `resources/js/Components/Booking/CountdownTimer.jsx` (có cleanup `clearInterval`) và `resources/js/Pages/Booking/Checkout.jsx` (khóa nút khi `processing`/`expired`, tóm tắt đơn, chính sách hủy, hiển thị lỗi/xác nhận rõ ràng).
  - `tests/Feature/BookingCheckoutTest.php`: bao phủ 7 kịch bản (TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan test`: **13 passed (74 assertions)** (2.28s)
- `npm run build`: **PASS** (2.34s)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa verify trực quan luồng `Home → POST /bookings → Checkout → Pay` trên Chrome DevTools (do remote debugging chưa bật).
- `Home.jsx` vẫn còn nhánh `flash?.booking` cũ (không hại, có thể dọn gọn ở lượt sau nếu không dùng nữa).
- Toàn bộ thay đổi P2-03, P3, P4-01, P4-02 chưa commit (theo đúng yêu cầu không tự commit).

## Bước tiếp theo
1. Kiểm tra trực quan trên `http://booking-system.test` (tạo đơn → tự redirect Signed URL Checkout → thanh toán Mock → xác nhận `confirmed`).
2. Tiếp tục **P4-03** (Webhook thanh toán idempotent + xử lý cờ `late_payment_review`), **P4-04** (`CancelBookingAction`, `CancellationPolicyService`, `IssueRefundAction`, modal hủy), **P4-05** (`RescheduleBookingAction` nguyên tử).
3. Tách `BookingController::buildSlots()` sang `app/Services/AvailabilityService.php` khi mở rộng thêm lịch làm việc/time_off.
