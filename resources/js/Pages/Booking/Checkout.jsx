import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import CountdownTimer from '@/Components/Booking/CountdownTimer';
import CancelBookingModal from '@/Components/Booking/CancelBookingModal';
import RescheduleBookingModal from '@/Components/Booking/RescheduleBookingModal';
import { formatVND } from '@/data/mockBooking';

export default function Checkout({
    booking,
    policy,
    payment,
    paidDepositAmount = 0,
    refundedAmount = 0,
    cancellationPreview = null,
    reschedulePreview = null,
    rescheduleDates = [],
    rescheduleStaffProfiles = [],
    payUrl,
    cancelUrl,
    rescheduleUrl,
    rescheduleSlotsUrl,
    idempotencyKey,
    flash,
}) {
    const [expired, setExpired] = useState(
        booking.status === 'pending_payment' &&
            (!booking.hold_expires_at || new Date(booking.hold_expires_at).getTime() <= Date.now())
    );
    const [cancelModalOpen, setCancelModalOpen] = useState(false);
    const [rescheduleModalOpen, setRescheduleModalOpen] = useState(false);

    const form = useForm({
        idempotency_key: idempotencyKey,
    });

    const isConfirmed = booking.status === 'confirmed';
    const isPending = booking.status === 'pending_payment';
    const isCancelled = booking.status === 'cancelled';
    const canCancel = isPending || isConfirmed;

    const handlePay = (e) => {
        e.preventDefault();
        if (form.processing || expired || !isPending) return;
        form.post(payUrl, {
            preserveScroll: true,
        });
    };

    const startLocal = new Date(booking.start_at_utc).toLocaleString('vi-VN', {
        timeZone: booking.business_timezone || 'Asia/Ho_Chi_Minh',
        dateStyle: 'medium',
        timeStyle: 'short',
    });

    return (
        <PublicLayout>
            <Head title={`Thanh toán cọc — ${booking.booking_code}`} />

            <div className="max-w-2xl w-full mx-auto px-4 sm:px-6 py-8 sm:py-10 space-y-5">
                <div className="flex items-center justify-between gap-3 flex-wrap">
                    <div>
                        <h1 className="theme-heading text-xl sm:text-2xl font-bold">
                            {isConfirmed
                                ? 'Đã xác nhận đặt lịch'
                                : isCancelled
                                  ? 'Lịch hẹn đã được hủy'
                                  : 'Thanh toán tiền cọc'}
                        </h1>
                        <p className="text-xs font-mono mt-1" style={{ color: 'var(--muted)' }}>
                            Mã đơn: {booking.booking_code}
                        </p>
                    </div>
                    <Link
                        href="/"
                        className="theme-btn-outline focus-ring px-3 py-1.5 text-xs font-semibold"
                    >
                        ← Về trang đặt lịch
                    </Link>
                </div>

                {flash?.success && (
                    <div role="status" className="rounded-lg p-3.5 text-sm font-medium badge-confirmed">
                        {flash.success}
                    </div>
                )}

                {form.errors.payment && (
                    <div role="alert" className="rounded-lg p-3.5 text-sm font-medium badge-cancelled">
                        {form.errors.payment}
                    </div>
                )}

                {isConfirmed && payment ? (
                    <div className="rounded-lg p-4 text-sm badge-confirmed space-y-1">
                        <div className="font-semibold">Thanh toán cọc thành công</div>
                        <p className="text-xs">
                            Mã giao dịch: <code>{payment.gateway_ref}</code> ({payment.provider}) · Số tiền:{' '}
                            <strong>{formatVND(payment.amount)}</strong>
                        </p>
                    </div>
                ) : isCancelled ? (
                    <div className="rounded-lg p-4 text-sm badge-cancelled space-y-1">
                        <div className="font-semibold">Đơn đã chuyển sang trạng thái cancelled</div>
                        <p className="text-xs">
                            Đã thu cọc: <strong>{formatVND(paidDepositAmount)}</strong> · Đã hoàn cọc:{' '}
                            <strong>{formatVND(refundedAmount)}</strong>
                        </p>
                    </div>
                ) : isPending ? (
                    expired ? (
                        <div role="alert" className="rounded-lg p-4 text-sm badge-expired">
                            <div className="font-semibold">Thời gian giữ chỗ đã hết hạn</div>
                            <p className="text-xs mt-1">
                                Vui lòng quay lại trang đặt lịch để chọn khung giờ mới.
                            </p>
                        </div>
                    ) : (
                        <div className="rounded-lg p-3.5 flex items-center justify-between gap-3 badge-pending_payment">
                            <span className="text-xs sm:text-sm font-medium">Thời gian giữ chỗ còn lại</span>
                            <CountdownTimer
                                expiresAtIso={booking.hold_expires_at}
                                onExpire={() => setExpired(true)}
                            />
                        </div>
                    )
                ) : (
                    <div className="rounded-lg p-4 text-sm badge-cancelled">
                        Trạng thái đơn hiện tại: <code className="font-semibold">{booking.status}</code>
                    </div>
                )}

                <div className="theme-card p-5 space-y-4">
                    <h2 className="theme-heading text-base font-bold border-b pb-2.5" style={{ borderColor: 'var(--border)' }}>
                        Tóm tắt đơn đặt lịch
                    </h2>
                    <dl className="space-y-2.5 text-sm">
                        <div className="flex justify-between gap-2">
                            <dt style={{ color: 'var(--muted)' }}>Cửa hàng</dt>
                            <dd className="font-medium text-right">{booking.business_name}</dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt style={{ color: 'var(--muted)' }}>Khách hàng</dt>
                            <dd className="font-medium text-right">
                                {booking.customer_name} · {booking.customer_phone}
                                {booking.customer_email && (
                                    <span className="block text-xs font-normal" style={{ color: 'var(--muted)' }}>
                                        {booking.customer_email}
                                    </span>
                                )}
                            </dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt style={{ color: 'var(--muted)' }}>Dịch vụ</dt>
                            <dd className="font-semibold text-right">{booking.service_name} ({booking.duration_minutes}p)</dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt style={{ color: 'var(--muted)' }}>Chuyên viên</dt>
                            <dd className="font-medium text-right">{booking.staff_name}</dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt style={{ color: 'var(--muted)' }}>Thời gian hẹn</dt>
                            <dd className="font-semibold text-right tabular-nums">
                                {startLocal}
                                <span className="block text-[11px] font-normal" style={{ color: 'var(--muted)' }}>
                                    {booking.business_timezone}
                                </span>
                            </dd>
                        </div>
                    </dl>

                    <div className="border-t pt-3 space-y-2 text-sm" style={{ borderColor: 'var(--border)' }}>
                        {(booking.discount_amount ?? 0) > 0 && (
                            <>
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--muted)' }}>Giá gốc dịch vụ</span>
                                    <span className="font-medium tabular-nums">{formatVND(booking.subtotal_amount ?? booking.total_amount)}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--muted)' }}>
                                        Giảm giá {booking.voucher_code ? `(${booking.voucher_code})` : ''}
                                    </span>
                                    <span className="font-semibold tabular-nums" style={{ color: 'var(--primary)' }}>
                                        -{formatVND(booking.discount_amount)}
                                    </span>
                                </div>
                            </>
                        )}
                        <div className="flex justify-between">
                            <span style={{ color: 'var(--muted)' }}>
                                Tổng giá dịch vụ{(booking.discount_amount ?? 0) > 0 ? ' (sau giảm)' : ''}
                            </span>
                            <span className="font-medium tabular-nums">{formatVND(booking.total_amount)}</span>
                        </div>
                        <div className="flex justify-between items-baseline">
                            <span className="font-semibold">Tiền cọc thanh toán ngay</span>
                            <span className="text-lg font-bold tabular-nums" style={{ color: 'var(--accent)' }}>
                                {formatVND(booking.deposit_amount)}
                            </span>
                        </div>
                        <div className="flex justify-between text-xs" style={{ color: 'var(--muted)' }}>
                            <span>Thanh toán còn lại tại cửa hàng</span>
                            <span className="tabular-nums">
                                {formatVND(booking.total_amount - booking.deposit_amount)}
                            </span>
                        </div>
                    </div>

                    {policy && (
                        <div className="rounded-lg p-3 text-xs space-y-1" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>
                            <div className="font-semibold" style={{ color: 'var(--text)' }}>{policy.name}</div>
                            <p>
                                Hủy ≥ {policy.full_refund_hours_before}h hoàn {policy.full_refund_percent}% cọc ·{' '}
                                {policy.partial_refund_hours_before}h–{policy.full_refund_hours_before}h hoàn {policy.partial_refund_percent}% ·{' '}
                                &lt; {policy.partial_refund_hours_before}h hoàn {policy.late_cancel_refund_percent}%.
                            </p>
                            <p>
                                Đổi lịch tối đa {policy.max_reschedules} lần trước giờ hẹn ≥ {policy.reschedule_hours_before}h.
                            </p>
                        </div>
                    )}

                    {isPending && (
                        <form onSubmit={handlePay} className="pt-1">
                            <button
                                type="submit"
                                disabled={form.processing || expired}
                                className="theme-btn-primary focus-ring w-full py-3 px-4 text-sm font-semibold disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'Đang xử lý thanh toán...'
                                    : expired
                                      ? 'Đã hết thời gian giữ chỗ'
                                      : `Xác nhận thanh toán cọc ${formatVND(booking.deposit_amount)} (Mock)`}
                            </button>
                            <p className="text-[11px] text-center mt-2" style={{ color: 'var(--muted)' }}>
                                Số tiền cọc luôn được tính từ máy chủ; không nhận giá từ trình duyệt.
                            </p>
                        </form>
                    )}

                    {isConfirmed && reschedulePreview && (
                        <div className="pt-1 border-t space-y-2" style={{ borderColor: 'var(--border)' }}>
                            <button
                                type="button"
                                disabled={!reschedulePreview.allowed}
                                onClick={() => setRescheduleModalOpen(true)}
                                className="theme-btn-outline focus-ring w-full py-2.5 px-4 text-sm font-semibold disabled:opacity-50"
                            >
                                Đổi lịch hẹn ({reschedulePreview.reschedules_used}/{reschedulePreview.max_reschedules} lần đã dùng)
                            </button>
                            {!reschedulePreview.allowed && reschedulePreview.reason && (
                                <p className="text-[11px] text-center" style={{ color: 'var(--muted)' }}>
                                    {reschedulePreview.reason}
                                </p>
                            )}
                        </div>
                    )}

                    {canCancel && (
                        <div className="pt-1 border-t" style={{ borderColor: 'var(--border)' }}>
                            <button
                                type="button"
                                onClick={() => setCancelModalOpen(true)}
                                className="theme-btn-outline focus-ring w-full py-2.5 px-4 text-sm font-semibold"
                            >
                                Hủy lịch hẹn
                            </button>
                        </div>
                    )}
                </div>
            </div>

            <CancelBookingModal
                open={cancelModalOpen}
                onClose={() => setCancelModalOpen(false)}
                cancelUrl={cancelUrl}
                bookingCode={booking.booking_code}
                preview={cancellationPreview}
            />

            <RescheduleBookingModal
                open={rescheduleModalOpen}
                onClose={() => setRescheduleModalOpen(false)}
                rescheduleUrl={rescheduleUrl}
                rescheduleSlotsUrl={rescheduleSlotsUrl}
                booking={booking}
                preview={reschedulePreview}
                dates={rescheduleDates}
                staffProfiles={rescheduleStaffProfiles}
            />
        </PublicLayout>
    );
}
