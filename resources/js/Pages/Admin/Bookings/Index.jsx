import { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatVND } from '@/data/mockBooking';

const STATUS_META = {
    pending_payment: { label: 'Chờ cọc', bg: 'var(--st-pending-bg)', fg: 'var(--st-pending-fg)' },
    confirmed: { label: 'Đã xác nhận', bg: 'var(--st-confirmed-bg)', fg: 'var(--st-confirmed-fg)' },
    completed: { label: 'Hoàn tất', bg: 'var(--st-completed-bg)', fg: 'var(--st-completed-fg)' },
    no_show: { label: 'Không đến', bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)' },
    cancelled: { label: 'Đã hủy', bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)' },
    expired: { label: 'Hết hạn', bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)' },
    late_payment_review: { label: 'Cần rà soát', bg: 'var(--st-late-bg)', fg: 'var(--st-late-fg)' },
};

function addDays(dateStr, delta) {
    const d = new Date(`${dateStr}T00:00:00`);
    d.setDate(d.getDate() + delta);
    return d.toISOString().slice(0, 10);
}

function makeKey(prefix) {
    return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

export default function BookingsIndex({
    view = 'list',
    selectedDate,
    weekDays = [],
    bookings,
    staffProfiles = [],
    statusOptions = [],
    filters = {},
    canManage = false,
    timezone = 'Asia/Ho_Chi_Minh',
}) {
    const [q, setQ] = useState(filters?.q ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const [staffFilter, setStaffFilter] = useState(filters?.staff_profile_id ?? '');
    const [detail, setDetail] = useState(null);

    const noteForm = useForm({ internal_note: '' });
    const rescheduleForm = useForm({ staff_profile_id: '', start_at: '', reason: '' });
    const balanceForm = useForm({ method: 'cash', amount: '', idempotency_key: '', note: '' });

    useEffect(() => {
        if (!detail) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape') setDetail(null);
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [detail]);

    const openDetail = (booking) => {
        setDetail(booking);
        noteForm.setData('internal_note', booking.internal_note ?? '');
        rescheduleForm.setData({
            staff_profile_id: String(booking.staff_profile_id),
            start_at: booking.start_at_input ?? '',
            reason: '',
        });
        balanceForm.setData({
            method: 'cash',
            amount: String(booking.remaining_amount ?? 0),
            idempotency_key: makeKey(`bal-${booking.id}`),
            note: '',
        });
    };

    const reload = (next = {}) => {
        router.get(
            '/admin/bookings',
            {
                view: next.view ?? view,
                date: next.date ?? selectedDate,
                status: next.status ?? status,
                staff_profile_id: next.staff_profile_id ?? staffFilter,
                q: next.q ?? q,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    const shiftDate = (delta) => reload({ date: addDays(selectedDate, delta) });

    const rows = bookings?.data ?? [];
    const eligibleStaff = detail
        ? staffProfiles.filter((st) => !st.service_ids || st.service_ids.includes(detail.service_id))
        : staffProfiles;

    return (
        <AdminLayout title="Quản lý lịch đặt">
            <Head title="Quản lý lịch đặt" />

            <div className="space-y-4">
                {/* Toolbar */}
                <div className="theme-card p-4 flex flex-col gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="inline-flex rounded-full border border-spa-border bg-spa-cream p-1 text-xs">
                            {[
                                { key: 'list', label: 'Danh sách' },
                                { key: 'day', label: 'Lịch ngày' },
                                { key: 'week', label: 'Lịch tuần' },
                            ].map((m) => (
                                <button
                                    key={m.key}
                                    type="button"
                                    onClick={() => reload({ view: m.key })}
                                    className={`rounded-full px-3 py-1.5 font-semibold transition-colors ${
                                        view === m.key ? 'bg-spa-primary text-white' : 'text-spa-muted hover:text-spa-ink'
                                    }`}
                                >
                                    {m.label}
                                </button>
                            ))}
                        </div>

                        {view !== 'list' && (
                            <div className="flex items-center gap-2 text-xs">
                                <button
                                    type="button"
                                    onClick={() => shiftDate(view === 'week' ? -7 : -1)}
                                    className="rounded-lg border border-spa-border bg-spa-surface px-2.5 py-1.5 font-semibold hover:bg-spa-sand"
                                >
                                    ‹ Trước
                                </button>
                                <input
                                    type="date"
                                    value={selectedDate}
                                    onChange={(e) => reload({ date: e.target.value })}
                                    className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-1.5 text-xs"
                                />
                                <button
                                    type="button"
                                    onClick={() => shiftDate(view === 'week' ? 7 : 1)}
                                    className="rounded-lg border border-spa-border bg-spa-surface px-2.5 py-1.5 font-semibold hover:bg-spa-sand"
                                >
                                    Sau ›
                                </button>
                            </div>
                        )}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            reload({ q });
                        }}
                        className="flex flex-wrap items-center gap-2.5 text-xs"
                    >
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Tìm mã đơn, tên, SĐT..."
                            className="w-full sm:w-56 rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-xs"
                        />
                        <select
                            value={status}
                            onChange={(e) => {
                                setStatus(e.target.value);
                                reload({ status: e.target.value });
                            }}
                            className="rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-xs"
                        >
                            <option value="">Tất cả trạng thái</option>
                            {statusOptions.map((st) => (
                                <option key={st} value={st}>{STATUS_META[st]?.label ?? st}</option>
                            ))}
                        </select>
                        <select
                            value={staffFilter}
                            onChange={(e) => {
                                setStaffFilter(e.target.value);
                                reload({ staff_profile_id: e.target.value });
                            }}
                            className="rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-xs"
                        >
                            <option value="">Tất cả chuyên viên</option>
                            {staffProfiles.map((st) => (
                                <option key={st.id} value={st.id}>{st.name}</option>
                            ))}
                        </select>
                        <button type="submit" className="rounded-lg bg-spa-primary px-3.5 py-2 font-semibold text-white">
                            Lọc
                        </button>
                    </form>
                </div>

                {/* LIST VIEW */}
                {view === 'list' && (
                    <div className="theme-card p-4 sm:p-5">
                        <div className="space-y-3 md:hidden">
                            {rows.length === 0 ? (
                                <p className="py-6 text-center text-sm text-spa-muted">Không có lịch hẹn phù hợp.</p>
                            ) : (
                                rows.map((row) => {
                                    const meta = STATUS_META[row.status] ?? STATUS_META.cancelled;
                                    return (
                                        <button
                                            key={row.id}
                                            type="button"
                                            onClick={() => openDetail(row)}
                                            className="w-full text-left rounded-xl border border-spa-border bg-spa-cream/50 p-3.5 space-y-1.5 text-xs"
                                        >
                                            <div className="flex justify-between gap-2">
                                                <span className="font-mono font-semibold text-spa-ink">{row.booking_code}</span>
                                                <span className="rounded-full px-2 py-0.5 text-[10px] font-semibold" style={{ backgroundColor: meta.bg, color: meta.fg }}>{meta.label}</span>
                                            </div>
                                            <div className="font-semibold text-spa-ink">{row.customer_name} · {row.customer_phone}</div>
                                            <div className="text-spa-muted">{row.start_at_local} · {row.service_name} ({row.staff_name})</div>
                                            <div className="flex justify-between pt-1 tabular-nums">
                                                <span>Tổng: <strong>{formatVND(row.total_amount)}</strong></span>
                                                <span className={row.remaining_amount > 0 ? 'font-semibold text-amber-800' : 'font-semibold text-emerald-800'}>
                                                    {row.remaining_amount > 0 ? `Còn ${formatVND(row.remaining_amount)}` : 'Đã thu đủ'}
                                                </span>
                                            </div>
                                        </button>
                                    );
                                })
                            )}
                        </div>

                        <div className="hidden md:block overflow-x-auto">
                            <table className="w-full min-w-[760px] text-left text-xs">
                                <thead>
                                    <tr className="border-b border-spa-border uppercase tracking-wide text-spa-muted">
                                        <th className="py-2.5 pr-3">Mã đơn</th>
                                        <th className="py-2.5 pr-3">Khách hàng</th>
                                        <th className="py-2.5 pr-3">Dịch vụ / KTV</th>
                                        <th className="py-2.5 pr-3">Giờ hẹn ({timezone})</th>
                                        <th className="py-2.5 pr-3">Thanh toán</th>
                                        <th className="py-2.5 pr-3">Trạng thái</th>
                                        <th className="py-2.5">Chi tiết</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.length === 0 ? (
                                        <tr><td colSpan={7} className="py-8 text-center text-sm text-spa-muted">Không có lịch hẹn phù hợp.</td></tr>
                                    ) : (
                                        rows.map((row) => {
                                            const meta = STATUS_META[row.status] ?? STATUS_META.cancelled;
                                            return (
                                                <tr key={row.id} className="border-b border-spa-border/70">
                                                    <td className="py-3 pr-3 font-mono font-semibold text-spa-ink">{row.booking_code}</td>
                                                    <td className="py-3 pr-3">
                                                        <div className="font-semibold text-spa-ink">{row.customer_name}</div>
                                                        <div className="text-spa-muted tabular-nums">{row.customer_phone}</div>
                                                    </td>
                                                    <td className="py-3 pr-3">
                                                        <div className="text-spa-ink">{row.service_name}</div>
                                                        <div className="text-spa-muted">{row.staff_name}</div>
                                                    </td>
                                                    <td className="py-3 pr-3 tabular-nums whitespace-nowrap">{row.start_at_local}</td>
                                                    <td className="py-3 pr-3 tabular-nums whitespace-nowrap">
                                                        <div className="font-semibold">{formatVND(row.total_amount)}</div>
                                                        <div className={row.remaining_amount > 0 ? 'text-amber-800' : 'text-emerald-800'}>
                                                            {row.remaining_amount > 0 ? `Còn: ${formatVND(row.remaining_amount)}` : 'Đã thu đủ'}
                                                        </div>
                                                    </td>
                                                    <td className="py-3 pr-3">
                                                        <span className="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold" style={{ backgroundColor: meta.bg, color: meta.fg }}>
                                                            {meta.label}
                                                        </span>
                                                    </td>
                                                    <td className="py-3">
                                                        <button
                                                            type="button"
                                                            onClick={() => openDetail(row)}
                                                            className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-1 font-semibold text-spa-ink hover:bg-spa-sand"
                                                        >
                                                            Mở
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {bookings?.links?.length > 3 && (
                            <nav className="mt-4 flex flex-wrap gap-1.5 justify-end text-xs">
                                {bookings.links.map((link, idx) =>
                                    link.url ? (
                                        <Link
                                            key={idx}
                                            href={link.url}
                                            preserveScroll
                                            className={`rounded-md border px-2.5 py-1 ${link.active ? 'bg-spa-primary text-white border-spa-primary' : 'bg-spa-cream border-spa-border'}`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ) : (
                                        <span key={idx} className="rounded-md border border-spa-border/50 px-2.5 py-1 text-spa-muted/60" dangerouslySetInnerHTML={{ __html: link.label }} />
                                    )
                                )}
                            </nav>
                        )}
                    </div>
                )}

                {/* DAY VIEW */}
                {view === 'day' && (
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        {staffProfiles.map((st) => {
                            const items = rows.filter((b) => b.staff_profile_id === st.id);
                            return (
                                <section key={st.id} className="theme-card p-4 space-y-3">
                                    <div className="flex items-center gap-2.5 border-b border-spa-border pb-2">
                                        <span className="inline-flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold" style={{ backgroundColor: 'var(--accent-soft)', color: 'var(--primary)' }}>
                                            {st.initials || st.name.slice(0, 2)}
                                        </span>
                                        <h2 className="font-serif text-sm font-bold text-spa-ink">{st.name}</h2>
                                        <span className="ml-auto text-xs text-spa-muted tabular-nums">{items.length} đơn</span>
                                    </div>
                                    {items.length === 0 ? (
                                        <p className="py-4 text-center text-xs text-spa-muted">Trống lịch</p>
                                    ) : (
                                        items.map((row) => {
                                            const meta = STATUS_META[row.status] ?? STATUS_META.cancelled;
                                            return (
                                                <button
                                                    key={row.id}
                                                    type="button"
                                                    onClick={() => openDetail(row)}
                                                    className="w-full text-left rounded-xl border border-spa-border p-3 text-xs space-y-1 hover:border-spa-primary transition-colors"
                                                    style={{ backgroundColor: meta.bg }}
                                                >
                                                    <div className="flex justify-between font-bold" style={{ color: meta.fg }}>
                                                        <span>{row.time_local}</span>
                                                        <span className="font-mono">{row.booking_code}</span>
                                                    </div>
                                                    <div className="font-semibold text-spa-ink">{row.customer_name}</div>
                                                    <div className="text-spa-muted">{row.service_name}</div>
                                                </button>
                                            );
                                        })
                                    )}
                                </section>
                            );
                        })}
                    </div>
                )}

                {/* WEEK VIEW */}
                {view === 'week' && (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
                        {weekDays.map((wd) => {
                            const items = rows.filter((b) => b.date_local === wd.date);
                            return (
                                <section key={wd.date} className="theme-card p-3 space-y-2">
                                    <div className="border-b border-spa-border pb-1.5 text-center">
                                        <div className="text-[11px] font-semibold text-spa-muted">{wd.dow}</div>
                                        <div className="font-serif text-sm font-bold text-spa-ink">{wd.label}</div>
                                    </div>
                                    {items.length === 0 ? (
                                        <p className="py-3 text-center text-[11px] text-spa-muted">—</p>
                                    ) : (
                                        items.map((row) => {
                                            const meta = STATUS_META[row.status] ?? STATUS_META.cancelled;
                                            return (
                                                <button
                                                    key={row.id}
                                                    type="button"
                                                    onClick={() => openDetail(row)}
                                                    className="w-full text-left rounded-lg p-2 text-[11px] space-y-0.5"
                                                    style={{ backgroundColor: meta.bg, color: meta.fg }}
                                                >
                                                    <div className="font-bold tabular-nums">{row.time_local}</div>
                                                    <div className="truncate font-semibold text-spa-ink">{row.customer_name}</div>
                                                </button>
                                            );
                                        })
                                    )}
                                </section>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Detail Modal */}
            {detail && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label={`Chi tiết đơn ${detail.booking_code}`}>
                    <div className="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl border border-spa-border bg-spa-surface p-5 sm:p-6 shadow-xl space-y-5 text-sm">
                        <div className="flex items-start justify-between gap-2 border-b border-spa-border pb-3">
                            <div>
                                <h2 className="font-serif text-lg font-bold text-spa-ink">Đơn {detail.booking_code}</h2>
                                <p className="text-xs text-spa-muted">{detail.start_at_local} · {detail.service_name} · {detail.staff_name}</p>
                            </div>
                            <button type="button" onClick={() => setDetail(null)} className="text-xs font-semibold text-spa-muted hover:text-spa-ink">
                                Đóng
                            </button>
                        </div>

                        <div className="grid sm:grid-cols-2 gap-3 text-xs rounded-xl bg-spa-cream p-3.5 tabular-nums">
                            <div>Khách: <strong>{detail.customer_name}</strong> ({detail.customer_phone})</div>
                            <div>Tổng tiền: <strong>{formatVND(detail.total_amount)}</strong></div>
                            <div>Đã cọc: {formatVND(detail.deposit_paid)} · Hoàn: {formatVND(detail.refund_paid)}</div>
                            <div>Đã thu tại tiệm: {formatVND(detail.balance_paid)} · <strong className="text-spa-primary">Còn phải thu: {formatVND(detail.remaining_amount)}</strong></div>
                        </div>

                        {canManage && (
                            <>
                                {/* Internal Note */}
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        noteForm.patch(`/admin/bookings/${detail.id}/internal-note`, { preserveScroll: true });
                                    }}
                                    className="space-y-2"
                                >
                                    <label htmlFor="internal_note" className="block text-xs font-bold text-spa-ink">Ghi chú nội bộ (chỉ Admin thấy)</label>
                                    <textarea
                                        id="internal_note"
                                        rows={2}
                                        value={noteForm.data.internal_note}
                                        onChange={(e) => noteForm.setData('internal_note', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-xs"
                                    />
                                    <button type="submit" disabled={noteForm.processing} className="rounded-lg border border-spa-border bg-spa-surface px-3 py-1.5 text-xs font-semibold hover:bg-spa-sand">
                                        {noteForm.processing ? 'Đang lưu...' : 'Lưu ghi chú'}
                                    </button>
                                </form>

                                {/* Admin Reschedule */}
                                {['confirmed', 'pending_payment'].includes(detail.status) && (
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            rescheduleForm.patch(`/admin/bookings/${detail.id}/reschedule`, {
                                                preserveScroll: true,
                                                onSuccess: () => setDetail(null),
                                            });
                                        }}
                                        noValidate
                                        className="space-y-2 border-t border-spa-border pt-4"
                                    >
                                        <div className="text-xs font-bold text-spa-ink">Đổi giờ / Đổi chuyên viên</div>
                                        {rescheduleForm.errors.reschedule && <p role="alert" className="text-xs text-red-700">{rescheduleForm.errors.reschedule}</p>}
                                        <div className="grid sm:grid-cols-2 gap-2 text-xs">
                                            <select
                                                value={rescheduleForm.data.staff_profile_id}
                                                onChange={(e) => rescheduleForm.setData('staff_profile_id', e.target.value)}
                                                className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-2"
                                            >
                                                {eligibleStaff.map((st) => (
                                                    <option key={st.id} value={st.id}>{st.name}</option>
                                                ))}
                                            </select>
                                            <input
                                                type="datetime-local"
                                                value={rescheduleForm.data.start_at}
                                                onChange={(e) => rescheduleForm.setData('start_at', e.target.value)}
                                                className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-2"
                                            />
                                        </div>
                                        <input
                                            type="text"
                                            value={rescheduleForm.data.reason}
                                            onChange={(e) => rescheduleForm.setData('reason', e.target.value)}
                                            placeholder="Lý do đổi lịch (tùy chọn)..."
                                            className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-1.5 text-xs"
                                        />
                                        <button type="submit" disabled={rescheduleForm.processing} className="rounded-lg bg-spa-primary px-3.5 py-1.5 text-xs font-semibold text-white">
                                            {rescheduleForm.processing ? 'Đang đổi...' : 'Cập nhật lịch hẹn'}
                                        </button>
                                    </form>
                                )}

                                {/* Record Balance Payment */}
                                {['confirmed', 'completed'].includes(detail.status) && detail.remaining_amount > 0 && (
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            balanceForm.post(`/admin/bookings/${detail.id}/payments/balance`, {
                                                preserveScroll: true,
                                                onSuccess: () => setDetail(null),
                                            });
                                        }}
                                        noValidate
                                        className="space-y-2 border-t border-spa-border pt-4"
                                    >
                                        <div className="text-xs font-bold text-spa-ink">Thu phần còn lại tại tiệm</div>
                                        {balanceForm.errors.balance && <p role="alert" className="text-xs text-red-700">{balanceForm.errors.balance}</p>}
                                        <div className="grid sm:grid-cols-2 gap-2 text-xs">
                                            <select
                                                value={balanceForm.data.method}
                                                onChange={(e) => balanceForm.setData('method', e.target.value)}
                                                className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-2"
                                            >
                                                <option value="cash">Tiền mặt</option>
                                                <option value="bank_transfer">Chuyển khoản</option>
                                                <option value="card">Thẻ</option>
                                            </select>
                                            <input
                                                type="number"
                                                min="1"
                                                max={detail.remaining_amount}
                                                value={balanceForm.data.amount}
                                                onChange={(e) => balanceForm.setData('amount', e.target.value)}
                                                className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-2"
                                            />
                                        </div>
                                        <button type="submit" disabled={balanceForm.processing} className="rounded-lg bg-spa-primary px-3.5 py-1.5 text-xs font-semibold text-white">
                                            {balanceForm.processing ? 'Đang ghi nhận...' : 'Ghi nhận thanh toán'}
                                        </button>
                                    </form>
                                )}
                            </>
                        )}

                        {detail.status_logs?.length > 0 && (
                            <div className="border-t border-spa-border pt-3">
                                <div className="text-xs font-bold text-spa-ink mb-2">Lịch sử trạng thái</div>
                                <ul className="space-y-1.5 text-[11px] text-spa-muted">
                                    {detail.status_logs.map((log) => (
                                        <li key={log.id}>
                                            <strong className="text-spa-ink">{log.to_status}</strong> · {log.at_local} — {log.reason}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
