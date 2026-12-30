<?php

namespace Database\Seeders;

use App\Enums\MembershipTier;
use App\Enums\VoucherDiscountType;
use App\Models\Business;
use App\Models\BusinessHour;
use App\Models\CancellationPolicy;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Models\Voucher;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::query()->updateOrCreate(
            ['name' => 'Mộc Nhiên Spa'],
            [
                'tagline' => 'Dưỡng Sinh Thảo Mộc & Trị Liệu Phục Hồi',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'policy_text' => 'Hủy ≥ 24h hoàn 100% cọc · 6h–24h hoàn 50% · < 6h không hoàn cọc',
            ]
        );

        foreach ([
            ['name' => 'Ngọc Hân', 'role_title' => 'Chuyên viên Trị liệu', 'initials' => 'NH'],
            ['name' => 'Mai Phương', 'role_title' => 'KTV Chăm sóc da', 'initials' => 'MP'],
        ] as $staff) {
            StaffProfile::query()->updateOrCreate(
                ['business_id' => $business->id, 'name' => $staff['name']],
                ['role_title' => $staff['role_title'], 'initials' => $staff['initials'], 'is_active' => true]
            );
        }

        foreach ([
            [
                'name' => 'Gội Đầu Dưỡng Sinh Thảo Mộc',
                'description' => 'Nước bồ kết sả gừng tươi, massage ấn huyệt thư giãn đầu vai.',
                'duration_minutes' => 60,
                'buffer_before_minutes' => 0,
                'buffer_after_minutes' => 15,
                'price' => 350000,
                'deposit_type' => 'fixed',
                'deposit_value' => 100000,
            ],
            [
                'name' => 'Trị Liệu Cổ Vai Gáy 75p',
                'description' => 'Đá nóng bazan và tinh dầu gừng ấm giúp giải tỏa căng cơ.',
                'duration_minutes' => 75,
                'buffer_before_minutes' => 0,
                'buffer_after_minutes' => 15,
                'price' => 520000,
                'deposit_type' => 'percent',
                'deposit_value' => 30,
            ],
            [
                'name' => 'Chăm Sóc Da Phục Hồi',
                'description' => 'Làm sạch dịu nhẹ, cấp ẩm chuyên sâu và mặt nạ sinh học.',
                'duration_minutes' => 90,
                'buffer_before_minutes' => 0,
                'buffer_after_minutes' => 20,
                'price' => 780000,
                'deposit_type' => 'fixed',
                'deposit_value' => 250000,
            ],
        ] as $service) {
            Service::query()->updateOrCreate(
                ['business_id' => $business->id, 'name' => $service['name']],
                array_merge($service, ['is_active' => true])
            );
        }

        CancellationPolicy::query()->updateOrCreate(
            ['business_id' => $business->id, 'name' => 'Chính sách hủy mặc định'],
            [
                'full_refund_hours_before' => 24,
                'full_refund_percent' => 100,
                'partial_refund_hours_before' => 6,
                'partial_refund_percent' => 50,
                'late_cancel_refund_percent' => 0,
                'max_reschedules' => 1,
                'reschedule_hours_before' => 12,
                'is_default' => true,
            ]
        );

        foreach ([
            [
                'code' => 'CHAO10',
                'name' => 'Giảm 10% chào mừng',
                'description' => 'Áp dụng cho mọi khách hàng (giảm tối đa 50.000đ, đơn từ 300.000đ).',
                'discount_type' => VoucherDiscountType::Percent,
                'discount_value' => 10,
                'max_discount_amount' => 50000,
                'min_order_amount' => 300000,
                'usage_limit' => null,
                'per_user_limit' => 1,
                'min_tier' => null,
                'is_active' => true,
            ],
            [
                'code' => 'THANTHIET50',
                'name' => 'Ưu đãi thành viên 50.000đ',
                'description' => 'Dành cho khách hàng đã đăng nhập tài khoản (đơn từ 400.000đ).',
                'discount_type' => VoucherDiscountType::Fixed,
                'discount_value' => 50000,
                'max_discount_amount' => null,
                'min_order_amount' => 400000,
                'usage_limit' => null,
                'per_user_limit' => 1,
                'min_tier' => MembershipTier::Member,
                'is_active' => true,
            ],
            [
                'code' => 'VIP100',
                'name' => 'Ưu đãi hạng Bạc trở lên 100.000đ',
                'description' => 'Dành cho thành viên hạng Bạc / Vàng / VIP (đơn từ 500.000đ).',
                'discount_type' => VoucherDiscountType::Fixed,
                'discount_value' => 100000,
                'max_discount_amount' => null,
                'min_order_amount' => 500000,
                'usage_limit' => null,
                'per_user_limit' => 1,
                'min_tier' => MembershipTier::Silver,
                'is_active' => true,
            ],
        ] as $voucher) {
            Voucher::query()->updateOrCreate(
                ['code' => $voucher['code']],
                array_merge($voucher, ['business_id' => $business->id])
            );
        }

        for ($dow = 0; $dow <= 6; $dow++) {
            BusinessHour::query()->updateOrCreate(
                ['business_id' => $business->id, 'day_of_week' => $dow],
                ['is_open' => true, 'open_time' => '08:30:00', 'close_time' => '21:00:00']
            );
        }

        $allServiceIds = Service::query()->where('business_id', $business->id)->pluck('id')->all();
        $allStaff = StaffProfile::query()->where('business_id', $business->id)->get();
        foreach ($allStaff as $staff) {
            $staff->services()->syncWithoutDetaching($allServiceIds);
            for ($dow = 0; $dow <= 6; $dow++) {
                StaffSchedule::query()->updateOrCreate(
                    ['staff_profile_id' => $staff->id, 'day_of_week' => $dow],
                    [
                        'is_working' => true,
                        'start_time' => '08:30:00',
                        'end_time' => '21:00:00',
                        'break_start_time' => null,
                        'break_end_time' => null,
                    ]
                );
            }
        }
    }
}
