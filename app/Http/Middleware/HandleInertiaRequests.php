<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * File Blade gốc (resources/views/app.blade.php).
     */
    protected $rootView = 'app';

    /**
     * Phiên bản asset giúp Inertia tự reload khi vừa build bản mới.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Dữ liệu dùng chung cho mọi React Page (đọc bằng usePage().props).
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'appName' => 'Mộc Nhiên Spa',
            'business' => [
                // shortcut: cấu hình tạm cho P0-04; chuyển sang đọc bảng businesses ở P1-02
                'name' => 'Mộc Nhiên Spa',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'currency' => 'VND',
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    // shortcut: bổ sung cột role & phân quyền thật ở P1-01
                    'role' => $user->role ?? null,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'booking' => fn () => $request->session()->get('booking'),
            ],
        ];
    }
}
