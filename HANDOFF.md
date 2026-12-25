# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 25/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `d5b0159` (chỉ các file **P4-03** bên dưới chưa commit)
- **Môi trường:** Laragon (`http://booking-system.test` → 200), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js

## Đã hoàn tất (đã commit tại `d5b0159`)
- UI Mộc Nhiên Spa, Seeder, `Home.jsx` nối MySQL thật (Partial Reload `only: ['slots']`).
- **P3:** `BookingStatus`, 5 bảng cốt lõi InnoDB, `CreateBookingAction` (`DB::transaction` + `lockForUpdate` trên `staff_profiles`).
- **P4-01 & P4-02:** `PaymentType`, `PaymentStatus`, `payments` append-only (`UNIQUE idempotency_key`), `cancellation_policies`, `PaymentGateway` + `MockPaymentGateway`, `PayBookingDepositAction`, `BookingCheckoutController` (Signed URL), `CountdownTimer.jsx`, `Checkout.jsx`.

## Mới xong ở lượt này — P4-03 (chưa commit)
- `.env.example` (`MOCK_WEBHOOK_SECRET=` placeholder), `config/services.php` (`services.payments.mock_webhook_secret`); đã ghi giá trị test local vào `.env` (không commit).
- `bootstrap/app.php`: đăng ký `api: __DIR__.'/../routes/api.php'` (giữ nguyên CSRF trên web routes).
- `routes/api.php`: `POST /api/webhooks/payments/mock` (`throttle:60,1`).
- `app/Http/Controllers/PaymentWebhookController.php`: xác thực HMAC-SHA256 `X-Webhook-Signature` bằng `hash_hmac` + `hash_equals`, validate chặt payload, gắn `// shortcut: Mock webhook parser cho P4-03, thay bang PayOS/VNPay webhook verify sau`.
- `app/Actions/Payment/ProcessPaymentWebhookAction.php`: đọc trước `staff_profile_id`, khóa đúng thứ tự `staff_profiles` → `bookings` bằng `lockForUpdate()` (chống AB-BA deadlock), check `idempotency_key`, check `amount === deposit_amount` (ghi `Log::warning` không chứa secret/chữ ký, trả 422), xử lý `confirmed` / `late_payment_review` / `recovered_from_late_payment` có tính buffer và loại trừ chính booking đó.
- `tests/Feature/PaymentWebhookTest.php`: 6 kịch bản (TDD RED → GREEN).
- Không động tới `buildSlots` hay `Home.jsx`.

## Trạng thái kiểm thử & Build
- `php artisan test`: **19 passed (100 assertions)** (2.30s)
- `npm run build`: **PASS** (2.53s)

## Chưa kiểm chứng / Lưu ý
- Chưa test gửi đồng thời 2 webhook khác `event_id` cùng lúc trên MySQL 8 InnoDB (mới verify trên SQLite `:memory:` và logic locking đúng thứ tự).
- Chưa verify trực quan bằng Chrome DevTools (remote debugging chưa bật).
- Thay đổi **P4-03** đang chờ bạn kiểm tra và commit (`.env` không bị track).

## Bước tiếp theo
1. Commit các thay đổi **P4-03** lên `main`.
2. Triển khai **P4-04** (`CancellationPolicyService`, `CancelBookingAction`, `IssueRefundAction`, Modal hủy đặt lịch) và **P4-05** (`RescheduleBookingAction` nguyên tử).
3. Tách `BookingController::buildSlots()` sang `app/Services/AvailabilityService.php`.
