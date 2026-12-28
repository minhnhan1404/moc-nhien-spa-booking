# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `8bbe502` (các thay đổi **P6-02 & P6-03** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`8bbe502`)
- `8bbe502 feat(admin): add role auth, login and booking dashboard`
- `786c8be feat(realtime): connect Laravel Echo to Home.jsx with cleanup`
- `5f1b4ae feat(schedule): expire stale bookings and send deduplicated 24h/2h reminders`
- `f003870 feat(receipt): generate private pdf receipts and send confirmation mail via queue`
- `adca74f feat(realtime): install Reverb and broadcast slot events after commit`
- `18201c4 feat(reschedule): add atomic reschedule action, policy and modal`
- `e9ee35c refactor(slot): extract AvailabilityService from BookingController`
- `f5b067f fix(booking): validate phone and email formats and clean old flash modal`
- `d2a8eef feat(cancel): add cancellation policy, refund ledger and cancel modal`
- `2f71169 feat(payment): add idempotent webhook handler and late_payment_review`
- `d5b0159 feat(payment): add payments ledger, mock checkout gateway and signed URLs`

## Mới hoàn tất ở lượt này — P6-02 & P6-03 (chưa commit)
1. **Bảo mật & phụ thuộc:**
   - `composer audit` phát hiện 2 advisory trên `nesbot/carbon < 3.17.0` (`GHSA-5cvh-686p-h46c` medium, `GHSA-3hfg-7jjg-93f8` low).
   - Đã chạy `composer update nesbot/carbon` (`3.16.1 => 3.17.0`, không breaking Laravel 12) → `composer audit` trả **No security vulnerability advisories found.**
   - Đã kiểm tra `.gitignore`: đã chặn đủ `.env`, `/public/hot`, `/storage/*.key`, `/graphify-out/`.
2. **Danh sách `shortcut:` nợ kỹ thuật trước khi ship production:**
   - `app/Services/Payments/MockPaymentGateway.php:10` — thay bằng PayOS/VNPay sandbox/prod.
   - `app/Http/Controllers/PaymentWebhookController.php:9` — thay bằng verify webhook PayOS/VNPay thật.
   - `app/Actions/Payment/IssueRefundAction.php:13` — thay bằng API hoàn tiền thật.
   - `app/Http/Middleware/HandleInertiaRequests.php:36` & `:46` — đã có bảng `businesses` & cột `role` thật, có thể dọn comment/đọc DB ở đợt refactor sau.
3. **Index MySQL & tối ưu Vite:**
   - `bookings`: đủ `PRIMARY`, `bookings_booking_code_unique`, FK indexes, `bookings_slot_lookup_idx(staff_profile_id, status, start_at_utc, end_at_utc)`, `bookings_status_index`, `bookings_hold_expires_at_index`. (Lưu ý: `customer_phone` chưa có index; nếu tìm kiếm lớn nên cân nhắc prefix search + index).
   - `payments`: đủ `PRIMARY`, `payments_idempotency_key_unique`, `payments_booking_type_status_idx(booking_id, type, status)`, `payments_status_index`, `payments_gateway_ref_index`.
   - `notification_logs`: đủ `PRIMARY`, `notification_logs_booking_type_unique(booking_id, type)`.
   - `vite.config.js`: tách `manualChunks` (`inertia`, `realtime`) → **hết warning > 500 kB**: `app` `58.68 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`.
4. **Tài liệu:** Viết lại `README.md` ngắn gọn (yêu cầu môi trường, cài đặt local, tạo `owner` qua tinker, tiến trình nền `queue:work`/`schedule:work`/`reverb:start`, checklist `.env` production).

## Trạng thái kiểm thử & Build
- `composer audit`: **0 advisories**
- `php artisan test`: **58 passed (298 assertions)** (5.90s)
- `npm run build`: **PASS** (2.55s, 0 cảnh báo chunk)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý trước khi go-live
- Chưa test chạy đồng thời `reverb:start` + `queue:work` + `schedule:work` trên môi trường thật.
- Chưa verify trực quan `/login`, `/admin`, modal hủy/đổi lịch trên Chrome DevTools (`375px` & desktop).
- Bắt buộc thay 3 mock driver payment/refund/webhook trước khi nhận tiền thật.

## Bước tiếp theo
1. Kiểm tra diff và commit **P6-02 & P6-03** (`README.md`, `composer.lock`, `vite.config.js`, `HANDOFF.md`) lên `main`.
2. Deploy hoặc kiểm thử end-to-end thực tế với cổng thanh toán sandbox (PayOS/VNPay) + SMTP thật.
