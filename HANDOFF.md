# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 30/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · **UI-01** đã commit (các thay đổi **P9-01** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã hoàn tất trước đó
- **UI-01 (đã commit):** Đồng bộ giao diện Xanh Rừng `#2E523F` + Kem Ấm `#F7F2E8`, sidebar Admin trái `240px`, biểu đồ doanh thu Bezier SVG, Donut dịch vụ, feed hoạt động gần đây (`102 passed / 662 assertions`).
- **P8-03 (`d677803`):** Email khuyến mãi opt-in qua Queue & hủy đăng ký 1 chạm bằng Signed URL.
- **P8-02 (`2bf3694`):** Email giao dịch đặt lịch (`NotificationLog::claim()`, xác nhận kèm PDF + Signed URL, hủy lịch/hoàn cọc, nhắc hẹn 24h/2h).
- **P8-01 (`fe00888`):** Xác thực email OTP 6 ký tự qua Queue.

## Mới hoàn tất — P9-01: Cấu hình cửa hàng & CRUD Danh mục/Dịch vụ (chưa commit)
1. **Database & Models:**
   - `2026_12_30_000004_extend_businesses_services_and_bookings_snapshots.php`:
     - Bổ sung vào `businesses`: `address`, `phone`, `booking_advance_days` (default `14`), `slot_interval_minutes` (`30`), `hold_minutes` (`15`), `max_bookings_per_staff_slot` (`1`), `allow_staff_selection` (`true`), `guide_before_booking`, `guide_after_booking`.
     - Tạo bảng `service_categories` (`UNIQUE(business_id, slug)`).
     - Mở rộng `services`: `category_id`, `code` (`UNIQUE(business_id, code)`), `short_description`, `image_path`, `status` (`active`|`hidden`|`discontinued`), `sort_order`, `surcharge_amount`, `terms_note`, `cancellation_note`, `allow_staff_selection`.
     - Bổ sung snapshot dịch vụ trên `bookings` (`service_name_snapshot`, `service_duration_snapshot`, `service_buffer_before_snapshot`, `service_buffer_after_snapshot`, `service_unit_price_snapshot`, `service_deposit_snapshot`) + backfill dữ liệu cũ.
   - `app/Models/ServiceCategory.php`; cập nhật `Business.php`, `Service.php` (`totalUnitPrice()`, `imageUrl()`), `Booking.php`.
   - `CreateBookingAction.php`: đọc `hold_minutes` từ `businesses`, chặn đặt dịch vụ không phải `active`, tính `surcharge_amount`, lưu đầy đủ snapshot.
2. **Backend Admin & Công khai:**
   - `app/Http/Controllers/Admin/BusinessSettingController.php` (`GET`/`PUT /admin/settings`).
   - `app/Http/Controllers/Admin/ServiceCatalogController.php` (`GET`/`POST`/`PUT` `/admin/services`, `PATCH /status`, `POST /duplicate`, CRUD `service-categories`; không mở route `DELETE` cho dịch vụ; upload ảnh `jpg/jpeg/png/webp <= 2MB` vào disk `public/services`, xóa ảnh cũ khi thay).
   - `BookingController.php` & `HandleInertiaRequests.php`: chỉ tải dịch vụ `active`, đọc `booking_advance_days` từ `businesses` (fallback `7` nếu null/0), chia sẻ `address`, `phone`, `guide_before_booking`, `guide_after_booking`.
3. **Frontend React (`UI-01` `#2E523F` / `#F7F2E8`):**
   - `AdminLayout.jsx`: thêm link **Dịch vụ** (`/admin/services`) và **Cài đặt** (`/admin/settings`).
   - `resources/js/Pages/Admin/Services/Index.jsx`: lọc tìm kiếm/danh mục/trạng thái, lưới thẻ dịch vụ (ảnh/placeholder SVG thảo mộc, nút gạt toggle `role="switch"` xanh rừng `#2E523F`, nút Sửa/Nhân bản/Ngừng KD), modal tạo/sửa + xem trước ảnh + quản lý danh mục (`Escape`, `noValidate`, `aria-invalid`, `role="alert"`).
   - `resources/js/Pages/Admin/Settings/Index.jsx`: 2 khối thẻ kem (Thông tin tiệm & Quy trình đặt lịch), chế độ chỉ đọc cho `staff`.
   - `resources/js/Pages/Booking/Home.jsx`: hiển thị ảnh dịch vụ, badge danh mục, `short_desc`, phụ phí (`> 0`), `guide_before_booking`.
4. **Tests:**
   - `tests/Feature/AdminServiceCatalogAndSettingsTest.php` (6 test, TDD RED → GREEN; dùng PNG binary thật để không phụ thuộc PHP GD extension).
   - Cập nhật `tests/Feature/BookingPageTest.php` (`dates` từ `7` → `14` khớp default `booking_advance_days = 14`).

## Trạng thái kiểm thử
- `php artisan migrate --force`: **PASS** (đã chạy trên MySQL 8 InnoDB).
- `php artisan storage:link`: **PASS** (đã tạo symlink `public/storage`).
- `php artisan test`: **108 passed** (106 test cũ + 2 test vừa sửa đều xanh; riêng `AdminServiceCatalogAndSettingsTest` + `BookingPageTest` chạy lại: `10 passed / 118 assertions`).
- `npm run build` (không có `public\hot`): **PASS** (2.37s, 0 cảnh báo chunk > 500 kB: `app` `166.83 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`).
- `php artisan view:clear`: **PASS**.
- `git status -s`: sạch `.env`, `public/hot`, ảnh test rác.

## Chưa kiểm chứng / Lưu ý
- Chưa verify trực quan `/admin/services`, `/admin/settings` và thẻ dịch vụ mới trên `/` ở desktop & mobile `375px`.
- PHP CLI local chưa bật extension `gd` (upload ảnh hoạt động tốt nhưng test phải dùng bytes PNG thật).
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra trực quan `/admin/services`, `/admin/settings` và `/` trên trình duyệt (375px & desktop).
2. Kiểm tra diff và commit **P9-01** lên `main`.
