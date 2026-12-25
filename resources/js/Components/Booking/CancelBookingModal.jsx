import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { formatVND } from '@/data/mockBooking';

export default function CancelBookingModal({
    open,
    onClose,
    cancelUrl,
    bookingCode,
    preview,
}) {
    const form = useForm({ reason: '' });

    useEffect(() => {
        if (!open) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && !form.processing) {
                onClose();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open, form.processing, onClose]);

    if (!open) return null;

    const handleSubmit = (e) => {
        e.preventDefault();
        if (form.processing) return;
        form.post(cancelUrl, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center p-4 modal-scrim"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cancel-modal-title"
            onClick={(e) => e.target === e.currentTarget && !form.processing && onClose()}
        >
            <div className="preview-canvas theme-card w-full max-w-md p-5 sm:p-6 space-y-4">
                <div className="flex items-start justify-between gap-3 border-b pb-3" style={{ borderColor: 'var(--border)' }}>
                    <div>
                        <h2 id="cancel-modal-title" className="theme-heading text-lg font-bold">
                            Xác nhận hủy lịch hẹn
                        </h2>
                        <p className="text-xs font-mono mt-0.5" style={{ color: 'var(--muted)' }}>
                            Mã đơn: {bookingCode}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={form.processing}
                        className="focus-ring px-2 py-1 text-lg"
                        aria-label="Đóng"
                    >
                        ×
                    </button>
                </div>

                {form.errors.cancellation && (
                    <div role="alert" className="rounded-lg p-3 text-xs font-medium badge-cancelled">
                        {form.errors.cancellation}
                    </div>
                )}

                {preview && (
                    <div className="rounded-lg p-3.5 text-xs space-y-1.5" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>
                        <div className="font-semibold" style={{ color: 'var(--text)' }}>
                            {preview.rule_label}
                        </div>
                        <div className="flex justify-between text-sm pt-1">
                            <span>Hoàn cọc dự kiến (tính từ máy chủ)</span>
                            <strong className="tabular-nums" style={{ color: 'var(--accent)' }}>
                                {formatVND(preview.refund_amount)} ({preview.refund_percent}%)
                            </strong>
                        </div>
                        <p className="text-[11px] pt-1">
                            Lưu ý: số tiền hoàn thực tế được tính lại tại thời điểm máy chủ xử lý nếu vừa bước qua mốc giờ chính sách.
                        </p>
                    </div>
                )}

                <form onSubmit={handleSubmit} className="space-y-3.5">
                    <div>
                        <label htmlFor="cancel_reason" className="block text-xs font-semibold mb-1">
                            Lý do hủy (tùy chọn)
                        </label>
                        <textarea
                            id="cancel_reason"
                            rows={2}
                            maxLength={255}
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                            style={{ borderColor: 'var(--border)', background: 'var(--surface)', color: 'var(--text)' }}
                            placeholder="Ví dụ: Bận công việc đột xuất..."
                        />
                        {form.errors.reason && <p className="text-xs text-red-600 mt-1">{form.errors.reason}</p>}
                    </div>

                    <div className="flex flex-col sm:flex-row gap-2.5 pt-1">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="theme-btn-primary focus-ring flex-1 py-2.5 px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            {form.processing ? 'Đang xử lý hủy...' : 'Xác nhận hủy lịch'}
                        </button>
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={form.processing}
                            className="theme-btn-outline focus-ring py-2.5 px-4 text-sm font-semibold"
                        >
                            Giữ lại lịch
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
