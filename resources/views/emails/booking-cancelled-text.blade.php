{{ $brandName }} — Xác nhận hủy lịch hẹn

Xin chào {{ $booking->customer_name }},
Lịch hẹn dưới đây của bạn đã được hủy và khung giờ đã được giải phóng:

- Mã đặt lịch: {{ $booking->booking_code }}
- Dịch vụ: {{ $booking->service->name }} ({{ $booking->service->duration_minutes }} phút)
- Chuyên viên: {{ $booking->staffProfile->name }}
- Khung giờ đã giải phóng: {{ $startLocal }} ({{ $timezone }})
@if ($reason)
- Lý do hủy: {{ $reason }}
@endif
- Số tiền cọc được hoàn: {{ number_format($refundAmount, 0, ',', '.') }}đ

@if ($refundAmount > 0)
Thời gian xử lý hoàn tiền dự kiến: 3-5 ngày làm việc về phương thức thanh toán ban đầu.
@else
Đơn này không phát sinh khoản hoàn cọc (chưa thanh toán cọc hoặc hủy ngoài mốc hoàn cọc theo chính sách).
@endif

Đặt lại lịch hẹn mới:
{{ $rebookUrl }}

Hẹn gặp lại bạn tại {{ $brandName }}!
@if ($businessAddress)
Địa chỉ: {{ $businessAddress }}
@endif
@if ($businessPhone)
Hotline: {{ $businessPhone }}
@endif
