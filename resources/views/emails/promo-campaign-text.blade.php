{{ $brandName }} — {{ $campaign->title }}

@foreach ($bodyLines as $line)
{{ $line }}
@endforeach

@if ($voucher)
Mã ưu đãi: {{ $voucher->code }} ({{ $voucher->name }})
@endif

Đặt lịch ngay: {{ $bookingUrl }}

---
Bạn nhận được email này vì đã đăng ký nhận tin ưu đãi từ {{ $brandName }}.
Hủy nhận tin khuyến mãi: {{ $unsubscribeUrl }}
