import { useEffect, useState } from 'react';
import { Head } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import HeroSlider from '@/Components/Booking/HeroSlider';
import {
    BUSINESS_MOCK,
    SERVICES_MOCK,
    STAFF_MOCK,
    UPCOMING_DATES,
    computeDeposit,
    formatDepositLabel,
    formatVND,
    getSlotsForDate,
} from '@/data/mockBooking';

const formatCountdown = (sec) =>
    `${String(Math.floor(sec / 60)).padStart(2, '0')}:${String(sec % 60).padStart(2, '0')}`;

export default function Home() {
    const [selectedServiceIdx, setSelectedServiceIdx] = useState(0);
    const [selectedStaffIdx, setSelectedStaffIdx] = useState(0);
    const [selectedDateKey, setSelectedDateKey] = useState(UPCOMING_DATES[0].key);
    const [selectedSlot, setSelectedSlot] = useState('14:00');
    const [slotsReloading, setSlotsReloading] = useState(false);
    const [checkoutOpen, setCheckoutOpen] = useState(false);
    const [checkoutPaid, setCheckoutPaid] = useState(false);
    const [countdown, setCountdown] = useState(899);
    const [toast, setToast] = useState(null);

    const service = SERVICES_MOCK[selectedServiceIdx] || SERVICES_MOCK[0];
    const staff = STAFF_MOCK[selectedStaffIdx] || STAFF_MOCK[0];
    const dateObj = UPCOMING_DATES.find((d) => d.key === selectedDateKey) || UPCOMING_DATES[0];
    const slots = getSlotsForDate(selectedDateKey);
    const effectiveSlot =
        slots.find((s) => s.time === selectedSlot && s.status === 'available') ||
        slots.find((s) => s.status === 'available') ||
        slots[0];
    const deposit = computeDeposit(service);

    useEffect(() => {
        if (!toast) return undefined;
        const t = window.setTimeout(() => setToast(null), 2600);
        return () => window.clearTimeout(t);
    }, [toast]);

    useEffect(() => {
        if (!checkoutOpen || checkoutPaid) return undefined;
        const timer = window.setInterval(() => {
            setCountdown((s) => (s > 0 ? s - 1 : 0));
        }, 1000);
        return () => window.clearInterval(timer);
    }, [checkoutOpen, checkoutPaid]);

    const handleDateChange = (key) => {
        if (key === selectedDateKey) return;
        setSelectedDateKey(key);
        setSlotsReloading(true);
        window.setTimeout(() => setSlotsReloading(false), 220);
    };

    const openCheckout = () => {
        setCountdown(899);
        setCheckoutPaid(false);
        setCheckoutOpen(true);
    };

    return (
        <PublicLayout onOpenLookup={() => setToast('Mô phỏng tra cứu lịch hẹn bằng mã booking_code.')}>
            <Head title={`${BUSINESS_MOCK.name} — Đặt lịch`} />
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
                                <span className="text-xs" style={{ color: 'var(--muted)' }}>{SERVICES_MOCK.length} gói khả dụng</span>
                            </div>
                            <div className="space-y-3" role="radiogroup" aria-label="Danh sách dịch vụ">
                                {SERVICES_MOCK.map((svc, idx) => {
                                    const selected = idx === selectedServiceIdx;
                                    return (
                                        <button
                                            key={svc.id}
                                            type="button"
                                            role="radio"
                                            aria-checked={selected}
                                            onClick={() => setSelectedServiceIdx(idx)}
                                            className={`focus-ring w-full text-left theme-card p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 ${selected ? 'fx-pop' : ''}`}
                                            style={selected ? { border: '2px solid var(--primary)' } : undefined}
                                        >
                                            <div className="space-y-1.5 min-w-0">
                                                <div className="flex items-center gap-2 flex-wrap">
                                                    <span className="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full border" style={selected ? { borderColor: 'var(--primary)', background: 'var(--primary)', color: 'var(--on-primary)' } : { borderColor: 'var(--muted)' }}>
                                                        {selected && <span className="h-1.5 w-1.5 rounded-full bg-current" />}
                                                    </span>
                                                    <span className="font-semibold text-sm sm:text-base">{svc.name}</span>
                                                </div>
                                                <p className="text-xs sm:text-sm leading-relaxed" style={{ color: 'var(--muted)' }}>{svc.desc}</p>
                                                <div className="flex items-center gap-2 flex-wrap pt-0.5">
                                                    <span className="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium" style={{ background: 'var(--elevated)', color: 'var(--text)' }}>{svc.duration} phút</span>
                                                    <span className="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>Đệm {svc.buffer}p</span>
                                                    <span className="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold" style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}>{formatDepositLabel(svc)}</span>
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
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                {STAFF_MOCK.map((st, idx) => {
                                    const selected = idx === selectedStaffIdx;
                                    return (
                                        <button
                                            key={st.id}
                                            type="button"
                                            onClick={() => setSelectedStaffIdx(idx)}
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
                                {UPCOMING_DATES.map((d) => {
                                    const active = d.key === selectedDateKey;
                                    return (
                                        <button
                                            key={d.key}
                                            type="button"
                                            role="option"
                                            aria-selected={active}
                                            onClick={() => handleDateChange(d.key)}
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
                                {slots.map((s) => {
                                    if (s.status === 'held') {
                                        return (
                                            <button key={s.time} type="button" disabled className="slot-held px-3 py-2.5 flex flex-col items-center justify-center gap-1 text-center">
                                                <span className="text-sm font-semibold tabular-nums">{s.time}</span>
                                                <span className="text-[11px] font-medium">Đang giữ</span>
                                            </button>
                                        );
                                    }
                                    if (s.status === 'booked') {
                                        return (
                                            <button key={s.time} type="button" disabled className="slot-booked px-3 py-2.5 flex flex-col items-center justify-center gap-1 text-center">
                                                <span className="text-sm font-semibold tabular-nums line-through">{s.time}</span>
                                                <span className="text-[11px] font-medium">Đã kín</span>
                                            </button>
                                        );
                                    }
                                    const isSelected = s.time === effectiveSlot?.time;
                                    return (
                                        <button
                                            key={s.time}
                                            type="button"
                                            onClick={() => setSelectedSlot(s.time)}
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
                                        <span className="block text-[11px] font-normal" style={{ color: 'var(--muted)' }}>GMT+7 · UTC: {effectiveSlot?.utc}</span>
                                    </dd>
                                </div>
                            </dl>
                            <div className="border-t pt-3 space-y-2 text-sm" style={{ borderColor: 'var(--border)' }}>
                                <div className="flex justify-between"><span style={{ color: 'var(--muted)' }}>Tổng dịch vụ</span><span className="font-medium tabular-nums">{formatVND(service.price)}</span></div>
                                <div className="flex justify-between items-baseline"><span className="font-semibold">Tiền cọc thanh toán ngay</span><span className="text-lg font-bold tabular-nums" style={{ color: 'var(--accent)' }}>{formatVND(deposit)}</span></div>
                                <div className="flex justify-between text-xs" style={{ color: 'var(--muted)' }}><span>Thanh toán còn lại tại cửa hàng</span><span className="tabular-nums">{formatVND(service.price - deposit)}</span></div>
                            </div>
                            <div className="rounded-lg p-3 text-xs" style={{ background: 'var(--elevated)', color: 'var(--muted)' }}>{BUSINESS_MOCK.policy}</div>
                            <button type="button" onClick={openCheckout} className="theme-btn-primary focus-ring w-full py-3 px-4 text-sm font-semibold">
                                Giữ chỗ &amp; Thanh toán cọc →
                            </button>
                        </div>
                    </aside>
                </div>
            </div>

            {checkoutOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 modal-scrim" role="dialog" aria-modal="true" onClick={(e) => e.target === e.currentTarget && setCheckoutOpen(false)}>
                    <div className="preview-canvas theme-card w-full max-w-lg p-5 sm:p-6">
                        <div className="flex items-start justify-between gap-3 border-b pb-3 mb-4" style={{ borderColor: 'var(--border)' }}>
                            <div>
                                <h2 className="theme-heading text-lg font-bold">{checkoutPaid ? 'Đã xác nhận đặt cọc' : 'Đang giữ chỗ tạm thời'}</h2>
                                <p className="text-xs font-mono mt-0.5" style={{ color: 'var(--muted)' }}>Mã đặt lịch: BK-2412-8A4F</p>
                            </div>
                            <button type="button" onClick={() => setCheckoutOpen(false)} className="focus-ring px-2 py-1 text-lg" aria-label="Đóng">×</button>
                        </div>
                        {checkoutPaid ? (
                            <div className="rounded-lg p-4 mb-4 text-sm badge-confirmed">
                                <div className="font-semibold">Thanh toán cọc thành công (Mock)</div>
                                <p className="text-xs mt-1">Trạng thái booking chuyển sang <code>confirmed</code>.</p>
                            </div>
                        ) : (
                            <div className="rounded-lg p-3.5 mb-4 flex items-center justify-between gap-3 badge-pending_payment">
                                <span className="text-xs sm:text-sm font-medium">Thời gian giữ chỗ còn lại</span>
                                <span className="font-mono text-base font-bold tabular-nums">{formatCountdown(countdown)}</span>
                            </div>
                        )}
                        <dl className="space-y-2 text-sm mb-5">
                            <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Cửa hàng</dt><dd className="font-medium">{BUSINESS_MOCK.name}</dd></div>
                            <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Dịch vụ</dt><dd className="font-semibold text-right">{service.name}</dd></div>
                            <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Chuyên viên</dt><dd className="font-medium">{staff.name}</dd></div>
                            <div className="flex justify-between"><dt style={{ color: 'var(--muted)' }}>Thời gian</dt><dd className="font-medium tabular-nums">{dateObj.dow} {dateObj.day}, {effectiveSlot?.time}</dd></div>
                            <div className="flex justify-between pt-2 border-t" style={{ borderColor: 'var(--border)' }}><dt className="font-semibold">Tiền cọc</dt><dd className="font-bold tabular-nums" style={{ color: 'var(--accent)' }}>{formatVND(deposit)}</dd></div>
                        </dl>
                        <div className="flex flex-col sm:flex-row gap-2.5">
                            {checkoutPaid ? (
                                <button type="button" onClick={() => setCheckoutOpen(false)} className="theme-btn-primary focus-ring flex-1 py-2.5 px-4 text-sm font-semibold">Hoàn tất</button>
                            ) : (
                                <>
                                    <button type="button" onClick={() => setCheckoutPaid(true)} className="theme-btn-primary focus-ring flex-1 py-2.5 px-4 text-sm font-semibold">Xác nhận cọc thành công (Mock)</button>
                                    <button type="button" onClick={() => setCheckoutOpen(false)} className="theme-btn-outline focus-ring py-2.5 px-4 text-sm font-semibold">Hủy giữ chỗ</button>
                                </>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {toast && (
                <div role="status" aria-live="polite" className="fixed bottom-5 right-5 z-50 rounded-lg bg-[#181C24] border border-[#343C4D] px-4 py-2.5 text-sm font-medium text-[#F3F4F6] shadow-xl">
                    {toast}
                </div>
            )}
        </PublicLayout>
    );
}