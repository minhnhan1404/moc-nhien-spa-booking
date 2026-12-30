# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 30/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `d677803` (**P8-03** đã commit; các thay đổi **UI-01** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã commit trước đó (`d677803`)
- `d677803`: **P8-03** — Email khuyến mãi opt-in qua Queue, lọc khách ít vào web, hủy đăng ký 1 chạm bằng Signed URL (`100 passed / 610 assertions`).
- `2bf3694`: **P8-02** — Email giao dịch đặt lịch (`NotificationLog::claim()`, xác nhận kèm PDF + Signed URL, hủy lịch/hoàn cọc, nhắc hẹn 24h/2h).
- `fe00888`: **P8-01** — Xác thực email OTP 6 ký tự qua Queue.
- `891792e`: **P7-03** — Phân quyền `owner` vs `staff`, `CompleteBookingAction`, `MarkNoShowAction`, CRUD Voucher, `/admin/customers`.

## Mới hoàn tất — UI-01: Đồng bộ giao diện Xanh Rừng `#2E523F` + Kem Ấm `#F7F2E8` (chưa commit)
1. **Design Tokens (`resources/css/app.css`):**
   - Cập nhật `:root` và `[data-theme="spa"]` + `@theme` Tailwind v4 sang bộ màu Xanh Rừng `#2E523F` / Kem Ấm `#F7F2E8` / `--surface: #FFFCF7` / `--elevated: #EFE8DA` / `--border: #E3DAC9` / `--text: #1F3127` / `--muted: #54665B` / `--gold: #DFB062`, status badge tông dịu.
   - Chuyển gradient `.slider`, `.bg-0 / .bg-1 / .bg-2` từ `#102a1e` sang xanh rừng ấm `#244233` / `#2E523F` pha lá sage `#5E8465`, nút `.slide-btn` viền vàng đồng `#DFB062`, đáy cong nối mượt với `var(--bg)`.
2. **Backend (`app/Http/Controllers/Admin/DashboardController.php`):**
   - Giữ nguyên toàn bộ filter (`from`/`to`/`status`/`q`), KPI cũ, phân trang `paginate(15)`, `complete()`/`noShow()`.
   - Bổ sung dữ liệu thật hỗ trợ Partial Reload `only`: `range` (`7d` | `30d` | `month`), `revenueSeries` (`deposit - refund` theo ngày `Asia/Ho_Chi_Minh`, điền đủ ngày trống `0`), `topServices` (`%` an toàn chia 0, nhóm `Khác` nếu > 3), `kpiComparison` (`bookings_today`, `bookings_delta`, `customers_total`, `staff_active_count`), `recentActivities` (tối đa 6 dòng, không lộ SĐT/email).
3. **Giao diện Admin (`AdminLayout.jsx` & `Dashboard.jsx`):**
   - `resources/js/Layouts/AdminLayout.jsx`: Sidebar trái cố định `240px` nền `#2E523F` (họa tiết lá SVG mờ, `BrandLogo` trắng nét), menu chỉ gồm route thật (`Tổng quan`, `Voucher`, `Khách hàng`, `Chiến dịch email`, `Về trang chủ`, `Đăng xuất`), mobile drawer đóng bằng backdrop/`Escape`/click link kèm khóa cuộn body có cleanup, top bar nền kem + lời chào theo giờ VN (icon SVG mặt trời/trăng, không emoji) + avatar chữ đầu.
   - `resources/js/Pages/Admin/Dashboard.jsx`: 4 thẻ KPI kèm sparkline SVG, biểu đồ doanh thu Bezier SVG (`7 ngày`/`30 ngày`/`Tháng` + empty state), Donut SVG dịch vụ (`role="img"` + `aria-label` + empty state), bảng lịch hẹn (bộ lọc + card mobile `375px` + phân trang + modal `Hoàn thành`/`Không đến` hỗ trợ `Escape`), feed hoạt động gần đây. Không cài thêm thư viện chart/icon mới.
4. **Trang chủ công khai (`PublicLayout.jsx`, `HeroSlider.jsx`, `Home.jsx`):**
   - `PublicLayout.jsx`: Header xanh rừng `#244233/96`, `BrandLogo` trắng nét, giữ nút vàng đồng `#DFB062`, footer nền `var(--surface)` / `var(--border)`.
   - `HeroSlider.jsx`: Thêm nút `Tạm dừng`/`Phát` (`aria-pressed`), giữ `prefers-reduced-motion` và cleanup interval.
   - `Home.jsx`: Đổi toast sang biến CSS `var(--primary)` / `var(--primary-hover)` / `var(--on-primary)`; giữ nguyên toàn bộ luồng đặt lịch, Partial Reload, Echo + `useRef` cleanup, auto-fill `auth.user`, voucher preview, `noValidate`, `aria-invalid`, `role="alert"`.
5. **Tests (`tests/Feature/AdminDashboardTest.php`):**
   - Thêm 2 test mới (TDD RED → GREEN) kiểm chứng `revenueSeries`, `topServices` (gồm case rỗng), `kpiComparison`, `recentActivities` (≤ 6 dòng, không lộ SĐT/email), `customer` vẫn `403`, `staff` vẫn xem được `/admin`.

## Trạng thái kiểm thử
- `php -l` (`DashboardController.php`, `AdminDashboardTest.php`): **PASS (0 lỗi cú pháp)**.
- `php artisan test`: **102 passed (662 assertions)** (6.91s).
- `npm run build` (không còn `public\hot`): **PASS** (0 cảnh báo chunk > 500 kB).
- `php artisan view:clear`: **PASS**.
- `git status -s`: sạch `.env` và `public/hot` (8 file UI-01 chưa commit).

## Chưa kiểm chứng / Lưu ý
- Chưa test trực quan trên trình duyệt (`/`, `/admin`, `/admin/vouchers`, `/admin/customers`, `/admin/campaigns` ở desktop & mobile `375px`).
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra trực quan `/`, `/admin`, `/admin/vouchers`, `/admin/campaigns` ở desktop và mobile `375px` (kiểm độ tương phản, không tràn ngang, biểu đồ SVG).
2. Kiểm tra diff và commit **UI-01** lên `main`.
