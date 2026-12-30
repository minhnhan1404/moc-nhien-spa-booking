<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>Xác nhận hủy lịch hẹn {{ $booking->booking_code }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2d5a43; margin-bottom: 4px;">{{ $brandName }}</h2>
    <p style="margin-top: 0; color: #6b7280;">Xác nhận hủy lịch hẹn</p>

    <p>Xin chào <strong>{{ $booking->customer_name }}</strong>,</p>
    <p>Lịch hẹn dưới đây của bạn đã được hủy và khung giờ đã được giải phóng:</p>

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
            <td style="padding: 8px 0; color: #6b7280;">Khung giờ đã giải phóng:</td>
            <td style="padding: 8px 0; text-align: right;"><strong>{{ $startLocal }}</strong> ({{ $timezone }})</td>
        </tr>
        @if ($reason)
            <tr>
                <td style="padding: 8px 0; color: #6b7280;">Lý do hủy:</td>
                <td style="padding: 8px 0; text-align: right;">{{ $reason }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding: 8px 0; color: #1f2937; font-weight: bold;">Số tiền cọc được hoàn:</td>
            <td style="padding: 8px 0; text-align: right; color: #2d5a43; font-weight: bold;">{{ number_format($refundAmount, 0, ',', '.') }}đ</td>
        </tr>
    </table>

    @if ($refundAmount > 0)
        <p style="font-size: 13px; color: #374151;">
            Thời gian xử lý hoàn tiền dự kiến: <strong>3–5 ngày làm việc</strong> về phương thức thanh toán ban đầu.
        </p>
    @else
        <p style="font-size: 13px; color: #374151;">
            Đơn này không phát sinh khoản hoàn cọc (chưa thanh toán cọc hoặc hủy ngoài mốc hoàn cọc theo chính sách).
        </p>
    @endif

    <p style="margin: 20px 0;">
        <a href="{{ $rebookUrl }}" style="display: inline-block; background-color: #2d5a43; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: bold;">
            Đặt lại lịch hẹn mới
        </a>
    </p>

    <p style="font-size: 12px; color: #6b7280; margin-top: 24px; border-top: 1px solid #e5e7eb; padding-top: 12px;">
        Hẹn gặp lại bạn tại {{ $brandName }}!
        @if ($businessAddress)
            <br />Địa chỉ: {{ $businessAddress }}
        @endif
        @if ($businessPhone)
            <br />Hotline: {{ $businessPhone }}
        @endif
    </p>
</body>
</html>
