<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8" />
    <title>Biên nhận đặt cọc {{ $booking->booking_code }}</title>
    <style>
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #1f2937;
            font-size: 13px;
            line-height: 1.5;
            margin: 0;
            padding: 24px;
        }
        .header {
            border-bottom: 2px solid #2d5a43;
            padding-bottom: 12px;
            margin-bottom: 20px;
        }
        .brand {
            font-size: 20px;
            font-weight: bold;
            color: #2d5a43;
            margin: 0;
        }
        .sub {
            color: #6b7280;
            font-size: 11px;
            margin: 4px 0 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        th, td {
            padding: 8px 6px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: top;
        }
        th {
            width: 38%;
            color: #4b5563;
            font-weight: bold;
        }
        .amount {
            font-size: 15px;
            font-weight: bold;
            color: #2d5a43;
        }
        .footer {
            margin-top: 24px;
            font-size: 11px;
            color: #6b7280;
            border-top: 1px solid #e5e7eb;
            padding-top: 10px;
        }
    </style>
</head>
<body>
    <div class="header">
        <p class="brand">{{ $booking->business->name }}</p>
        <p class="sub">BIÊN NHẬN XÁC NHẬN ĐẶT LỊCH &amp; TIỀN CỌC · MÃ ĐƠN: {{ $booking->booking_code }}</p>
    </div>

    <table>
        <tr>
            <th>Mã đặt lịch</th>
            <td><strong>{{ $booking->booking_code }}</strong></td>
        </tr>
        <tr>
            <th>Khách hàng</th>
            <td>{{ $booking->customer_name }} ({{ $booking->customer_phone }})</td>
        </tr>
        @if ($booking->customer_email)
        <tr>
            <th>Email</th>
            <td>{{ $booking->customer_email }}</td>
        </tr>
        @endif
        <tr>
            <th>Dịch vụ</th>
            <td>{{ $booking->service->name }} ({{ $booking->service->duration_minutes }} phút)</td>
        </tr>
        <tr>
            <th>Chuyên viên</th>
            <td>{{ $booking->staffProfile->name }}</td>
        </tr>
        <tr>
            <th>Thời gian hẹn</th>
            <td>{{ $startLocal }} ({{ $timezone }})</td>
        </tr>
        @if (($booking->discount_amount ?? 0) > 0)
        <tr>
            <th>Giá gốc dịch vụ</th>
            <td>{{ number_format($booking->subtotal_amount ?? $booking->total_amount, 0, ',', '.') }}đ</td>
        </tr>
        <tr>
            <th>Mã giảm giá ({{ $booking->voucher_code }})</th>
            <td>-{{ number_format($booking->discount_amount, 0, ',', '.') }}đ</td>
        </tr>
        @endif
        <tr>
            <th>Tổng giá dịch vụ{{ ($booking->discount_amount ?? 0) > 0 ? ' (sau giảm)' : '' }}</th>
            <td>{{ number_format($booking->total_amount, 0, ',', '.') }}đ</td>
        </tr>
        <tr>
            <th>Tiền cọc đã thu</th>
            <td class="amount">{{ number_format($paidDepositAmount, 0, ',', '.') }}đ</td>
        </tr>
        <tr>
            <th>Thanh toán còn lại tại cửa hàng</th>
            <td>{{ number_format(max(0, $booking->total_amount - $paidDepositAmount), 0, ',', '.') }}đ</td>
        </tr>
    </table>

    <div class="footer">
        <p>Xuất lúc: {{ $generatedAtLocal }} ({{ $timezone }})</p>
        <p>Số tiền cọc được đối soát trực tiếp từ sổ cái giao dịch. Vui lòng xuất trình mã đặt lịch khi đến cửa hàng.</p>
    </div>
</body>
</html>
