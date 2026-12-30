{{ $brandName }} — Nhắc lịch hẹn sắp tới ({{ $windowLabel }})

Xin chào {{ $booking->customer_name }},
Bạn có lịch hẹn sắp diễn ra tại {{ $brandName }}:

- Mã đặt lịch: {{ $booking->booking_code }}
- Dịch vụ: {{ $booking->service->name }} ({{ $booking->service->duration_minutes }} phút)
- Chuyên viên: {{ $booking->staffProfile->name }}
- Thời gian hẹn: {{ $startLocal }} ({{ $timezone }})
- Còn lại thanh toán tại tiệm: {{ number_format($remainingAmount, 0, ',', '.') }}đ

Xem / Đổi lịch hẹn sớm:
{{ $manageUrl }}

Vui lòng đến trước 10 phút để được phục vụ tốt nhất.
@if ($businessAddress)
Địa chỉ: {{ $businessAddress }}
@endif
@if ($businessPhone)
Hotline: {{ $businessPhone }}
@endif
