<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>Xác nhận đặt lịch {{ $booking->booking_code }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2d5a43; margin-bottom: 4px;">{{ $booking->business->name }}</h2>
    <p style="margin-top: 0; color: #6b7280;">Xác nhận đặt lịch thành công</p>

    <p>Xin chào <strong>{{ $booking->customer_name }}</strong>,</p>
    <p>Lịch hẹn của bạn đã được xác nhận đặt cọc. Thông tin chi tiết:</p>

    <table style="width: 100%; border-collapse: collapse; margin: 16px 0;">
        <tr>
            <td style="padding: 6px 0; color: #6b7280;">Mã đặt lịch:</td>
            <td style="padding: 6px 0;"><strong>{{ $booking->booking_code }}</strong></td>
        </tr>
        <tr>
            <td style="padding: 6px 0; color: #6b7280;">Dịch vụ:</td>
            <td style="padding: 6px 0;">{{ $booking->service->name }} ({{ $booking->service->duration_minutes }} phút)</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; color: #6b7280;">Chuyên viên:</td>
            <td style="padding: 6px 0;">{{ $booking->staffProfile->name }}</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; color: #6b7280;">Thời gian hẹn:</td>
            <td style="padding: 6px 0;"><strong>{{ $startLocal }}</strong> ({{ $timezone }})</td>
        </tr>
        <tr>
            <td style="padding: 6px 0; color: #6b7280;">Tiền cọc đã thu:</td>
            <td style="padding: 6px 0;"><strong>{{ number_format($paidDepositAmount, 0, ',', '.') }}đ</strong></td>
        </tr>
    </table>

    <p>Biên nhận PDF được đính kèm trong email này để bạn tiện đối chiếu khi đến cửa hàng.</p>
    <p style="font-size: 12px; color: #6b7280; margin-top: 24px;">Cảm ơn bạn đã tin tưởng {{ $booking->business->name }}!</p>
</body>
</html>
