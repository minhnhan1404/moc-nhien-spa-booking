# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `adca74f` (các thay đổi **P5-02** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`adca74f`)
- `adca74f feat(realtime): install Reverb and broadcast slot events after commit`
- `18201c4 feat(reschedule): add atomic reschedule action, policy and modal`
- `e9ee35c refactor(slot): extract AvailabilityService from BookingController`
- `f5b067f fix(booking): validate phone and email formats and clean old flash modal`
- `d2a8eef feat(cancel): add cancellation policy, refund ledger and cancel modal`
- `2f71169 feat(payment): add idempotent webhook handler and late_payment_review`
- `d5b0159 feat(payment): add payments ledger, mock checkout gateway and signed URLs`

## Mới hoàn tất ở lượt này — P5-02 (chưa commit)
1. **Cài đặt DomPDF & migration `notification_logs`:**
   - `composer.json` / `composer.lock`: cài `barryvdh/laravel-dompdf` `^3.1` (`v3.1.2`).
   - `database/migrations/2026_12_28_000001_create_notification_logs_table.php` (InnoDB, `UNIQUE(booking_id, type)`) — đã chạy `php artisan migrate --force` trên MySQL 8.
   - `app/Models/NotificationLog.php` + quan hệ `Booking::notificationLogs()`.
2. **PDF biên nhận tiếng Việt & Mail Queue:**
   - `resources/views/pdf/receipt.blade.php` (`DejaVu Sans`, đầy đủ `booking_code`, dịch vụ, chuyên viên, ngày giờ `Asia/Ho_Chi_Minh`, tổng tiền, cọc tính từ sổ cái `payments`).
   - `resources/views/emails/booking-confirmed.blade.php` + `app/Mail/BookingConfirmedMail.php` (đính kèm PDF từ disk private `local` nếu tồn tại).
   - `app/Jobs/GenerateReceiptPdfJob.php` (`ShouldQueue`, `tries = 3`, lưu vào `storage/app/private/receipts/{booking_code}.pdf` qua disk `local` — không lưu `public`).
   - `app/Jobs/SendBookingConfirmedMailJob.php` (`ShouldQueue`, `tries = 3`, bỏ qua an toàn khi email `null`/rỗng, chống gửi trùng bằng `notification_logs` `type='receipt'`).
   - `app/Actions/Payment/ProcessPaymentWebhookAction.php`: dispatch `Bus::chain([GenerateReceiptPdfJob, SendBookingConfirmedMailJob])` trong `DB::afterCommit()` khi đơn chuyển sang `confirmed` (cả thường lẫn `recovered_from_late_payment`).
3. **Tests:** `tests/Feature/ReceiptAndMailJobTest.php` (4 kịch bản, TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan test`: **49 passed (211 assertions)** (4.68s)
- `npm run build`: **PASS** (2.70s)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa chạy `php artisan queue:work` thực tế để mở thử file PDF sinh ra xem font/dấu tiếng Việt bằng mắt.
- Chưa chạy `composer audit` (Composer báo *2 security vulnerability advisories affecting 1 package*).
- Chưa cài `laravel-echo` + `pusher-js` ở frontend (**P5-04**).

## Bước tiếp theo
1. Kiểm tra diff và commit **P5-02** lên `main`.
2. Tiếp tục **P5-03** (Task Scheduling nhả booking hết hạn + phát `SlotReleased` & nhắc lịch 24h/2h chống gửi trùng qua `notification_logs`) và **P5-04** (gắn Laravel Echo vào React `useEffect` có cleanup).
