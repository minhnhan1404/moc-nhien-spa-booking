# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 25/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · HEAD `bb0f1e7` (các file P2-03 & P3 bên dưới chưa commit)
- **Môi trường:** Laragon (`http://booking-system.test` → **200**, logo `/images/logo-moc-nhien-2-con-dau.svg` → **200**), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js
- **Lưu ý lệch tên:** `.env` đang để `APP_NAME="Mộc Yên Spa"` và `HandleInertiaRequests.php` có default `appName: 'Mộc Yên Spa'`, còn DB/UI/logo dùng `Mộc Nhiên Spa`.

## Đã làm xong
- **MySQL 8 & Migration:** Đã xác nhận `migrate:status` xanh, cả 5 bảng cốt lõi (`businesses`, `staff_profiles`, `services`, `bookings`, `booking_status_logs`) đều dùng engine **InnoDB**.
- **Seeder:** `database/seeders/DatabaseSeeder.php` (idempotent `updateOrCreate`: `Mộc Nhiên Spa`, 2 chuyên viên, 3 gói dịch vụ) — đã chạy `php artisan db:seed --force`.
- **P2-03 + P3 nối DB thật (chưa commit):**
  - `app/Enums/BookingStatus.php`
  - `database/migrations/2026_12_25_000001_create_booking_core_tables.php`
  - `app/Models/{Business,StaffProfile,Service,Booking,BookingStatusLog}.php`
  - `app/Actions/Booking/CreateBookingAction.php` (`DB::transaction` + `lockForUpdate` trên `staff_profiles`)
  - `app/Http/Controllers/BookingController.php` (`GET /` trả props thật + `slots`, `POST /bookings` validate & lưu DB thật qua `CreateBookingAction`)
  - `app/Http/Middleware/HandleInertiaRequests.php` (bổ sung `flash.booking`)
  - `routes/web.php` (`GET /`, `POST /bookings`)
  - `resources/js/Pages/Booking/Home.jsx` (bỏ dữ liệu mock, giữ Partial Reload `only: ['slots', 'selectedDate', 'selectedServiceId', 'selectedStaffId']`, thay modal mock bằng form khách đặt `useForm` gồm họ tên/SĐT/email và countdown bám `hold_expires_at` UTC)
  - `tests/Feature/{CreateBookingActionTest,BookingPageTest,ExampleTest}.php`
- **Build:** `npm run build` (**PASS**, 2.03s) + `php artisan view:clear` (**PASS**).

## Trạng thái kiểm thử
- `php artisan test` (SQLite `:memory:`): **6 passed (36 assertions)**.
- **Race condition thực trên MySQL 8 InnoDB:** Chạy 2 tiến trình PHP song song cùng gọi `CreateBookingAction` vào slot `2027-01-15 07:00:00` UTC → đúng 1 thành công (`OK:BK-1501-QPEI`), 1 bị chặn (`ERR:Khung giờ này vừa có người giữ chỗ hoặc đã kín.`), DB có `COUNT=1`, đã xóa dữ liệu test (`REMAINING=0`).

## Còn chưa kiểm chứng / Blocker nhỏ
- Chưa kiểm tra trực quan bằng Chrome DevTools MCP (Console 0 lỗi, Partial Reload network tab, viewport `375px`) vì lần trước Chrome chưa bật remote debugging (`DevToolsActivePort`).

## Bước tiếp theo
1. Commit các thay đổi P2-03 & P3 + `HANDOFF.md` lên `main`.
2. Verify trực quan trên `http://booking-system.test` (Ctrl+Shift+R, đặt thử 1 lịch từ form, kiểm tra Partial Reload `only: ['slots']` trong Network tab, khung `375px`).
3. Đồng bộ `APP_NAME` / `HandleInertiaRequests.php` sang `Mộc Nhiên Spa` nếu muốn nhất quán.
4. Tiếp tục **P4** (bảng `payments` append-only + `cancellation_policies`, checkout thanh toán cọc thật/mock có `shortcut:`, webhook idempotent, hủy/đổi lịch).
