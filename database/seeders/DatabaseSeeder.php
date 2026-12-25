<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\CancellationPolicy;
use App\Models\Service;
use App\Models\StaffProfile;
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
    }
}
