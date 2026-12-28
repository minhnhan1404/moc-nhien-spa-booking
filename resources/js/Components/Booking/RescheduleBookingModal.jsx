import { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';

export default function RescheduleBookingModal({
    open,
    onClose,
    rescheduleUrl,
    rescheduleSlotsUrl,
    booking,
    preview,
    dates = [],
    staffProfiles = [],
}) {
    const [selectedDate, setSelectedDate] = useState(dates[0]?.key || '');
    const [selectedStaffId, setSelectedStaffId] = useState(booking.staff_profile_id || staffProfiles[0]?.id || '');
    const [slots, setSlots] = useState([]);
    const [loadingSlots, setLoadingSlots] = useState(false);
    const [fetchError, setFetchError] = useState(null);

    const form = useForm({
        staff_profile_id: booking.staff_profile_id || '',
        start_at_utc: '',
        reason: '',
    });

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

    useEffect(() => {
        if (!open || !selectedDate || !selectedStaffId || !rescheduleSlotsUrl) return undefined;
        let cancelled = false;

        const url = new URL(rescheduleSlotsUrl, window.location.origin);
        url.searchParams.set('date', selectedDate);
        url.searchParams.set('staff_id', String(selectedStaffId));

        setLoadingSlots(true);
        setFetchError(null);
        fetch(url.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((res) => {
                if (!res.ok) throw new Error('Không tải được danh sách khung giờ.');
                return res.json();
            })
            .then((data) => {
                if (cancelled) return;
                const nextSlots = Array.isArray(data.slots) ? data.slots : [];
                setSlots(nextSlots);
                form.setData((prev) => ({
                    ...prev,
                    staff_profile_id: selectedStaffId,
                    start_at_utc: nextSlots.some((s) => s.start_at_utc === prev.start_at_utc && s.status === 'available')
                        ? prev.start_at_utc
                        : '',
                }));
            })
            .catch(() => {
                if (!cancelled) setFetchError('Không tải được khung giờ trống. Vui lòng thử lại.');
            })
            .finally(() => {
                if (!cancelled) setLoadingSlots(false);
            });

        return () => {
            cancelled = true;
        };
    }, [open, selectedDate, selectedStaffId, rescheduleSlotsUrl]);

    if (!open) return null;

    const handleSubmit = (e) => {
        e.preventDefault();
        if (form.processing || !form.data.start_at_utc) return;
        form.post(rescheduleUrl, {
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
            aria-labelledby="reschedule-modal-title"
            onClick={(e) => e.target === e.currentTarget && !form.processing && onClose()}
        >
            <div className="preview-canvas theme-card w-full max-w-lg max-h-[90vh] overflow-y-auto p-5 sm:p-6 space-y-4">
                <div className="flex items-start justify-between gap-3 border-b pb-3" style={{ borderColor: 'var(--border)' }}>
                    <div>
                        <h2 id="reschedule-modal-title" className="theme-heading text-lg font-bold">
                            Đổi lịch hẹn
                        </h2>
                        <p className="text-xs font-mono mt-0.5" style={{ color: 'var(--muted)' }}>
                            Mã đơn: {booking.booking_code}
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

                {preview && (
                    <div className="rounded-lg p-3 text-xs" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>
                        Chính sách đổi lịch: tối đa <strong>{preview.max_reschedules}</strong> lần (đã dùng{' '}
                        <strong>{preview.reschedules_used}</strong>), trước giờ hẹn ≥{' '}
                        <strong>{preview.min_hours_before}h</strong>.
                    </div>
                )}

                {(form.errors.reschedule || form.errors.start_at_utc || form.errors.staff_profile_id || fetchError) && (
                    <div role="alert" className="rounded-lg p-3 text-xs font-medium badge-cancelled">
                        {form.errors.reschedule || form.errors.start_at_utc || form.errors.staff_profile_id || fetchError}
                    </div>
                )}

                <form onSubmit={handleSubmit} className="space-y-4">
                    <div>
                        <label htmlFor="reschedule_staff" className="block text-xs font-semibold mb-1.5">
                            Chọn chuyên viên
                        </label>
                        <select
                            id="reschedule_staff"
                            value={selectedStaffId}
                            onChange={(e) => setSelectedStaffId(Number(e.target.value))}
                            className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                            style={{ borderColor: 'var(--border)', background: 'var(--surface)', color: 'var(--text)' }}
                        >
                            {staffProfiles.map((st) => (
                                <option key={st.id} value={st.id}>
                                    {st.name} — {st.role}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <div className="text-xs font-semibold mb-1.5">Chọn ngày mới</div>
                        <div className="flex gap-2 overflow-x-auto no-scrollbar pb-1" role="listbox" aria-label="Chọn ngày đổi lịch">
                            {dates.map((d) => {
                                const active = d.key === selectedDate;
                                return (
                                    <button
                                        key={d.key}
                                        type="button"
                                        role="option"
                                        aria-selected={active}
                                        onClick={() => setSelectedDate(d.key)}
                                        className="focus-ring shrink-0 min-w-[70px] px-2.5 py-2 flex flex-col items-center gap-0.5 text-xs"
                                        style={{
                                            borderRadius: 'var(--radius-btn)',
                                            border: `1px solid ${active ? 'var(--primary)' : 'var(--border)'}`,
                                            background: active ? 'var(--primary)' : 'var(--surface)',
                                            color: active ? 'var(--on-primary)' : 'var(--text)',
                                        }}
                                    >
                                        <span className="opacity-85">{d.dow}</span>
                                        <span className="font-bold tabular-nums">{d.day}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <div>
                        <div className="text-xs font-semibold mb-1.5">Chọn khung giờ trống</div>
                        {loadingSlots ? (
                            <p className="text-xs py-3" style={{ color: 'var(--muted)' }}>Đang tải khung giờ...</p>
                        ) : (
                            <div className="grid grid-cols-3 sm:grid-cols-4 gap-2">
                                {slots.map((s) => {
                                    if (s.status !== 'available') {
                                        return (
                                            <button
                                                key={s.start_at_utc}
                                                type="button"
                                                disabled
                                                className={`${s.status === 'held' ? 'slot-held' : 'slot-booked'} px-2 py-2 text-xs font-semibold tabular-nums`}
                                            >
                                                {s.time}
                                            </button>
                                        );
                                    }
                                    const selected = form.data.start_at_utc === s.start_at_utc;
                                    return (
                                        <button
                                            key={s.start_at_utc}
                                            type="button"
                                            aria-pressed={selected}
                                            onClick={() => form.setData('start_at_utc', s.start_at_utc)}
                                            className={`focus-ring ${selected ? 'slot-selected' : 'slot-available'} px-2 py-2 text-xs font-bold tabular-nums`}
                                        >
                                            {s.time}
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    <div>
                        <label htmlFor="reschedule_reason" className="block text-xs font-semibold mb-1">
                            Lý do đổi lịch (tùy chọn)
                        </label>
                        <textarea
                            id="reschedule_reason"
                            rows={2}
                            maxLength={255}
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                            style={{ borderColor: 'var(--border)', background: 'var(--surface)', color: 'var(--text)' }}
                            placeholder="Ví dụ: Dời sang chiều cùng ngày..."
                        />
                    </div>

                    <div className="flex flex-col sm:flex-row gap-2.5 pt-1">
                        <button
                            type="submit"
                            disabled={form.processing || !form.data.start_at_utc}
                            className="theme-btn-primary focus-ring flex-1 py-2.5 px-4 text-sm font-semibold disabled:opacity-50"
                        >
                            {form.processing ? 'Đang đổi lịch...' : 'Xác nhận đổi lịch'}
                        </button>
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={form.processing}
                            className="theme-btn-outline focus-ring py-2.5 px-4 text-sm font-semibold"
                        >
                            Đóng
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
