# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `617b528` (các thay đổi **P7-01** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`617b528`)
- `617b528 chore(audit): patch carbon advisories, split vite chunks and update README`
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

## Mới hoàn tất ở lượt này — P7-01 (chưa commit)
1. **Database, Enum & Helper dùng chung:**
   - `app/Enums/MembershipTier.php` (`member`, `silver`, `gold`, `vip`, `label()`, `rank()`, `thresholdPoints()`, `nextTier()`).
   - `app/Support/PhoneNumber.php` (dùng chung clean, `normalizeLocal()`, `VN_REGEX`, `rules()`, `messages()` giữa Đăng ký, Hồ sơ và Đặt lịch).
   - `database/migrations/2026_12_28_000003_add_customer_loyalty_columns_to_users_and_user_id_to_bookings.php` (`users.phone`, `users.loyalty_points`, `users.membership_tier`, `bookings.user_id` nullable FK) — đã chạy `php artisan migrate --force` trên MySQL 8.
   - `app/Models/User.php` (thêm `phone` vào `$fillable`, giữ `role` để tương thích `AdminDashboardTest`, KHÔNG đưa `loyalty_points`/`membership_tier` vào `$fillable`, cast `MembershipTier`, quan hệ `bookings()`).
   - `app/Models/Booking.php` (thêm `user_id` vào `$fillable` và quan hệ `user()`).
2. **Backend Auth, Hồ sơ & Lịch hẹn cá nhân:**
   - `app/Http/Controllers/Auth/RegisterController.php` (`GET/POST /register`, `throttle:10,1`, ép tường minh `role=customer`, `loyalty_points=0`, `membership_tier=member`).
   - `app/Http/Controllers/Auth/LoginController.php` (điều hướng `owner`/`staff` → `/admin`, `customer` → `/my-bookings`).
   - `app/Http/Controllers/Customer/ProfileController.php` (`GET/PUT /profile`, `PUT /profile/password` `throttle:10,1`, `current_password`, regenerate session, không cho nâng `role`/`loyalty_points`/`membership_tier`).
   - `app/Http/Controllers/Customer/MyBookingsController.php` (`GET /my-bookings`, chỉ truy vấn `where('user_id', $user->id)` chống IDOR, sinh Signed URL checkout).
   - `app/Http/Middleware/HandleInertiaRequests.php` (chia sẻ `business` từ DB, `auth.user` gồm `phone`, `loyalty_points`, `membership_tier`, `membership_tier_label`; dọn 2 comment `// shortcut:` cũ).
   - `app/Http/Controllers/BookingController.php` & `app/Actions/Booking/CreateBookingAction.php` (dùng `PhoneNumber`, gắn `user_id` khi đã đăng nhập, khách vãng lai vẫn để `user_id = null`).
   - `routes/web.php`: đăng ký các route `/register`, `/profile`, `/profile/password`, `/my-bookings`.
3. **Frontend React:**
   - `resources/js/Pages/Auth/Register.jsx`
   - `resources/js/Pages/Customer/Profile.jsx` (thanh tiến trình CSS thuần lên hạng tiếp theo, form thông tin & đổi mật khẩu)
   - `resources/js/Pages/Customer/MyBookings.jsx` (tóm tắt điểm/hạng, danh sách đơn & empty state)
   - `resources/js/Layouts/PublicLayout.jsx` (Header Auth: Đăng nhập/Đăng ký khi khách, tên + badge hạng + Lịch hẹn + Hồ sơ + Quản trị + Đăng xuất khi đã đăng nhập)
   - `resources/js/Pages/Booking/Home.jsx` (tự điền thông tin từ `auth.user` có thể sửa nếu đặt hộ; giữ nguyên Partial Reload, Echo + `useRef` + cleanup, `noValidate`, `aria-invalid`, `role="alert"`).
4. **Tests:** `tests/Feature/CustomerAuthAndProfileTest.php` (7 test bao phủ 8 kịch bản, TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan test`: **65 passed (354 assertions)** (5.12s)
- `npm run build`: **PASS** (2.75s, 0 cảnh báo chunk: `app` `75.44 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa verify trực quan các trang mới (`/register`, `/profile`, `/my-bookings`, Header Auth trên `375px` & desktop) bằng Chrome DevTools.
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra diff và commit **P7-01** lên `main`.
2. Triển khai **P7-02**: Hệ thống tích điểm & nâng hạng thành viên tự động (sổ cái `loyalty_point_logs` append-only khi đơn `completed`/`confirmed`, tự nâng hạng `member` → `silver` → `gold` → `vip` không tụt hạng ngoài ý muốn).
