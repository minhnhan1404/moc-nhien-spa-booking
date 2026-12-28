# Mộc Nhiên Spa — Booking System

Nền tảng đặt lịch & quản lý dịch vụ spa xây dựng bằng **Laravel 12 · React 19 · Inertia.js · MySQL 8 (InnoDB) · Laravel Reverb · DomPDF**.

## Yêu cầu môi trường
- PHP >= 8.2 (kèm `pdo_mysql`, `mbstring`, `openssl`, `gd`)
- Composer 2.x
- Node.js >= 20 & npm
- MySQL 8.x (engine **InnoDB** bắt buộc cho `lockForUpdate()`)
- Laragon (Windows) hoặc môi trường PHP/Nginx tương đương

## Cài đặt local
```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Cấu hình MySQL trong `.env`:
```env
APP_NAME="Mộc Nhiên Spa"
APP_TIMEZONE=UTC
APP_URL=http://booking-system.test

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=booking_system
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
MAIL_MAILER=log
MOCK_WEBHOOK_SECRET=<chuoi-ngau-nhien-local>
```

Chạy migration, seed dữ liệu mẫu và build giao diện:
```bash
php artisan migrate --force
php artisan db:seed --force
rm -f public/hot
npm run build
php artisan view:clear
```

## Tạo tài khoản quản trị (`owner`) qua Tinker
Hệ thống không seed sẵn mật khẩu mặc định để tránh lộ thông tin đăng nhập. Tạo tài khoản `owner` ở local/production bằng:
```bash
php artisan tinker
```
```php
App\Models\User::create([
    'name' => 'Chủ Spa',
    'email' => 'owner@example.com',
    'password' => Illuminate\Support\Facades\Hash::make('MAT_KHAU_MANH_CUA_BAN'),
    'role' => App\Enums\UserRole::Owner,
]);
```
Sau đó đăng nhập tại `/login` để vào `/admin`.

## Các tiến trình nền cần chạy
| Tiến trình | Lệnh | Mục đích |
| :--- | :--- | :--- |
| Queue worker | `php artisan queue:work` | Sinh PDF biên nhận (DomPDF), gửi email xác nhận & nhắc lịch |
| Scheduler | `php artisan schedule:work` | `bookings:expire-stale` (1 phút/lần), `bookings:send-reminders` (5 phút/lần) |
| WebSocket | `php artisan reverb:start` | Phát real-time `SlotHeld`, `SlotBooked`, `SlotReleased` |

Trên production Linux, dùng Supervisor cho `queue:work` / `reverb:start` và cron `* * * * * php artisan schedule:run >> /dev/null 2>&1`.

## Kiểm thử
```bash
php artisan test
composer audit
```

## Checklist `.env` Production
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=UTC`, `APP_URL=https://...`
- `DB_CONNECTION=mysql` (InnoDB) với user quyền tối thiểu
- `MAIL_MAILER=smtp` (hoặc provider thật), `QUEUE_CONNECTION=database` hoặc `redis`
- `BROADCAST_CONNECTION=reverb`, điền đủ `REVERB_*` và `VITE_REVERB_*` (`REVERB_SCHEME=https`, port `443`)
- Thay toàn bộ mock payment/refund/webhook driver (`shortcut:` comments) bằng cổng thật (PayOS/VNPay) và secret thật trước khi nhận tiền thật
- Chạy `php artisan config:cache && php artisan route:cache && php artisan view:cache` khi deploy
