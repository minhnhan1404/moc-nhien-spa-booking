import { useEffect, useRef, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import HeroSlider from '@/Components/Booking/HeroSlider';
import {
    computeDeposit,
    formatDepositLabel,
    formatVND,
} from '@/data/mockBooking';

export default function Home({
    business,
    services = [],
    staffProfiles = [],
    dates = [],
    selectedDate,
    selectedServiceId,
    selectedStaffId,
    slots = [],
    availableVouchers = [],
}) {
    const [selectedSlotUtc, setSelectedSlotUtc] = useState(null);
    const [liveSlots, setLiveSlots] = useState(slots);
    const [slotsReloading, setSlotsReloading] = useState(false);
    const [checkoutOpen, setCheckoutOpen] = useState(false);
    const [toast, setToast] = useState(null);
    const [voucherPreview, setVoucherPreview] = useState(null);
    const [voucherError, setVoucherError] = useState(null);
    const [voucherChecking, setVoucherChecking] = useState(false);
    const selectedSlotUtcRef = useRef(selectedSlotUtc);
    const liveSlotsRef = useRef(liveSlots);
    selectedSlotUtcRef.current = selectedSlotUtc;
    liveSlotsRef.current = liveSlots;

    const { auth } = usePage().props;
    const authUser = auth?.user;

    const form = useForm({
        service_id: selectedServiceId ?? '',
        staff_profile_id: selectedStaffId ?? '',
        start_at_utc: '',
        customer_name: authUser?.name ?? '',
        customer_phone: authUser?.phone ?? '',
        customer_email: authUser?.email ?? '',
        voucher_code: '',
    });

    const service = services.find((s) => s.id === selectedServiceId) || services[0];
    const staff = staffProfiles.find((s) => s.id === selectedStaffId) || staffProfiles[0];
    const dateObj = dates.find((d) => d.key === selectedDate) || dates[0];
    const effectiveSlot =
        liveSlots.find((s) => s.start_at_utc === selectedSlotUtc && s.status === 'available') ||
        liveSlots.find((s) => s.status === 'available') ||
        liveSlots[0];
    const deposit = service ? computeDeposit(service) : 0;

    useEffect(() => {
        setLiveSlots(slots);
    }, [slots]);

    useEffect(() => {
        setVoucherPreview(null);
        setVoucherError(null);
    }, [selectedServiceId]);

    const applyVoucherPreview = async (codeOverride) => {
        const rawCode = (codeOverride ?? form.data.voucher_code ?? '').trim();
        if (!rawCode) {
            setVoucherPreview(null);
            setVoucherError('Vui lòng nhập mã giảm giá.');
            return;
        }
        if (!service || voucherChecking) return;

        setVoucherChecking(true);
        setVoucherError(null);
        setVoucherPreview(null);

        try {
            const { data } = await window.axios.post('/vouchers/preview', {
                code: rawCode,
                service_id: service.id,
                customer_phone: form.data.customer_phone || null,
            });
            setVoucherPreview(data);
        } catch (err) {
            const msg =
                err?.response?.data?.message ||
                'Không thể áp dụng mã giảm giá. Vui lòng thử lại.';
            setVoucherError(msg);
        } finally {
            setVoucherChecking(false);
        }
    };

    useEffect(() => {
        if (!window.Echo || !selectedStaffId || !selectedDate) return undefined;

        const channelName = `slots.${selectedStaffId}.${selectedDate}`;
        const channel = window.Echo.channel(channelName);

        const applySlotEvent = (payload) => {
            if (!payload?.start_time || !payload?.status) return;
            const targetTime = payload.start_time;
            const endTime = payload.end_time || payload.start_time;
            const nextStatus = payload.status;
            const isOverlapping = (slot) =>
                slot.time >= targetTime && (slot.time < endTime || slot.time === targetTime);

            setLiveSlots((prev) =>
                prev.map((slot) => (isOverlapping(slot) ? { ...slot, status: nextStatus } : slot))
            );

            if (nextStatus === 'held' || nextStatus === 'booked') {
                const affectedSlot = liveSlotsRef.current.find(
                    (slot) => isOverlapping(slot) && slot.start_at_utc === selectedSlotUtcRef.current
                );
                if (affectedSlot) {
                    setSelectedSlotUtc(null);
                    setToast('Khung giờ bạn đang chọn vừa được người khác giữ hoặc đặt.');
                }
            }
        };

        channel.listen('SlotHeld', applySlotEvent);
        channel.listen('SlotBooked', applySlotEvent);
        channel.listen('SlotReleased', applySlotEvent);

        return () => {
            window.Echo.leave(channelName);
        };
    }, [selectedStaffId, selectedDate]);

    useEffect(() => {
        if (!toast) return undefined;
        const t = window.setTimeout(() => setToast(null), 2600);
        return () => window.clearTimeout(t);
    }, [toast]);

    const reloadSlots = (nextParams) => {
        setSlotsReloading(true);
        router.get(
            '/',
            {
                date: nextParams.date ?? selectedDate,
                service_id: nextParams.service_id ?? selectedServiceId,
                staff_id: nextParams.staff_id ?? selectedStaffId,
            },
            {
                only: ['slots', 'selectedDate', 'selectedServiceId', 'selectedStaffId'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setSlotsReloading(false),
            }
        );
    };

    const openCheckout = () => {
        if (!service || !staff || !effectiveSlot || effectiveSlot.status !== 'available') {
            setToast('Vui lòng chọn một khung giờ còn trống.');
            return;
        }
        form.clearErrors();
        form.setData({
            ...form.data,
            service_id: service.id,
            staff_profile_id: staff.id,
            start_at_utc: effectiveSlot.start_at_utc,
        });
        setCheckoutOpen(true);
    };

    const submitBooking = (e) => {
        e.preventDefault();
        form.post('/bookings', {
            preserveScroll: true,
        });
    };

    if (!business || !service || !staff || !dateObj) {
        return (
            <PublicLayout>
                <Head title="Đặt lịch" />
                <div className="max-w-3xl mx-auto px-4 py-16 text-center text-sm" style={{ color: 'var(--muted)' }}>
                    Chưa có dữ liệu dịch vụ hoặc chuyên viên. Hãy chạy <code>php artisan db:seed</code>.
                </div>
            </PublicLayout>
        );
    }

    return (
        <PublicLayout onOpenLookup={() => setToast('Mô phỏng tra cứu lịch hẹn bằng mã booking_code.')}>
            <Head title={`${business.name} — Đặt lịch`} />
            <HeroSlider />

            <div className="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 py-6 sm:py-8">
                <nav aria-label="Tiến trình đặt lịch" className="mb-6 flex items-center gap-2 sm:gap-4 text-xs sm:text-sm overflow-x-auto no-scrollbar pb-1">
                    <div className="inline-flex items-center gap-2 shrink-0 font-semibold">
                        <span className="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs" style={{ background: 'var(--primary)', color: 'var(--on-primary)' }}>1</span>
                        <span>Dịch vụ</span>
                    </div>
                    <span className="h-px w-6 sm:w-10 shrink-0" style={{ background: 'var(--border)' }} aria-hidden="true" />
                    <div className="inline-flex items-center gap-2 shrink-0 font-semibold">
                        <span className="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs" style={{ background: 'var(--primary)', color: 'var(--on-primary)' }}>2</span>
                        <span>Nhân viên &amp; Giờ</span>
                    </div>
                    <span className="h-px w-6 sm:w-10 shrink-0" style={{ background: 'var(--border)' }} aria-hidden="true" />
                    <div className="inline-flex items-center gap-2 shrink-0" style={{ color: 'var(--muted)' }}>
                        <span className="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs border" style={{ borderColor: 'var(--border)' }}>3</span>
                        <span>Đặt cọc</span>
                    </div>
                </nav>

                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <div className="lg:col-span-8 space-y-7 min-w-0">
                        <section aria-labelledby="sec-services">
                            <div className="flex items-baseline justify-between mb-3">
                                <h2 id="sec-services" className="theme-heading text-lg font-bold">1. Chọn gói dịch vụ</h2>
                                <span className="text-xs" style={{ color: 'var(--muted)' }}>{services.length} gói khả dụng</span>
                            </div>
                            {business?.guide_before_booking && (
                                <p className="mb-3 rounded-xl border px-3.5 py-2.5 text-xs leading-relaxed" style={{ background: 'var(--elevated)', borderColor: 'var(--border)', color: 'var(--muted)' }}>
                                    {business.guide_before_booking}
                                </p>
                            )}
                            <div className="space-y-3" role="radiogroup" aria-label="Danh sách dịch vụ">
                                {services.map((svc) => {
                                    const selected = svc.id === service.id;
                                    return (
                                        <button
                                            key={svc.id}
                                            type="button"
                                            role="radio"
                                            aria-checked={selected}
                                            onClick={() => {
                                                if (svc.id === service.id) return;
                                                const eligible = staffProfiles.filter((st) => !st.service_ids || st.service_ids.includes(svc.id));
                                                const nextStaffId = eligible.some((st) => st.id === staff.id) ? staff.id : (eligible[0]?.id ?? staff.id);
                                                reloadSlots({ service_id: svc.id, staff_id: nextStaffId });
                                            }}
                                            className={`focus-ring w-full text-left theme-card p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 ${selected ? 'fx-pop' : ''}`}
                                            style={selected ? { border: '2px solid var(--primary)' } : undefined}
                                        >
                                            <div className="flex items-start gap-3 min-w-0 flex-1">
                                                {svc.image_url && (
                                                    <img
                                                        src={svc.image_url}
                                                        alt={svc.name}
                                                        className="h-16 w-20 shrink-0 rounded-lg object-cover border"
                                                        style={{ borderColor: 'var(--border)' }}
                                                    />
                                                )}
                                                <div className="space-y-1.5 min-w-0">
                                                    <div className="flex items-center gap-2 flex-wrap">
                                                        <span className="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full border" style={selected ? { borderColor: 'var(--primary)', background: 'var(--primary)', color: 'var(--on-primary)' } : { borderColor: 'var(--muted)' }}>
                                                            {selected && <span className="h-1.5 w-1.5 rounded-full bg-current" />}
                                                        </span>
                                                        <span className="font-semibold text-sm sm:text-base">{svc.name}</span>
                                                        {svc.category_name && (
                                                            <span className="rounded-full px-2 py-0.5 text-[10px] font-semibold" style={{ background: 'var(--accent-soft)', color: 'var(--primary)' }}>
                                                                {svc.category_name}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="text-xs sm:text-sm leading-relaxed" style={{ color: 'var(--muted)' }}>{svc.short_desc || svc.desc}</p>
                                                    <div className="flex items-center gap-2 flex-wrap pt-0.5">
                                                        <span className="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium" style={{ background: 'var(--elevated)', color: 'var(--text)' }}>{svc.duration} phút</span>
                                                        <span className="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>Đệm {svc.buffer}p</span>
                                                        {svc.surcharge_amount > 0 && (
                                                            <span className="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium" style={{ background: 'var(--st-pending-bg)', color: 'var(--st-pending-fg)' }}>Phụ phí +{formatVND(svc.surcharge_amount)}</span>
                                                        )}
                                                        <span className="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold" style={{ background: 'var(--accent-soft)', color: 'var(--primary)' }}>{formatDepositLabel(svc)}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div className="sm:text-right shrink-0">
                                                <span className="text-base sm:text-lg font-bold tabular-nums">{formatVND(svc.price)}</span>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        </section>

                        <section aria-labelledby="sec-staff">
                            <h2 id="sec-staff" className="theme-heading text-lg font-bold mb-3">2. Chọn nhân viên / chuyên viên</h2>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                {staffProfiles
                                    .filter((st) => !st.service_ids || st.service_ids.includes(service.id))
                                    .map((st) => {
                                    const selected = st.id === staff.id;
                                    return (
                                        <button
                                            key={st.id}
                                            type="button"
                                            onClick={() => st.id !== staff.id && reloadSlots({ staff_id: st.id })}
                                            className={`focus-ring theme-card p-3 flex items-center gap-3 text-left ${selected ? 'fx-pop' : ''}`}
                                            style={selected ? { border: '2px solid var(--primary)', background: 'var(--elevated)' } : undefined}
                                        >
                                            <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-xs font-bold" style={{ background: selected ? 'var(--primary)' : 'var(--accent-soft)', color: selected ? 'var(--on-primary)' : 'var(--accent)' }}>
                                                {st.initials}
                                            </span>
                                            <div className="min-w-0">
                                                <div className="text-sm font-semibold truncate">{st.name}</div>
                                                <div className="text-xs truncate" style={{ color: 'var(--muted)' }}>{st.role}</div>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        </section>

                        <section aria-labelledby="sec-date">
                            <div className="flex items-center justify-between gap-2 mb-3 flex-wrap">
                                <h2 id="sec-date" className="theme-heading text-lg font-bold">3. Chọn ngày &amp; khung giờ</h2>
                                <span className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[11px] font-mono font-medium" style={{ background: 'var(--elevated)', color: 'var(--muted)', border: '1px solid var(--border)' }}>
                                    Partial reload: only ['slots']
                                </span>
                            </div>

                            <div className="flex gap-2 overflow-x-auto no-scrollbar pb-2" role="listbox" aria-label="Chọn ngày">
                                {dates.map((d) => {
                                    const active = d.key === selectedDate;
                                    return (
                                        <button
                                            key={d.key}
                                            type="button"
                                            role="option"
                                            aria-selected={active}
                                            onClick={() => d.key !== selectedDate && reloadSlots({ date: d.key })}
                                            className="focus-ring shrink-0 min-w-[78px] px-3 py-2.5 flex flex-col items-center gap-0.5 transition-colors"
                                            style={{ borderRadius: 'var(--radius-btn)', border: `1px solid ${active ? 'var(--primary)' : 'var(--border)'}`, background: active ? 'var(--primary)' : 'var(--surface)', color: active ? 'var(--on-primary)' : 'var(--text)' }}
                                        >
                                            <span className="text-[11px] font-medium opacity-85">{d.dow}</span>
                                            <span className="text-sm font-bold tabular-nums">{d.day}</span>
                                            <span className="text-[10px] opacity-80">{d.label}</span>
                                        </button>
                                    );
                                })}
                            </div>

                            <div id="slots-grid" className={`mt-3 grid grid-cols-2 sm:grid-cols-4 md:grid-cols-5 gap-2.5 transition-opacity ${slotsReloading ? 'slots-reloading' : ''}`}>
                                {liveSlots.map((s) => {
                                    if (s.status === 'held') {
                                        return (
                                            <button key={s.start_at_utc} type="button" disabled className="slot-held px-3 py-2.5 flex flex-col items-center justify-center gap-1 text-center">
                                                <span className="text-sm font-semibold tabular-nums">{s.time}</span>
                                                <span className="text-[11px] font-medium">Đang giữ</span>
                                            </button>
                                        );
                                    }
                                    if (s.status === 'booked') {
                                        return (
                                            <button key={s.start_at_utc} type="button" disabled className="slot-booked px-3 py-2.5 flex flex-col items-center justify-center gap-1 text-center">
                                                <span className="text-sm font-semibold tabular-nums line-through">{s.time}</span>
                                                <span className="text-[11px] font-medium">Đã kín</span>
                                            </button>
                                        );
                                    }
                                    const isSelected = s.start_at_utc === effectiveSlot?.start_at_utc;
                                    return (
                                        <button
                                            key={s.start_at_utc}
                                            type="button"
                                            onClick={() => setSelectedSlotUtc(s.start_at_utc)}
                                            className={`focus-ring fx-in ${isSelected ? 'slot-selected fx-pop' : 'slot-available'} px-3 py-2.5 flex flex-col items-center justify-center gap-1 text-center transition-colors`}
                                            aria-pressed={isSelected}
                                        >
                                            <span className="text-sm font-bold tabular-nums">{s.time}</span>
                                            <span className="text-[11px] font-medium opacity-85">{isSelected ? 'Đang chọn' : 'Trống'}</span>
                                        </button>
                                    );
                                })}
                            </div>
                        </section>
                    </div>

                    <aside className="lg:col-span-4 lg:sticky lg:top-6" aria-label="Tóm tắt đặt lịch">
                        <div className="theme-card p-5 space-y-4">
                            <div className="flex items-center justify-between border-b pb-3" style={{ borderColor: 'var(--border)' }}>
                                <h2 className="theme-heading text-base font-bold">Tóm tắt đặt lịch</h2>
                                <span className="text-xs font-medium px-2 py-0.5 rounded-full" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>Bước 3/3</span>
                            </div>
                            <dl className="space-y-3 text-sm">
                                <div className="flex justify-between gap-2"><dt style={{ color: 'var(--muted)' }}>Dịch vụ</dt><dd className="font-semibold text-right">{service.name}</dd></div>
                                <div className="flex justify-between gap-2"><dt style={{ color: 'var(--muted)' }}>Thời lượng</dt><dd className="font-medium text-right">{service.duration}p (+{service.buffer}p đệm)</dd></div>
                                <div className="flex justify-between gap-2"><dt style={{ color: 'var(--muted)' }}>Chuyên viên</dt><dd className="font-medium text-right">{staff.name}</dd></div>
                                <div className="flex justify-between gap-2">
                                    <dt style={{ color: 'var(--muted)' }}>Ngày &amp; Giờ</dt>
                                    <dd className="font-semibold text-right tabular-nums">
                                        {dateObj.dow} {dateObj.day}, {effectiveSlot?.time}
                                        <span className="block text-[11px] font-normal" style={{ color: 'var(--muted)' }}>{business.timezone} · UTC: {effectiveSlot?.utc}</span>
                                    </dd>
                                </div>
                            </dl>
                            <div className="border-t pt-3 space-y-2 text-sm" style={{ borderColor: 'var(--border)' }}>
                                <div className="flex justify-between"><span style={{ color: 'var(--muted)' }}>Tổng dịch vụ</span><span className="font-medium tabular-nums">{formatVND(service.price)}</span></div>
                                <div className="flex justify-between items-baseline"><span className="font-semibold">Tiền cọc thanh toán ngay</span><span className="text-lg font-bold tabular-nums" style={{ color: 'var(--accent)' }}>{formatVND(deposit)}</span></div>
                                <div className="flex justify-between text-xs" style={{ color: 'var(--muted)' }}><span>Thanh toán còn lại tại cửa hàng</span><span className="tabular-nums">{formatVND(service.price - deposit)}</span></div>
                            </div>
                            <div className="rounded-lg p-3 text-xs" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>{business.policy}</div>
                            <button
                                type="button"
                                onClick={openCheckout}
                                disabled={!effectiveSlot || effectiveSlot.status !== 'available'}
                                className="theme-btn-primary focus-ring w-full py-3 px-4 text-sm font-semibold disabled:opacity-50"
                            >
                                Giữ chỗ &amp; Thanh toán cọc →
                            </button>
                        </div>
                    </aside>
                </div>
            </div>

            {checkoutOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 modal-scrim" role="dialog" aria-modal="true" aria-labelledby="booking-modal-title" onClick={(e) => e.target === e.currentTarget && setCheckoutOpen(false)}>
                    <div className="preview-canvas theme-card w-full max-w-lg p-5 sm:p-6">
                        <div className="flex items-start justify-between gap-3 border-b pb-3 mb-4" style={{ borderColor: 'var(--border)' }}>
                            <div>
                                <h2 id="booking-modal-title" className="theme-heading text-lg font-bold">Thông tin đặt lịch</h2>
                            </div>
                            <button type="button" onClick={() => setCheckoutOpen(false)} className="focus-ring px-2 py-1 text-lg" aria-label="Đóng">×</button>
                        </div>

                        <form onSubmit={submitBooking} noValidate className="space-y-3.5">
                            {authUser && (
                                <p className="rounded-lg px-3 py-2 text-xs" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>
                                    Thông tin được điền từ tài khoản của bạn — có thể sửa nếu đặt hộ.
                                </p>
                            )}
                            {form.errors.start_at_utc && (
                                <div role="alert" className="rounded-lg p-3 text-xs font-medium badge-cancelled">{form.errors.start_at_utc}</div>
                            )}
                            <div>
                                <label htmlFor="customer_name" className="block text-xs font-semibold mb-1">Họ và tên *</label>
                                <input
                                    id="customer_name"
                                    type="text"
                                    aria-invalid={Boolean(form.errors.customer_name)}
                                    aria-describedby={form.errors.customer_name ? 'customer_name_error' : undefined}
                                    value={form.data.customer_name}
                                    onChange={(e) => form.setData('customer_name', e.target.value)}
                                    className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                    style={{ borderColor: form.errors.customer_name ? '#dc2626' : 'var(--border)', background: 'var(--surface)', color: 'var(--text)' }}
                                    placeholder="Nguyễn Minh Anh"
                                />
                                {form.errors.customer_name && (
                                    <p id="customer_name_error" role="alert" className="text-xs text-red-700 font-medium mt-1">
                                        {form.errors.customer_name}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="customer_phone" className="block text-xs font-semibold mb-1">Số điện thoại *</label>
                                <input
                                    id="customer_phone"
                                    type="tel"
                                    inputMode="tel"
                                    aria-invalid={Boolean(form.errors.customer_phone)}
                                    aria-describedby={form.errors.customer_phone ? 'customer_phone_error' : undefined}
                                    value={form.data.customer_phone}
                                    onChange={(e) => form.setData('customer_phone', e.target.value)}
                                    className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                    style={{ borderColor: form.errors.customer_phone ? '#dc2626' : 'var(--border)', background: 'var(--surface)', color: 'var(--text)' }}
                                    placeholder="0901234567"
                                />
                                {form.errors.customer_phone && (
                                    <p id="customer_phone_error" role="alert" className="text-xs text-red-700 font-medium mt-1">
                                        {form.errors.customer_phone}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="customer_email" className="block text-xs font-semibold mb-1">Email (tùy chọn)</label>
                                <input
                                    id="customer_email"
                                    type="email"
                                    aria-invalid={Boolean(form.errors.customer_email)}
                                    aria-describedby={form.errors.customer_email ? 'customer_email_error' : undefined}
                                    value={form.data.customer_email}
                                    onChange={(e) => form.setData('customer_email', e.target.value)}
                                    className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                    style={{ borderColor: form.errors.customer_email ? '#dc2626' : 'var(--border)', background: 'var(--surface)', color: 'var(--text)' }}
                                    placeholder="ten@domain.com"
                                />
                                {form.errors.customer_email && (
                                    <p id="customer_email_error" role="alert" className="text-xs text-red-700 font-medium mt-1">
                                        {form.errors.customer_email}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="voucher_code" className="block text-xs font-semibold mb-1">Mã giảm giá (tùy chọn)</label>
                                <div className="flex gap-2">
                                    <input
                                        id="voucher_code"
                                        type="text"
                                        aria-invalid={Boolean(form.errors.voucher_code || voucherError)}
                                        aria-describedby={(form.errors.voucher_code || voucherError) ? 'voucher_code_error' : undefined}
                                        value={form.data.voucher_code}
                                        onChange={(e) => {
                                            form.setData('voucher_code', e.target.value.toUpperCase());
                                            setVoucherPreview(null);
                                            setVoucherError(null);
                                        }}
                                        className="flex-1 min-w-0 rounded-lg border px-3 py-2 text-sm font-mono focus-ring"
                                        style={{ borderColor: (form.errors.voucher_code || voucherError) ? '#dc2626' : 'var(--border)', background: 'var(--surface)', color: 'var(--text)' }}
                                        placeholder="VD: CHAO10"
                                    />
                                    <button
                                        type="button"
                                        disabled={voucherChecking}
                                        onClick={() => applyVoucherPreview()}
                                        className="theme-btn-outline focus-ring shrink-0 px-3 py-2 text-xs font-semibold disabled:opacity-60"
                                    >
                                        {voucherChecking ? 'Đang kiểm...' : 'Áp dụng'}
                                    </button>
                                </div>
                                {(form.errors.voucher_code || voucherError) && (
                                    <p id="voucher_code_error" role="alert" className="text-xs text-red-700 font-medium mt-1">
                                        {form.errors.voucher_code || voucherError}
                                    </p>
                                )}
                                {voucherPreview?.valid && (
                                    <p role="status" className="text-xs font-medium mt-1" style={{ color: 'var(--primary)' }}>
                                        Đã áp dụng {voucherPreview.code}: giảm {formatVND(voucherPreview.discount_amount)}
                                    </p>
                                )}
                                {availableVouchers.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5 mt-2">
                                        {availableVouchers.map((v) => (
                                            <button
                                                key={v.code}
                                                type="button"
                                                title={v.description || v.name}
                                                onClick={() => {
                                                    form.setData('voucher_code', v.code);
                                                    setVoucherError(null);
                                                    applyVoucherPreview(v.code);
                                                }}
                                                className="rounded-md px-2 py-1 text-[11px] font-mono font-semibold focus-ring"
                                                style={{ background: 'var(--accent-soft)', color: 'var(--accent)', border: '1px solid var(--border)' }}
                                            >
                                                {v.code}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                            <dl className="space-y-1.5 text-xs pt-2 border-t" style={{ borderColor: 'var(--border)' }}>
                                <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Dịch vụ</dt><dd className="font-semibold text-right">{service.name}</dd></div>
                                <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Thời gian</dt><dd className="font-medium tabular-nums">{dateObj.dow} {dateObj.day}, {effectiveSlot?.time}</dd></div>
                                <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Giá gốc</dt><dd className="font-medium tabular-nums">{formatVND(voucherPreview?.subtotal_amount ?? service.price)}</dd></div>
                                {voucherPreview?.discount_amount > 0 && (
                                    <>
                                        <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Giảm giá ({voucherPreview.code})</dt><dd className="font-semibold tabular-nums" style={{ color: 'var(--primary)' }}>-{formatVND(voucherPreview.discount_amount)}</dd></div>
                                        <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Tổng sau giảm</dt><dd className="font-bold tabular-nums">{formatVND(voucherPreview.total_amount)}</dd></div>
                                    </>
                                )}
                                <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Tiền cọc</dt><dd className="font-bold tabular-nums" style={{ color: 'var(--accent)' }}>{formatVND(voucherPreview?.deposit_amount ?? deposit)}</dd></div>
                            </dl>
                            <div className="flex flex-col sm:flex-row gap-2.5 pt-1">
                                <button type="submit" disabled={form.processing} className="theme-btn-primary focus-ring flex-1 py-2.5 px-4 text-sm font-semibold disabled:opacity-60">
                                    {form.processing ? 'Đang giữ chỗ...' : 'Xác nhận giữ chỗ →'}
                                </button>
                                <button type="button" onClick={() => setCheckoutOpen(false)} className="theme-btn-outline focus-ring py-2.5 px-4 text-sm font-semibold">Đóng</button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {toast && (
                <div
                    role="status"
                    aria-live="polite"
                    className="fixed bottom-5 right-5 z-50 rounded-lg border px-4 py-2.5 text-sm font-medium shadow-xl"
                    style={{ backgroundColor: 'var(--primary)', borderColor: 'var(--primary-hover)', color: 'var(--on-primary)' }}
                >
                    {toast}
                </div>
            )}
        </PublicLayout>
    );
}
