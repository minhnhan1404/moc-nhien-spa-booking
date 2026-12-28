# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `786c8be` (các thay đổi **P6-01** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `laravel-echo` + `pusher-js`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`786c8be`)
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

## Mới hoàn tất ở lượt này — P6-01 (chưa commit)
1. **Auth & phân quyền tối giản cho `/admin/*`:**
   - `app/Enums/UserRole.php` (`owner`, `staff`, `customer`, helper `canAccessAdmin()`).
   - `database/migrations/2026_12_28_000002_add_role_to_users_table.php` (cột `role`, default `customer`, có index) — đã chạy `php artisan migrate --force` trên MySQL 8.
   - `app/Models/User.php` (thêm `role` vào `$fillable` và cast `UserRole::class`).
   - `app/Http/Middleware/EnsureAdminRole.php` + alias `'admin'` trong `bootstrap/app.php` (khách thường bị chặn `403`, chưa đăng nhập redirect `/login`).
   - `app/Http/Controllers/Auth/LoginController.php` + `resources/js/Pages/Auth/Login.jsx` (`GET/POST /login`, `POST /logout`, regenerate session & CSRF token).
2. **Backend Dashboard:**
   - `app/Http/Controllers/Admin/DashboardController.php`: lọc `from`/`to` (mặc định 7 ngày gần nhất theo `Asia/Ho_Chi_Minh`), `status`, `q` (`booking_code` / `customer_phone`); KPI tổng/confirmed/pending_payment/cancelled/expired/late_payment_review; doanh thu cọc ròng từ sổ cái `payments` (`deposit succeeded - refund succeeded` theo `paid_at_utc`); danh sách `paginate(15)` kèm `with(['service:id,name', 'staffProfile:id,name'])` tránh N+1.
   - `routes/web.php`: khóa `/admin` bằng `['auth', 'admin']`.
3. **Frontend Dashboard:**
   - `resources/js/Pages/Admin/Dashboard.jsx`: 4 thẻ KPI, thanh tỷ lệ trạng thái bằng CSS thuần (không thêm thư viện chart), bộ lọc Partial Reload (`only: ['stats', 'bookings', 'filters']`), bảng lịch hẹn mobile-first kèm `Badge` và phân trang.
4. **Tests:** `tests/Feature/AdminDashboardTest.php` (5 kịch bản, TDD RED → GREEN).

## Trạng thái kiểm thử & Build
- `php artisan test`: **58 passed (298 assertions)** (15.39s)
- `npm run build`: **PASS** (3.15s, chunk `app-BoBfLjzt.js`: `550.18 kB` / `170.51 kB` gzip)
- `php artisan view:clear`: **PASS**

## Chưa kiểm chứng / Lưu ý
- Chưa seed sẵn tài khoản `owner` (tránh commit mật khẩu mặc định); tạo tài khoản local qua `php artisan tinker` khi muốn đăng nhập `/login` → `/admin`.
- Chưa verify trực quan trang `/login` và `/admin` trên Chrome DevTools (desktop & `375px`).
- `AdminLayout.jsx` dòng fallback còn chuỗi `Mộc Yên Spa` khi `business?.name` rỗng.
- Chưa chạy `composer audit` (cảnh báo *2 security vulnerability advisories affecting 1 package*).
- Bundle JS `app.js` vượt nhẹ 500 kB (`550.18 kB`) — nên tách code-split / `manualChunks` ở **P6-03**.

## Bước tiếp theo
1. Kiểm tra diff và commit **P6-01** lên `main`.
2. Tiếp tục **P6-02 / P6-03**: chạy `composer audit`, rà soát index MySQL, tối ưu Vite chunk splitting, viết `README.md` hướng dẫn chạy Laragon + Reverb + Queue + Schedule + cấu hình deploy.
