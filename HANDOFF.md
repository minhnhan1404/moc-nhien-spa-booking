# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 31/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · **P9-02** đã commit (các thay đổi **P9-03** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã hoàn tất trước đó
- **P9-02 (đã commit):** CRUD Chuyên viên, `staff_service`, `business_hours`, `staff_schedules`, `time_offs`, lõi sinh khung giờ động (`114 passed / 761 assertions`).
- **P9-01 (đã commit):** Cấu hình cửa hàng (`businesses`), `service_categories`, mở rộng `services`, snapshot dịch vụ trên `bookings`, `/admin/services`, `/admin/settings`.
- **UI-01 (đã commit):** Đồng bộ giao diện Xanh Rừng `#2E523F` + Kem Ấm `#F7F2E8`, sidebar Admin trái `240px`, biểu đồ doanh thu Bezier SVG, Donut dịch vụ.
- **P8-03 (`d677803`):** Email khuyến mãi opt-in qua Queue & hủy đăng ký 1 chạm bằng Signed URL.
- **P8-02 (`2bf3694`):** Email giao dịch đặt lịch (`NotificationLog::claim()`, xác nhận kèm PDF + Signed URL, hủy lịch/hoàn cọc, nhắc hẹn 24h/2h).
- **P8-01 (`fe00888`):** Xác thực email OTP 6 ký tự qua Queue.

## Mới hoàn tất — P9-03: Vận hành lịch đặt & Trung tâm thông báo Admin (Khép trọn Phase 9, chưa commit)
1. **Database & Enum:**
   - `2026_12_31_000001_add_internal_note_and_admin_notifications_table.php`: thêm `bookings.internal_note` (nullable text, chỉ Admin) và tạo bảng `admin_notifications` (hộp thư chung của tiệm, `UNIQUE dedupe_key`, index `(business_id, read_at_utc, created_at)`).
   - `app/Enums/PaymentType.php`: bổ sung `Balance = 'balance'` (`payments.type` vốn là `string(16)`, `provider` là `string(32)` nên tương thích thẳng không cần đổi ENUM).
   - `DashboardController.php`: khóa `revenueSeries` chỉ tính `deposit - refund` (không cộng lẫn `balance`).
2. **Backend Actions & Notification Service:**
   - `app/Actions/Admin/AdminRescheduleBookingAction.php`: khóa `staff_profiles` tăng dần → `bookings`, kiểm `is_active`, `staff_service`, `validateSlotAllowed()`, `max_bookings_per_staff_slot` (loại trừ chính `booking->id`), giữ nguyên snapshot giá/cọc, phát `SlotReleased` + `SlotBooked`/`SlotHeld` sau `DB::afterCommit()`.
   - `app/Actions/Admin/RecordBalancePaymentAction.php`: khóa `bookings`, tính `remaining_amount` từ sổ cái `payments`, whitelist `cash`/`bank_transfer`/`card`, `idempotency_key` chống bấm đúp, `provider = in_store_{method}`, append-only.
   - `app/Services/AdminNotificationService.php`: `record()` chống trùng theo `dedupe_key`, sanitize `target_url` (chỉ nhận path nội bộ `/admin/`), không làm rollback giao dịch chính.
   - Đã gắn hook `DB::afterCommit()` vào `CreateBookingAction`, `PayBookingDepositAction`, `ProcessPaymentWebhookAction` (`booking_confirmed`, `late_payment_review`), `CancelBookingAction`, `RescheduleBookingAction`, `StaffScheduleController` (`time_off_conflict`).
3. **Controllers, Routes & Middleware:**
   - `app/Http/Controllers/Admin/BookingManagementController.php`: `GET /admin/bookings` (`list` | `day` | `week`, lọc ngày/trạng thái/KTV/tìm kiếm), `PATCH /admin/bookings/{booking}/reschedule`, `PATCH /admin/bookings/{booking}/internal-note`, `POST /admin/bookings/{booking}/payments/balance` (3 route ghi chỉ `owner`).
   - `app/Http/Controllers/Admin/NotificationController.php`: `GET /admin/notifications`, `PATCH /admin/notifications/{notification}/read`, `POST /admin/notifications/read-all` (`owner` & `staff`).
   - `HandleInertiaRequests.php`: chỉ chia sẻ `adminNotifications` (`unread_count` + 8 dòng mới nhất) cho `owner`/`staff` (trả `null` cho guest/`customer`).
4. **Frontend React (`UI-01` `#2E523F` / `#F7F2E8`):**
   - `AdminLayout.jsx`: thêm mục sidebar **Lịch đặt** (`/admin/bookings`), **Thông báo** (`/admin/notifications`), nút chuông SVG kèm badge chưa đọc + popover 8 dòng mới nhất (đóng khi bấm ngoài / `Escape`).
   - `resources/js/Pages/Admin/Bookings/Index.jsx`: 3 chế độ **Danh sách** / **Lịch ngày** / **Lịch tuần**, modal Chi tiết đơn (ghi chú nội bộ, đổi giờ/KTV lọc đúng `service_ids`, thu tiền còn lại tại tiệm kèm `idempotency_key`, lịch sử trạng thái).
   - `resources/js/Pages/Admin/Notifications/Index.jsx`: lọc Tất cả/Chưa đọc, đánh dấu đã đọc / tất cả đã đọc.
   - `resources/js/Pages/Admin/Dashboard.jsx`: thêm link **Xem tất cả →** trỏ sang `/admin/bookings`.
5. **Tests:**
   - `tests/Feature/AdminBookingOpsAndNotificationsTest.php` (5 test, TDD RED → GREEN, 77 assertions).

## Trạng thái kiểm thử
- `php artisan migrate --force`: **PASS** (đã chạy trên MySQL 8 InnoDB).
- `php artisan test`: **119 passed (838 assertions)** (25.19s, 1 lượt full run).
- `npm run build` (không có `public\hot`): **PASS** (3.02s, 0 cảnh báo chunk > 500 kB: `app` `210.37 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`).
- `php artisan view:clear`: **PASS**.
- `git status -s`: sạch `.env` và `public/hot`.

## Chưa kiểm chứng / Lưu ý
- Chưa verify trực quan `/admin/bookings` (3 chế độ Danh sách/Ngày/Tuần + modal chi tiết), `/admin/notifications` và popover chuông trên desktop & mobile `375px`.
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra trực quan `/admin/bookings`, `/admin/notifications`, chuông thông báo trên trình duyệt (`375px` & desktop).
2. Kiểm tra diff và commit **P9-03** lên `main`.
3. Chuyển sang **Phase 10** (cổng nhân viên riêng / phân quyền chi tiết theo `staff_profiles.user_id`) khi sẵn sàng.
