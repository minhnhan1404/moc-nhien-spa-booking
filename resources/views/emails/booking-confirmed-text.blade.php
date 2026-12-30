{{ $brandName }} — Xác nhận đặt lịch thành công

Xin chào {{ $booking->customer_name }},
Lịch hẹn của bạn đã được xác nhận. Chi tiết:

- Mã đặt lịch: {{ $booking->booking_code }}
- Dịch vụ: {{ $booking->service->name }} ({{ $booking->service->duration_minutes }} phút)
- Chuyên viên: {{ $booking->staffProfile->name }}
- Thời gian hẹn: {{ $startLocal }} ({{ $timezone }})
@if ($discountAmount > 0)
- Giá gốc: {{ number_format($subtotalAmount, 0, ',', '.') }}đ
- Mã giảm giá ({{ $booking->voucher_code }}): -{{ number_format($discountAmount, 0, ',', '.') }}đ
@endif
- Tổng thanh toán: {{ number_format($totalAmount, 0, ',', '.') }}đ
- Tiền cọc đã thanh toán: {{ number_format($paidDepositAmount, 0, ',', '.') }}đ
- Còn lại thanh toán tại tiệm: {{ number_format($remainingAmount, 0, ',', '.') }}đ

Xem / Đổi / Hủy lịch hẹn:
{{ $manageUrl }}

@if ($hasAttachment)
Biên nhận PDF được đính kèm trong email này để bạn tiện đối chiếu.
@endif
Cảm ơn bạn đã tin tưởng {{ $brandName }}!
@if ($businessAddress)
Địa chỉ: {{ $businessAddress }}
@endif
@if ($businessPhone)
Hotline: {{ $businessPhone }}
@endif
