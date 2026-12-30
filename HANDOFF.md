# HANDOFF — Mộc Nhiên Spa Booking System

- **Cập nhật:** 30/12/2026
- **Repo / Branch / HEAD:** `https://github.com/minhnhan1404/moc-nhien-spa-booking.git` · branch `main` · P8-02 đã commit (các thay đổi **P8-03** bên dưới **chưa commit**)
- **Môi trường:** Laragon (`http://booking-system.test`), MySQL 8 **InnoDB** (`booking_system`), PHP 8.2.12, Laravel 12, React 19, Inertia.js, Laravel Reverb `v1.15.0`, DomPDF `v3.1.2`, `nesbot/carbon` `3.17.0`
- **Quy ước:** Múi giờ UTC ↔ `Asia/Ho_Chi_Minh` (`GMT+7`). Xóa `public\hot` (nếu có) trước khi `npm run build` + `php artisan view:clear`.

## Đã hoàn tất trước đó
- **P8-02 (đã commit):** Email giao dịch đặt lịch (`NotificationLog::claim()`, xác nhận kèm PDF + Signed URL + bản plain-text, hủy lịch/hoàn cọc `BookingCancelledMail`/`SendBookingCancelledMailJob`, nhắc hẹn 24h/2h).
- **P8-01 (`fe00888`):** Xác thực email OTP 6 ký tự qua Queue.
- **P7-03 (`891792e`):** Phân quyền `owner` vs `staff`, `CompleteBookingAction`, `MarkNoShowAction`, CRUD Voucher (không xóa cứng), `/admin/customers`.
- **P7-02 (`a834b29`):** `loyalty_point_logs`, `vouchers`, `voucher_redemptions`, `VoucherService`, `AwardLoyaltyPointsAction`, `POST /vouchers/preview`.
- **P7-01 (`35603cf`):** Đăng ký, `/profile`, `/my-bookings`, `MembershipTier`, `PhoneNumber`.

## Mới hoàn tất — P8-03: Email khuyến mãi qua Queue & Hủy đăng ký 1 chạm (chưa commit)
1. **Database & Models:**
   - `2026_12_30_000002_add_marketing_columns_to_users_table.php` (`marketing_opt_in` default `false`, `marketing_opt_in_at_utc`, `marketing_unsubscribed_at_utc`, `last_login_at_utc`). Không đưa các cột này vào `User::$fillable`.
   - `2026_12_30_000003_create_promo_campaigns_tables.php` (`promo_campaigns`, `promo_campaign_logs` với `UNIQUE(campaign_id, user_id)`).
   - `app/Models/PromoCampaign.php`, `app/Models/PromoCampaignLog.php` (có `claim()` bắt duplicate key `23000`/`1062`/`19`).
2. **Config & Tracking:**
   - `config/mail.php` & `.env.example`: thêm `marketing_mailer` (`MAIL_MARKETING_MAILER`) và `marketing_queue` (`MAIL_MARKETING_QUEUE=default`).
   - `LoginController`, `RegisterController`: cập nhật `last_login_at_utc = now('UTC')`, xử lý `marketing_opt_in` (mặc định `false`).
   - `ProfileController`: cho bật/tắt `marketing_opt_in` tường minh (không mass-assign).
   - `HandleInertiaRequests`: chia sẻ `auth.user.marketing_opt_in`.
3. **Service, Mail, Job, Action & Routes:**
   - `app/Services/PromoAudienceService.php`: chỉ lấy `role = customer`, `email_verified_at IS NOT NULL`, `marketing_opt_in = true`, `last_login_at_utc` vắng mặt >= `inactive_days` (nếu `> 0`), đạt `min_tier`; không bao giờ lấy `owner`/`staff` hoặc `bookings.customer_email`.
   - `app/Mail/PromoCampaignMail.php` + `resources/views/emails/promo-campaign.blade.php` & `promo-campaign-text.blade.php` (escape `{{ }}` từng dòng, voucher đang hiệu lực, Signed URL dài hạn hủy đăng ký, header `List-Unsubscribe`).
   - `app/Jobs/SendPromoCampaignMailJob.php` (`ShouldQueue`, `tries = 3`): claim atomic, re-check điều kiện opt-in (nếu đã hủy → `skipped`), xóa claim không phải `sent` khi lỗi để retry, tự đánh dấu chiến dịch `sent` khi xử lý đủ.
   - `app/Actions/Admin/DispatchPromoCampaignAction.php`: khóa `promo_campaigns` (`lockForUpdate()`), chặn gửi trùng khi khác `draft`, `chunkById(100)` sau `DB::afterCommit()` lên `marketing_queue`.
   - `app/Http/Controllers/NewsletterController.php` + `resources/views/newsletter/unsubscribe.blade.php` (`GET`/`POST /newsletter/unsubscribe/{user}`, `signed`, `throttle:30,1`, không lộ email/tên).
   - `app/Http/Controllers/Admin/PromoCampaignController.php` (`GET /admin/campaigns`, `GET /admin/campaigns/preview-count`, `POST /admin/campaigns`, `POST /admin/campaigns/{campaign}/send`; `staff` chỉ đọc, `customer` 403, không có `DELETE`).
4. **Frontend React:**
   - `resources/js/Pages/Auth/Register.jsx` (checkbox chưa tích sẵn), `resources/js/Pages/Customer/Profile.jsx` (toggle trong form thông tin liên hệ), `resources/js/Layouts/AdminLayout.jsx` (tab `Khuyến mãi`), `resources/js/Pages/Admin/Campaigns/Index.jsx` (preview count, modal tạo & xác nhận gửi hỗ trợ `Escape`, nút chỉ hiện cho `owner`).
5. **Tests:**
   - `tests/Feature/PromoCampaignTest.php` (8 test, TDD RED → GREEN).

## Trạng thái kiểm thử
- `php artisan migrate --force`: **PASS** (đã chạy cả 2 migration mới trên MySQL 8 InnoDB).
- `php artisan test`: **100 passed (610 assertions)** (6.87s).
- `npm run build` (đã xóa `public\hot` nếu có): **PASS** (2.55s, 0 cảnh báo chunk > 500 kB: `app` `118.87 kB`, `realtime` `61.92 kB`, `inertia` `428.45 kB`).
- `php artisan view:clear`: **PASS**.
- `git status -s`: sạch `.env` và `public/hot`.

## Chưa kiểm chứng / Lưu ý
- Chưa test trực quan `/admin/campaigns`, checkbox mới trên `/register` & `/profile`, và trang `/newsletter/unsubscribe/{user}` trên trình duyệt (375px & desktop).
- Chưa test gửi SMTP thật qua `queue:work` (test dùng `MAIL_MAILER=array` + `Mail::fake()`).
- Còn 3 `// shortcut:` mock driver payment/refund/webhook cần thay bằng PayOS/VNPay trước khi go-live.

## Bước tiếp theo
1. Kiểm tra diff và commit **P8-03** lên `main`.
2. Verify trực quan `/register`, `/profile`, `/admin/campaigns` và `/newsletter/unsubscribe/{user}` trên trình duyệt.
3. Chạy thử 1 vòng end-to-end với SMTP sandbox + `php artisan queue:work` trước khi triển khai production.
