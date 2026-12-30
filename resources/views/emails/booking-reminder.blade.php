<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>Nhắc lịch hẹn {{ $booking->booking_code }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2d5a43; margin-bottom: 4px;">{{ $brandName }}</h2>
    <p style="margin-top: 0; color: #6b7280;">Nhắc lịch hẹn sắp tới ({{ $windowLabel }})</p>

    <p>Xin chào <strong>{{ $booking->customer_name }}</strong>,</p>
    <p>Bạn có lịch hẹn sắp diễn ra tại <strong>{{ $brandName }}</strong>:</p>

    <table style="width: 100%; border-collapse: collapse; margin: 16px 0; border-top: 1px solid #e5e7eb; border-bottom: 1px solid #e5e7eb;">
        <tr>
            <td style="padding: 8px 0; color: #6b7280;">Mã đặt lịch:</td>
            <td style="padding: 8px 0; text-align: right;"><strong>{{ $booking->booking_code }}</strong></td>
        </tr>
        <tr>
            <td style="padding: 8px 0; color: #6b7280;">Dịch vụ:</td>
            <td style="padding: 8px 0; text-align: right;">{{ $booking->service->name }} ({{ $booking->service->duration_minutes }} phút)</td>
        </tr>
        <tr>
            <td style="padding: 8px 0; color: #6b7280;">Chuyên viên:</td>
            <td style="padding: 8px 0; text-align: right;">{{ $booking->staffProfile->name }}</td>
        </tr>
        <tr>
            <td style="padding: 8px 0; color: #6b7280;">Thời gian hẹn:</td>
            <td style="padding: 8px 0; text-align: right;"><strong>{{ $startLocal }}</strong> ({{ $timezone }})</td>
        </tr>
        <tr>
            <td style="padding: 8px 0; color: #1f2937; font-weight: bold;">Còn lại thanh toán tại tiệm:</td>
            <td style="padding: 8px 0; text-align: right; color: #2d5a43; font-weight: bold;">{{ number_format($remainingAmount, 0, ',', '.') }}đ</td>
        </tr>
    </table>

    <p style="margin: 20px 0;">
        <a href="{{ $manageUrl }}" style="display: inline-block; background-color: #2d5a43; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: bold;">
            Xem / Đổi lịch hẹn sớm
        </a>
    </p>

    <p style="font-size: 12px; color: #6b7280; margin-top: 24px; border-top: 1px solid #e5e7eb; padding-top: 12px;">
        Vui lòng đến trước 10 phút để được phục vụ tốt nhất.
        @if ($businessAddress)
            <br />Địa chỉ: {{ $businessAddress }}
        @endif
        @if ($businessPhone)
            <br />Hotline: {{ $businessPhone }}
        @endif
    </p>
</body>
</html>
