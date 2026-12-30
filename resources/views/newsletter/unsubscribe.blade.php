<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Hủy nhận tin khuyến mãi — {{ $brandName }}</title>
</head>
<body style="font-family: Arial, sans-serif; background: #f8f6f2; color: #1f2937; margin: 0; padding: 24px;">
    <main style="max-width: 460px; margin: 40px auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 28px; box-shadow: 0 2px 10px rgba(0,0,0,0.04);">
        <h1 style="margin: 0 0 8px 0; font-size: 20px; color: #2d5a43;">{{ $brandName }}</h1>

        @if ($unsubscribed)
            <p style="margin: 12px 0 20px 0; font-size: 14px; line-height: 1.6;">
                Bạn đã hủy nhận email khuyến mãi thành công. Bạn vẫn sẽ nhận được email xác nhận và nhắc lịch hẹn khi đặt dịch vụ.
            </p>
            <a href="{{ url('/') }}" style="display: inline-block; background: #2d5a43; color: #ffffff; text-decoration: none; padding: 10px 16px; border-radius: 8px; font-size: 14px; font-weight: bold;">
                Về trang chủ
            </a>
        @else
            <p style="margin: 12px 0 20px 0; font-size: 14px; line-height: 1.6;">
                Nhấn nút bên dưới để xác nhận ngừng nhận email ưu đãi và khuyến mãi từ {{ $brandName }}.
            </p>
            <form method="POST" action="{{ $confirmUrl }}">
                @csrf
                <button type="submit" style="width: 100%; background: #2d5a43; color: #ffffff; border: none; padding: 12px 16px; border-radius: 8px; font-size: 14px; font-weight: bold; cursor: pointer;">
                    Xác nhận hủy nhận tin khuyến mãi
                </button>
            </form>
        @endif
    </main>
</body>
</html>
