# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `35603cf` (các thay đổi **P7-02** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`35603cf`)
- `35603cf cap nhat them bang khach vang lai` (P7-01: Đăng ký, `/profile`, `/my-bookings`, Header Auth, `MembershipTier`, `PhoneNumber`, auto-fill `Home.jsx`)
- `617b528 chore(audit): patch carbon advisories, split vite chunks and update README`
- `8bbe502 feat(admin): add role auth, login and booking dashboard`
- `786c8be feat(realtime): connect Laravel Echo to Home.jsx with cleanup`
- `5f1b4ae feat(schedule): expire stale bookings and send deduplicated 24h/2h reminders`
- `f003870 feat(receipt): generate private pdf receipts and send confirmation mail via queue`
- `adca74f feat(realtime): install Reverb and broadcast slot events after commit`
- `18201c4 feat(reschedule): add atomic reschedule action, policy and modal`
- `e9ee35c refactor(slot): extract AvailabilityService from BookingController`

## Mới hoàn tất ở lượt này — P7-02 (chưa commit)
1. **Quy ước nghiệp vụ & chống deadlock:**
   - Thứ tự khóa chuẩn: `staff_profiles` → `vouchers` → `bookings` → `users`.
   - Ngưỡng hạng tập trung tại `app/Enums/MembershipTier.php`: `0 / 100 / 300 / 700` kèm `resolveForPoints()`.
   - Tỷ lệ tích điểm: `intdiv($booking->total_amount, 10000)` trên số tiền sau giảm.
   - **Edge case giảm 100% (`total_amount === 0` hoặc `deposit_amount === 0`):** tự động chuyển đơn sang `BookingStatus::Confirmed`, `voucher_redemptions.status = confirmed`, ghi `booking_status_logs`, phát `SlotBooked` và dispatch `Bus::chain([GenerateReceiptPdfJob, SendBookingConfirmedMailJob])` sau `DB::afterCommit()` (không tạo đơn `pending_payment` treo).
2. **Database, Enums & Models:**
   - `app/Enums/VoucherDiscountType.php`, `app/Enums/VoucherRedemptionStatus.php`.
   - `database/migrations/2026_12_28_000004_create_loyalty_and_voucher_tables.php` (InnoDB: `loyalty_point_logs` UNIQUE `(booking_id, event_type)`, `vouchers` UNIQUE `code`, `voucher_redemptions` UNIQUE `booking_id` + composite index, cột `subtotal_amount`, `discount_amount`, `voucher_id`, `voucher_code` trên `bookings`) — đã chạy `php artisan migrate --force` (`[7] Ran`).
   - `app/Models/{LoyaltyPointLog,Voucher,VoucherRedemption}.php` + cập nhật `Booking.php` & `User.php` (KHÔNG đưa `loyalty_points`/`membership_tier` vào `$fillable`).
3. **Services, Actions, Controller & Seeder:**
   - `app/Services/VoucherService.php` (`normalizeCode`, `evaluate`, `confirmForBooking`, `releaseForBooking`, `availableForUser`).
   - `app/Actions/Loyalty/AwardLoyaltyPointsAction.php` (idempotent theo `(booking_id, 'booking_completed')`, chỉ tự nâng hạng không tụt hạng).
   - Cập nhật `CreateBookingAction.php`, `CancelBookingAction.php`, `ExpireStaleBookingsAction.php`, `PayBookingDepositAction.php`, `ProcessPaymentWebhookAction.php`.
   - `app/Http/Controllers/VoucherPreviewController.php` + route `POST /vouchers/preview` (`throttle:30,1`, giữ CSRF, không trừ lượt).
   - Cập nhật `BookingController.php`, `BookingCheckoutController.php`, `Customer/ProfileController.php`, `database/seeders/DatabaseSeeder.php` (seed idempotent `CHAO10`, `THANTHIET50`, `VIP100`).
4. **Giao diện React & PDF:**
   - `resources/js/Pages/Booking/Home.jsx` (ô mã giảm giá + nút Áp dụng gọi `POST /vouchers/preview` qua Axios, gợi ý `availableVouchers` 1 chạm, tự xóa preview khi đổi dịch vụ/sửa mã; giữ nguyên Partial Reload, Echo + `useRef` + cleanup, `auth.user` auto-fill, `noValidate`, `aria-invalid`, `role="alert"`).
   - `resources/js/Pages/Booking/Checkout.jsx` & `resources/views/pdf/receipt.blade.php` (hiển thị giá gốc, mã giảm giá, tiền giảm, tổng sau giảm khi `discount_amount > 0`).
   - `resources/js/Pages/Customer/Profile.jsx` (danh sách mã ưu đãi theo hạng hiện tại & lịch sử tích điểm gần đây).
5. **Tests:** `tests/Feature/VoucherAndLoyaltyTest.php` (7 test, TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan migrate --force`: **Nothing to migrate** (migration `[7]` đã chạy sạch trên MySQL 8 InnoDB)
- `php artisan db:seed --force`: **PASS**
- `php artisan test`: **72 passed (396 assertions)** (5.93s)
- **Concurrency test trên MySQL 8 InnoDB** (2 tiến trình PHP CLI cùng áp voucher `usage_limit = 1` ở 2 slot khác nhau):
  - Worker 1: `OK:BK-2002-EX2U`
  - Worker 2: `ERR:Mã giảm giá đã hết lượt sử dụng.`
  - `REDEMPTION_COUNT=1`, đã xóa sạch dữ liệu test (`CLEANED=OK`).
- `npm run build`: **PASS** (2.91s, 0 cảnh báo chunk > 500 kB: `app` `81.28 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa verify trực quan UI mới trên Chrome DevTools (form voucher trên `Home.jsx`, breakdown giảm giá trên `Checkout.jsx`, lịch sử điểm/mã ưu đãi trên `Profile.jsx` ở `375px` & desktop).
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng cổng thật (PayOS/VNPay) trước khi deploy production.

## Bước tiếp theo
1. Kiểm tra diff và commit **P7-02** lên `main`.
2. Kiểm thử trực quan toàn bộ luồng trên trình duyệt (đặt lịch áp mã → Checkout → thanh toán → hủy/đổi → `/my-bookings` → `/profile`).
