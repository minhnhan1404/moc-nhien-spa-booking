# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 30/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · **P9-01** đã commit (các thay đổi **P9-02** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã hoàn tất trước đó
- **P9-01 (đã commit):** Cấu hình cửa hàng (`businesses`), `service_categories`, mở rộng `services`, snapshot dịch vụ trên `bookings`, `/admin/services`, `/admin/settings` (`108 passed`).
- **UI-01 (đã commit):** Đồng bộ giao diện Xanh Rừng `#2E523F` + Kem Ấm `#F7F2E8`, sidebar Admin trái `240px`, biểu đồ doanh thu Bezier SVG, Donut dịch vụ.
- **P8-03 (`d677803`):** Email khuyến mãi opt-in qua Queue & hủy đăng ký 1 chạm bằng Signed URL.
- **P8-02 (`2bf3694`):** Email giao dịch đặt lịch (`NotificationLog::claim()`, xác nhận kèm PDF + Signed URL, hủy lịch/hoàn cọc, nhắc hẹn 24h/2h).
- **P8-01 (`fe00888`):** Xác thực email OTP 6 ký tự qua Queue.

## Mới hoàn tất — P9-02: CRUD Chuyên viên, Lịch làm việc & Lõi sinh khung giờ động (chưa commit)
1. **Database & Models:**
   - `2026_12_30_000005_create_staff_schedules_hours_time_offs_tables.php`:
     - Bổ sung vào `staff_profiles`: `phone`, `bio`, `sort_order`, `UNIQUE(business_id, user_id)` (giữ nguyên `user_id`, `role_title`, `initials`, `is_active`).
     - Tạo bảng `staff_service`, `business_hours`, `staff_schedules`, `time_offs` kèm backfill tự động dữ liệu cũ (`08:30–21:00`, gắn mọi cặp `staff × service`).
   - Models mới: `BusinessHour.php`, `StaffSchedule.php`, `TimeOff.php`; cập nhật quan hệ trên `Business.php`, `StaffProfile.php`, `Service.php`.
   - `DatabaseSeeder.php`: seed idempotent `business_hours`, `staff_schedules`, `staff_service`.
2. **Lõi sinh khung giờ & Chặn đặt sai:**
   - `AvailabilityService.php`: bỏ hardcode `BASE_TIMES`; đọc `slot_interval_minutes`, `max_bookings_per_staff_slot`, `business_hours`, `staff_schedules` (gồm nghỉ trưa), `time_offs` (toàn tiệm & cá nhân), `staff_service`; bỏ qua slot đã qua giờ hiện tại; thêm `validateSlotAllowed()`.
   - `CreateBookingAction.php`: sau `lockForUpdate()` trên `staff_profiles`, bắt buộc kiểm `staff_service`, `validateSlotAllowed()` và `max_bookings_per_staff_slot`.
   - `BookingController.php` (`/`): chỉ trả field công khai an toàn (`id`, `name`, `role`, `initials`, `bio`, `service_ids`) — không lộ `phone` / `user_id`.
   - `HandleInertiaRequests.php`: chia sẻ `business.opening_hours` động và `flash.warning`.
3. **Admin Controller & Routes:**
   - `app/Http/Controllers/Admin/StaffScheduleController.php`: `GET /admin/staff`, `POST /admin/staff`, `PUT /admin/staff/{staff}`, `PATCH /admin/staff/{staff}/toggle`, `PUT /admin/staff/{staff}/schedules`, `PUT /admin/business-hours`, `POST /admin/time-offs`, `DELETE /admin/time-offs/{timeOff}`.
   - Không mở route `DELETE` cho `staff_profiles`. `time_offs` cảnh báo nếu trùng đơn khách nhưng KHÔNG tự hủy đơn.
4. **Frontend React (`UI-01` `#2E523F` / `#F7F2E8`):**
   - `AdminLayout.jsx`: thêm link **Chuyên viên** (`/admin/staff`) và banner `flash.warning`.
   - `resources/js/Pages/Admin/Staff/Index.jsx`: 3 tab (**Chuyên viên**, **Giờ mở cửa tiệm**, **Ngày nghỉ & Lễ**), toggle `role="switch"`, modal CRUD chuyên viên (checkbox `staff_service` + chọn `user_id` chỉ gồm `owner`/`staff`), modal ca làm 7 ngày + nghỉ trưa, modal xác nhận xóa lịch nghỉ (`Escape`, `noValidate`).
   - `resources/js/Pages/Booking/Home.jsx`: lọc chuyên viên theo `service_ids` khi đổi dịch vụ (tự chọn chuyên viên hợp lệ đầu tiên).
5. **Tests:**
   - `tests/Feature/AdminStaffAndScheduleTest.php` (6 test mới, TDD RED → GREEN).
   - Cập nhật fixture giờ mở cửa / `staff_service` ở 6 test cũ: `AvailabilityServiceTest.php`, `CreateBookingActionTest.php`, `BookingPageTest.php`, `CancelBookingTest.php` (`travelTo` 10:00 GMT+7 + mở giờ 24h cho test tương đối), `RescheduleBookingTest.php` (`travelTo` 10:00 GMT+7 + mở giờ 24h), `BookingEmailsTest.php` (`setTime(7, 0)` UTC).

## Trạng thái kiểm thử
- `php artisan migrate --force`: **PASS** (đã chạy trên MySQL 8 InnoDB).
- `php artisan db:seed --force`: **PASS** (idempotent).
- `php artisan test`: **114 passed (761 assertions)** (9.04s, 1 lượt full run).
- `npm run build` (không có `public\hot`): **PASS** (2.84s, 0 cảnh báo chunk > 500 kB: `app` `185.80 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`).
- `php artisan view:clear`: **PASS**.
- `git status -s`: sạch `.env` và `public/hot`.

## Chưa kiểm chứng / Lưu ý
- Chưa verify trực quan `/admin/staff` (3 tab) và hành vi lọc chuyên viên theo dịch vụ trên `/` ở desktop & mobile `375px`.
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra trực quan `/admin/staff`, `/admin/services`, `/admin/settings` và `/` trên trình duyệt (`375px` & desktop).
2. Kiểm tra diff và commit **P9-02** lên `main`.
