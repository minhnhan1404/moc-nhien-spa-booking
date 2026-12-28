# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 28/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `a834b29` (các thay đổi **P7-03** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`a834b29`)
- `a834b29 thong tin khach hang` (P7-02: `loyalty_point_logs`, `vouchers`, `voucher_redemptions`, `VoucherService`, `AwardLoyaltyPointsAction`, `POST /vouchers/preview`, UI voucher trên `Home.jsx`/`Checkout.jsx`/`Profile.jsx`/PDF, Seeder `CHAO10`/`THANTHIET50`/`VIP100`)
- `35603cf cap nhat them bang khach vang lai` (P7-01: Đăng ký, `/profile`, `/my-bookings`, Header Auth, `MembershipTier`, `PhoneNumber`, auto-fill `Home.jsx`)
- `617b528 chore(audit): patch carbon advisories, split vite chunks and update README`
- `8bbe502 feat(admin): add role auth, login and booking dashboard`

## Mới hoàn tất ở lượt này — P7-03 (chưa commit)
1. **Phân quyền Owner vs Staff:**
   - `app/Http/Middleware/EnsureOwnerRole.php` + alias `'owner'` trong `bootstrap/app.php` (chưa đăng nhập → redirect `/login`, không phải `owner` → `403`).
   - Ma trận quyền trong `routes/web.php`:
     - `owner`: toàn quyền `/admin`, `/admin/bookings/*`, `/admin/customers`, `/admin/vouchers` (xem, tạo, sửa, bật/tắt).
     - `staff`: truy cập `/admin`, `complete` / `no-show`, xem `/admin/customers` & `/admin/vouchers` (chỉ đọc; `POST`/`PUT`/`PATCH` voucher trả `403`).
     - `customer`: bị chặn `403` toàn bộ `/admin/*`.
2. **Hoàn tất vòng đời lịch hẹn & tự cộng điểm:**
   - `app/Actions/Booking/CompleteBookingAction.php`: khóa chuẩn `staff_profiles` → `bookings` → `users` (savepoint lồng `AwardLoyaltyPointsAction`), chỉ cho `confirmed` → `completed`, ghi `booking_status_logs`, bỏ qua an toàn khi `user_id === null` hoặc `total_amount === 0`.
   - `app/Actions/Booking/MarkNoShowAction.php`: khóa `staff_profiles` → `bookings`, chỉ cho `confirmed` → `no_show`, không cộng điểm, không hoàn cọc, không nhả `voucher_redemptions`.
   - Routes: `POST /admin/bookings/{booking:booking_code}/complete`, `POST /admin/bookings/{booking:booking_code}/no-show`.
   - Cập nhật `DashboardController.php` (select thêm `subtotal_amount`, `discount_amount`, `voucher_code`, thêm `complete()`/`noShow()`).
3. **Quản lý Voucher CRUD (không xóa cứng) & Khách hàng thân thiết:**
   - `app/Http/Controllers/Admin/VoucherController.php` (`GET /admin/vouchers`, `POST /admin/vouchers`, `PUT /admin/vouchers/{voucher}`, `PATCH /admin/vouchers/{voucher}/toggle`, không có `DELETE`; chuẩn hóa `code` uppercase, `withCount` lượt `reserved`/`confirmed`, chuyển `Asia/Ho_Chi_Minh` ↔ `UTC`, `business_id` lấy từ DB).
   - `app/Http/Controllers/Admin/CustomerController.php` (`GET /admin/customers`, chỉ `role = customer`, lọc `q`/`tier`, `paginate(15)`, `withCount` bookings/completed, `loyaltyPointLogs` tối đa 20 dòng).
4. **Giao diện React:**
   - `resources/js/Layouts/AdminLayout.jsx` (thanh điều hướng: Tổng quan, Voucher, Khách hàng, Trang chủ, Đăng xuất; sửa fallback `Mộc Yên Spa` → `Mộc Nhiên Spa`).
   - `resources/js/Pages/Admin/Dashboard.jsx` (hiển thị nhãn `voucher_code`, nút Hoàn thành / Không đến kèm modal xác nhận hỗ trợ `Escape`, khóa nút khi `processing`).
   - `resources/js/Pages/Admin/Vouchers/Index.jsx` (bảng mobile-first, nút tạo/sửa/bật-tắt chỉ hiện cho `owner`, modal `useForm`, `noValidate`, `aria-invalid`, `role="alert"`, `Escape`, chú thích `GMT+7`).
   - `resources/js/Pages/Admin/Customers/Index.jsx` (tìm kiếm + lọc hạng Partial Reload, modal xem nhanh lịch sử tích điểm hỗ trợ `Escape`).
5. **Tests:** `tests/Feature/AdminVoucherAndCustomerTest.php` (8 test, TDD RED → GREEN).

## Trạng thái kiểm thử & Audit cuối Phase 7
- `composer audit`: **No security vulnerability advisories found.**
- `php artisan test`: **80 passed (495 assertions)** (6.73s)
- `npm run build`: **PASS** (3.18s, 0 cảnh báo chunk > 500 kB: `app` `103.18 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`)
- `php artisan view:clear`: **PASS**
- `git status -s`: chỉ gồm các file **P7-03**, không lộ `.env` hay `public/hot`.

## Chưa kiểm chứng / Lưu ý
- Chưa verify trực quan các màn Admin mới (`/admin`, `/admin/vouchers`, `/admin/customers` trên `375px` & desktop) bằng Chrome DevTools.
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra diff và commit **P7-03** lên `main`.
2. Kiểm thử trực quan end-to-end toàn bộ luồng trên trình duyệt (đặt lịch áp voucher → Checkout → thanh toán → `/admin` hoàn thành → kiểm tra điểm/hạng ở `/admin/customers` và `/profile`).
