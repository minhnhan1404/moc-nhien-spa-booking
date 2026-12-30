<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>Xác nhận đặt lịch {{ $booking->booking_code }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2d5a43; margin-bottom: 4px;">{{ $brandName }}</h2>
    <p style="margin-top: 0; color: #6b7280;">Xác nhận đặt lịch thành công</p>

    <p>Xin chào <strong>{{ $booking->customer_name }}</strong>,</p>
    <p>Lịch hẹn của bạn đã được xác nhận. Dưới đây là thông tin chi tiết:</p>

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
        @if ($discountAmount > 0)
            <tr>
                <td style="padding: 8px 0; color: #6b7280;">Giá gốc:</td>
                <td style="padding: 8px 0; text-align: right;">{{ number_format($subtotalAmount, 0, ',', '.') }}đ</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; color: #6b7280;">Mã giảm giá ({{ $booking->voucher_code }}):</td>
                <td style="padding: 8px 0; text-align: right; color: #059669;">-{{ number_format($discountAmount, 0, ',', '.') }}đ</td>
            </tr>
        @endif
        <tr>
            <td style="padding: 8px 0; color: #6b7280;">Tổng thanh toán:</td>
            <td style="padding: 8px 0; text-align: right;"><strong>{{ number_format($totalAmount, 0, ',', '.') }}đ</strong></td>
        </tr>
        <tr>
            <td style="padding: 8px 0; color: #6b7280;">Tiền cọc đã thanh toán:</td>
            <td style="padding: 8px 0; text-align: right;">{{ number_format($paidDepositAmount, 0, ',', '.') }}đ</td>
        </tr>
        <tr>
            <td style="padding: 8px 0; color: #1f2937; font-weight: bold;">Còn lại thanh toán tại tiệm:</td>
            <td style="padding: 8px 0; text-align: right; color: #2d5a43; font-weight: bold;">{{ number_format($remainingAmount, 0, ',', '.') }}đ</td>
        </tr>
    </table>

    <p style="margin: 20px 0;">
        <a href="{{ $manageUrl }}" style="display: inline-block; background-color: #2d5a43; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: bold;">
            Xem / Đổi / Hủy lịch hẹn
        </a>
    </p>

    @if ($hasAttachment)
        <p style="font-size: 13px; color: #374151;">Biên nhận PDF được đính kèm trong email này để bạn tiện đối chiếu khi đến cửa hàng.</p>
    @endif

    <p style="font-size: 12px; color: #6b7280; margin-top: 24px; border-top: 1px solid #e5e7eb; padding-top: 12px;">
        Cảm ơn bạn đã tin tưởng {{ $brandName }}!
        @if ($businessAddress)
            <br />Địa chỉ: {{ $businessAddress }}
        @endif
        @if ($businessPhone)
            <br />Hotline: {{ $businessPhone }}
        @endif
    </p>
</body>
</html>
