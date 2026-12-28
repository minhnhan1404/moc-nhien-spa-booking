<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>Nhắc lịch hẹn {{ $booking->booking_code }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2d5a43; margin-bottom: 4px;">{{ $booking->business->name }}</h2>
    <p style="margin-top: 0; color: #6b7280;">Nhắc lịch hẹn sắp tới ({{ $windowLabel }})</p>

    <p>Xin chào <strong>{{ $booking->customer_name }}</strong>,</p>
    <p>Bạn có lịch hẹn sắp diễn ra tại <strong>{{ $booking->business->name }}</strong>:</p>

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
    </table>

    <p style="font-size: 12px; color: #6b7280; margin-top: 24px;">Vui lòng đến trước 10 phút để được phục vụ tốt nhất.</p>
</body>
</html>
