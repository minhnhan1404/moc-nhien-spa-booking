# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `5f1b4ae` (các thay đổi **P5-04** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `laravel-echo` + `pusher-js`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`5f1b4ae`)
- `5f1b4ae feat(schedule): expire stale bookings and send deduplicated 24h/2h reminders`
- `f003870 feat(receipt): generate private pdf receipts and send confirmation mail via queue`
- `adca74f feat(realtime): install Reverb and broadcast slot events after commit`
- `18201c4 feat(reschedule): add atomic reschedule action, policy and modal`
- `e9ee35c refactor(slot): extract AvailabilityService from BookingController`
- `f5b067f fix(booking): validate phone and email formats and clean old flash modal`
- `d2a8eef feat(cancel): add cancellation policy, refund ledger and cancel modal`
- `2f71169 feat(payment): add idempotent webhook handler and late_payment_review`
- `d5b0159 feat(payment): add payments ledger, mock checkout gateway and signed URLs`

## Mới hoàn tất ở lượt này — P5-04 (chưa commit)
- `package.json` / `package-lock.json`: cài `laravel-echo` và `pusher-js`.
- `resources/js/echo.js`: khởi tạo `window.Echo` (`broadcaster: 'reverb'`) đọc `import.meta.env.VITE_REVERB_*`, bọc guard nếu thiếu `VITE_REVERB_APP_KEY` để tránh lỗi runtime đỏ trên Console khi chưa chạy Reverb.
- `resources/js/bootstrap.js`: import `./echo`.
- `resources/js/Pages/Booking/Home.jsx`:
  - State `liveSlots` đồng bộ bất biến từ props `slots`.
  - `useEffect` lắng nghe `SlotHeld`, `SlotBooked`, `SlotReleased` trên kênh `slots.{selectedStaffId}.{selectedDate}` (chỉ chạy khi có đủ `window.Echo`, `selectedStaffId`, `selectedDate`).
  - Dùng `useRef` để kiểm tra `selectedSlotUtc` / `liveSlots` mới nhất mà không phải ngắt/nối lại kênh khi đổi ô giờ.
  - Khi ô giờ đang chọn bị chuyển sang `held`/`booked`: tự bỏ chọn và hiện cảnh báo tiếng Việt.
  - Cleanup gọi `window.Echo.leave(channelName)` khi đổi ngày/nhân viên hoặc unmount.

## Trạng thái kiểm thử & Build
- `php artisan test`: **53 passed (226 assertions)** (5.08s)
- `npm run build`: **PASS** (3.06s, có cảnh báo chunk JS > 500 kB: `540.76 kB` / `168.48 kB` gzip)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa chạy `php artisan reverb:start` thực tế để test nhận `ws://` trên 2 tab trình duyệt song song.
- Chưa chạy `composer audit` (cảnh báo *2 security vulnerability advisories affecting 1 package*).
- Bundle JS `app.js` vượt nhẹ 500 kB (`540.76 kB`) do thêm `laravel-echo` + `pusher-js` — có thể tách dynamic import hoặc `manualChunks` ở **P6-03**.

## Bước tiếp theo
1. Kiểm tra diff và commit **P5-04** lên `main`.
2. Bắt đầu **Phase 6**:
   - **P6-01:** Dashboard Admin React (lịch ngày/tuần, lọc trạng thái, thống kê cọc/doanh thu) + Auth/Policy cho `/admin`.
   - **P6-02 / P6-03:** Test tổng thể, `composer audit`, index MySQL, README, tối ưu bundle & Lighthouse.
