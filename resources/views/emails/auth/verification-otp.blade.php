<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>Mã xác nhận tài khoản — {{ $brandName }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 560px; margin: 0 auto; padding: 24px;">
    <h2 style="color: #2d5a43; margin-bottom: 4px;">{{ $brandName }}</h2>
    <p style="margin-top: 0; color: #6b7280;">Xác thực địa chỉ email tài khoản</p>

    <p>Xin chào <strong>{{ $userName }}</strong>,</p>
    <p>Vui lòng nhập mã xác nhận 6 ký tự dưới đây để hoàn tất kích hoạt tài khoản của bạn:</p>

    <div style="margin: 20px 0; padding: 16px; background: #f3f6f4; border: 1px solid #d1dfd7; border-radius: 10px; text-align: center;">
        <span style="font-family: 'Courier New', monospace; font-size: 32px; font-weight: bold; letter-spacing: 6px; color: #1f3b2c;">{{ $code }}</span>
    </div>

    <p style="font-size: 13px; color: #374151;">
        Mã có hiệu lực trong <strong>{{ $expiresInMinutes }} phút</strong>.
    </p>
    <p style="font-size: 12px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 12px; margin-top: 24px;">
        Vì lý do bảo mật, tuyệt đối không chia sẻ mã này cho bất kỳ ai (kể cả nhân viên). Nếu bạn không thực hiện đăng ký tại {{ $brandName }}, vui lòng bỏ qua email này.
    </p>
</body>
</html>
