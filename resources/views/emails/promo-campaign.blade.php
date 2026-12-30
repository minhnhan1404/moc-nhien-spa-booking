<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>{{ $campaign->subject }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2d5a43; margin-bottom: 4px;">{{ $brandName }}</h2>
    <p style="margin-top: 0; color: #6b7280;">{{ $campaign->title }}</p>

    <div style="margin: 16px 0;">
        @foreach ($bodyLines as $line)
            <p style="margin: 0 0 8px 0;">{{ $line }}</p>
        @endforeach
    </div>

    @if ($voucher)
        <div style="margin: 20px 0; padding: 16px; background: #f3f6f4; border: 1px dashed #2d5a43; border-radius: 10px; text-align: center;">
            <p style="margin: 0 0 6px 0; font-size: 13px; color: #374151;">{{ $voucher->name }}</p>
            <div style="font-family: 'Courier New', monospace; font-size: 24px; font-weight: bold; letter-spacing: 3px; color: #1f3b2c;">
                {{ $voucher->code }}
            </div>
        </div>
    @endif

    <p style="margin: 20px 0;">
        <a href="{{ $bookingUrl }}" style="display: inline-block; background-color: #2d5a43; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: bold;">
            Đặt lịch ngay
        </a>
    </p>

    <p style="font-size: 12px; color: #6b7280; margin-top: 24px; border-top: 1px solid #e5e7eb; padding-top: 12px;">
        Bạn nhận được email này vì đã đăng ký nhận tin ưu đãi từ {{ $brandName }}.<br />
        <a href="{{ $unsubscribeUrl }}" style="color: #6b7280; text-decoration: underline;">Hủy nhận tin khuyến mãi</a>
    </p>
</body>
</html>
