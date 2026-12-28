import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import Badge from '../../Components/UI/Badge';
import { formatVND } from '@/data/mockBooking';

const STATUS_META = {
    pending_payment: { label: 'Chờ cọc', tone: 'warning' },
    confirmed: { label: 'Đã xác nhận', tone: 'success' },
    completed: { label: 'Hoàn tất', tone: 'success' },
    no_show: { label: 'Không đến', tone: 'neutral' },
    cancelled: { label: 'Đã hủy', tone: 'danger' },
    expired: { label: 'Hết hạn', tone: 'neutral' },
    late_payment_review: { label: 'Cần rà soát', tone: 'warning' },
};

export default function Dashboard({
    stats,
    bookings,
    filters,
    statusOptions = [],
    timezone = 'Asia/Ho_Chi_Minh',
}) {
    const [from, setFrom] = useState(filters?.from ?? '');
    const [to, setTo] = useState(filters?.to ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const [q, setQ] = useState(filters?.q ?? '');
    const [reloading, setReloading] = useState(false);
    const [confirmAction, setConfirmAction] = useState(null); // { type: 'complete' | 'no-show', booking }
    const [acting, setActing] = useState(false);

    useEffect(() => {
        if (!confirmAction) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && !acting) {
                setConfirmAction(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [confirmAction, acting]);

    const applyFilters = (next = {}) => {
        setReloading(true);
        router.get(
            '/admin',
            {
                from: next.from ?? from,
                to: next.to ?? to,
                status: next.status ?? status,
                q: next.q ?? q,
            },
            {
                only: ['stats', 'bookings', 'filters'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setReloading(false),
            }
        );
    };

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        applyFilters({ q });
    };

    const executeConfirmedAction = () => {
        if (!confirmAction || acting) return;
        setActing(true);
        router.post(
            `/admin/bookings/${confirmAction.booking.booking_code}/${confirmAction.type}`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setActing(false);
                    setConfirmAction(null);
                },
            }
        );
    };

    const totalForBar = Math.max(1, stats?.total ?? 0);
    const barSegments = [
        { key: 'confirmed', label: 'Xác nhận', value: stats?.confirmed ?? 0, color: '#2d5a43' },
        { key: 'pending_payment', label: 'Chờ cọc', value: stats?.pending_payment ?? 0, color: '#d97706' },
        { key: 'cancelled', label: 'Đã hủy', value: stats?.cancelled ?? 0, color: '#dc2626' },
    ];

    return (
        <AdminLayout title="Tổng quan quản trị">
            <Head title="Tổng quan quản trị" />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-spa-muted">
                <span>
                    Khoảng thời gian: <strong className="text-spa-ink">{filters?.from}</strong> →{' '}
                    <strong className="text-spa-ink">{filters?.to}</strong> ({timezone})
                </span>
            </div>

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-2xl border border-spa-border bg-spa-surface p-5">
                    <p className="text-xs font-medium text-spa-muted">Tổng lịch hẹn</p>
                    <p className="mt-2 font-serif text-3xl font-semibold tabular-nums text-spa-ink">
                        {stats?.total ?? 0}
                    </p>
                    <p className="mt-1.5 text-xs text-spa-muted">
                        Hết hạn: {stats?.expired ?? 0} · Rà soát: {stats?.late_payment_review ?? 0}
                    </p>
                </div>

                <div className="rounded-2xl border border-spa-border bg-spa-surface p-5">
                    <p className="text-xs font-medium text-spa-muted">Đã xác nhận</p>
                    <p className="mt-2 font-serif text-3xl font-semibold tabular-nums text-emerald-700">
                        {stats?.confirmed ?? 0}
                    </p>
                    <p className="mt-1.5 text-xs text-spa-muted">Đang chờ cọc: {stats?.pending_payment ?? 0}</p>
                </div>

                <div className="rounded-2xl border border-spa-border bg-spa-surface p-5">
                    <p className="text-xs font-medium text-spa-muted">Đã hủy</p>
                    <p className="mt-2 font-serif text-3xl font-semibold tabular-nums text-red-700">
                        {stats?.cancelled ?? 0}
                    </p>
                    <p className="mt-1.5 text-xs text-spa-muted">
                        Đã hoàn cọc: {formatVND(stats?.refunded ?? 0)}
                    </p>
                </div>

                <div className="rounded-2xl border border-spa-border bg-spa-surface p-5">
                    <p className="text-xs font-medium text-spa-muted">Cọc thực thu (ròng)</p>
                    <p className="mt-2 font-serif text-2xl font-semibold tabular-nums text-spa-primary">
                        {formatVND(stats?.net_deposit ?? 0)}
                    </p>
                    <p className="mt-1.5 text-xs text-spa-muted">
                        Thu: {formatVND(stats?.gross_deposit ?? 0)}
                    </p>
                </div>
            </div>

            <div className="mt-4 rounded-2xl border border-spa-border bg-spa-surface p-4">
                <div className="flex h-2.5 w-full overflow-hidden rounded-full bg-spa-sand">
                    {barSegments.map((seg) => (
                        <div
                            key={seg.key}
                            style={{
                                width: `${(seg.value / totalForBar) * 100}%`,
                                backgroundColor: seg.color,
                            }}
                            title={`${seg.label}: ${seg.value}`}
                        />
                    ))}
                </div>
                <div className="mt-2.5 flex flex-wrap gap-4 text-xs text-spa-muted">
                    {barSegments.map((seg) => (
                        <span key={seg.key} className="inline-flex items-center gap-1.5">
                            <span
                                className="inline-block h-2.5 w-2.5 rounded-full"
                                style={{ backgroundColor: seg.color }}
                                aria-hidden="true"
                            />
                            {seg.label}: <strong className="text-spa-ink tabular-nums">{seg.value}</strong>
                        </span>
                    ))}
                </div>
            </div>

            <section className="mt-6 rounded-2xl border border-spa-border bg-spa-surface p-4 sm:p-5">
                <form
                    onSubmit={handleSearchSubmit}
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 items-end"
                >
                    <div className="lg:col-span-2">
                        <label htmlFor="filter_from" className="block text-xs font-semibold text-spa-ink mb-1">
                            Từ ngày
                        </label>
                        <input
                            id="filter_from"
                            type="date"
                            value={from}
                            onChange={(e) => {
                                setFrom(e.target.value);
                                applyFilters({ from: e.target.value });
                            }}
                            className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        />
                    </div>

                    <div className="lg:col-span-2">
                        <label htmlFor="filter_to" className="block text-xs font-semibold text-spa-ink mb-1">
                            Đến ngày
                        </label>
                        <input
                            id="filter_to"
                            type="date"
                            value={to}
                            onChange={(e) => {
                                setTo(e.target.value);
                                applyFilters({ to: e.target.value });
                            }}
                            className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        />
                    </div>

                    <div className="lg:col-span-3">
                        <label htmlFor="filter_status" className="block text-xs font-semibold text-spa-ink mb-1">
                            Trạng thái
                        </label>
                        <select
                            id="filter_status"
                            value={status}
                            onChange={(e) => {
                                setStatus(e.target.value);
                                applyFilters({ status: e.target.value });
                            }}
                            className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        >
                            <option value="">Tất cả trạng thái</option>
                            {statusOptions.map((st) => (
                                <option key={st} value={st}>
                                    {STATUS_META[st]?.label ?? st}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="lg:col-span-3">
                        <label htmlFor="filter_q" className="block text-xs font-semibold text-spa-ink mb-1">
                            Tìm mã đơn / SĐT
                        </label>
                        <input
                            id="filter_q"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="BK-... hoặc 090..."
                            className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        />
                    </div>

                    <div className="lg:col-span-2 flex gap-2">
                        <button
                            type="submit"
                            disabled={reloading}
                            className="flex-1 rounded-lg bg-spa-primary px-3 py-2 text-sm font-semibold text-white hover:opacity-95 disabled:opacity-60"
                        >
                            Lọc
                        </button>
                    </div>
                </form>

                <div className={`mt-5 overflow-x-auto transition-opacity ${reloading ? 'opacity-60' : ''}`}>
                    <table className="w-full min-w-[780px] border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-b border-spa-border text-xs uppercase tracking-wider text-spa-muted">
                                <th className="py-2.5 pr-3">Mã đơn</th>
                                <th className="py-2.5 pr-3">Khách hàng</th>
                                <th className="py-2.5 pr-3">Dịch vụ / KTV</th>
                                <th className="py-2.5 pr-3">Giờ hẹn</th>
                                <th className="py-2.5 pr-3">Tổng / Cọc</th>
                                <th className="py-2.5 pr-3">Trạng thái</th>
                                <th className="py-2.5">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            {bookings?.data?.length ? (
                                bookings.data.map((row) => {
                                    const meta = STATUS_META[row.status] ?? { label: row.status, tone: 'neutral' };
                                    return (
                                        <tr key={row.id} className="border-b border-spa-border/70">
                                            <td className="py-3 pr-3 font-mono text-xs font-semibold text-spa-ink">
                                                <div>{row.booking_code}</div>
                                                {row.discount_amount > 0 && row.voucher_code && (
                                                    <span className="mt-0.5 inline-block rounded bg-spa-sand px-1.5 py-0.5 text-[10px] font-semibold text-spa-primary">
                                                        {row.voucher_code} (-{formatVND(row.discount_amount)})
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3">
                                                <div className="font-medium text-spa-ink">{row.customer_name}</div>
                                                <div className="text-xs text-spa-muted tabular-nums">{row.customer_phone}</div>
                                            </td>
                                            <td className="py-3 pr-3">
                                                <div className="text-spa-ink">{row.service_name}</div>
                                                <div className="text-xs text-spa-muted">{row.staff_name}</div>
                                            </td>
                                            <td className="py-3 pr-3 text-xs tabular-nums text-spa-ink">
                                                {row.start_at_local}
                                            </td>
                                            <td className="py-3 pr-3 text-xs tabular-nums">
                                                <div className="font-semibold text-spa-ink">{formatVND(row.total_amount)}</div>
                                                <div className="text-spa-muted">Cọc: {formatVND(row.deposit_amount)}</div>
                                            </td>
                                            <td className="py-3 pr-3">
                                                <Badge tone={meta.tone}>{meta.label}</Badge>
                                            </td>
                                            <td className="py-3">
                                                {row.status === 'confirmed' ? (
                                                    <div className="flex flex-wrap gap-1.5">
                                                        <button
                                                            type="button"
                                                            onClick={() => setConfirmAction({ type: 'complete', booking: row })}
                                                            className="rounded-md bg-spa-primary px-2.5 py-1 text-xs font-semibold text-white hover:opacity-95"
                                                        >
                                                            Hoàn thành
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => setConfirmAction({ type: 'no-show', booking: row })}
                                                            className="rounded-md border border-spa-border bg-spa-cream px-2.5 py-1 text-xs font-semibold text-spa-ink hover:bg-spa-sand"
                                                        >
                                                            Không đến
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-spa-muted">—</span>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })
                            ) : (
                                <tr>
                                    <td colSpan={7} className="py-8 text-center text-sm text-spa-muted">
                                        Không có lịch hẹn phù hợp với bộ lọc hiện tại.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {bookings?.links?.length > 3 && (
                    <nav aria-label="Phân trang lịch hẹn" className="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span className="text-spa-muted">
                            Hiển thị {bookings.from ?? 0}–{bookings.to ?? 0} / {bookings.total ?? 0} đơn
                        </span>
                        <div className="flex flex-wrap gap-1.5">
                            {bookings.links.map((link, idx) =>
                                link.url ? (
                                    <Link
                                        key={`${link.label}-${idx}`}
                                        href={link.url}
                                        preserveState
                                        preserveScroll
                                        only={['bookings']}
                                        className={`rounded-md border px-2.5 py-1 ${
                                            link.active
                                                ? 'border-spa-primary bg-spa-primary text-white font-semibold'
                                                : 'border-spa-border bg-spa-cream text-spa-ink hover:bg-spa-sand'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ) : (
                                    <span
                                        key={`${link.label}-${idx}`}
                                        className="rounded-md border border-spa-border/60 px-2.5 py-1 text-spa-muted/60"
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                )
                            )}
                        </div>
                    </nav>
                )}
            </section>

            {confirmAction && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="booking-action-title"
                    onClick={(e) => e.target === e.currentTarget && !acting && setConfirmAction(null)}
                >
                    <div className="w-full max-w-md rounded-2xl border border-spa-border bg-spa-surface p-5 shadow-xl space-y-4">
                        <h2 id="booking-action-title" className="font-serif text-lg font-semibold text-spa-ink">
                            {confirmAction.type === 'complete'
                                ? 'Xác nhận hoàn thành dịch vụ'
                                : 'Xác nhận khách không đến'}
                        </h2>
                        <p className="text-sm text-spa-muted">
                            {confirmAction.type === 'complete'
                                ? `Đơn ${confirmAction.booking.booking_code} sẽ chuyển sang Hoàn tất và tự động cộng điểm tích lũy (1 điểm / 10.000đ) nếu khách có tài khoản.`
                                : `Đơn ${confirmAction.booking.booking_code} sẽ chuyển sang Không đến (no_show). Hệ thống sẽ KHÔNG cộng điểm, KHÔNG hoàn cọc và KHÔNG nhả lượt voucher.`}
                        </p>
                        <div className="flex justify-end gap-2">
                            <button
                                type="button"
                                disabled={acting}
                                onClick={() => setConfirmAction(null)}
                                className="rounded-lg border border-spa-border bg-spa-cream px-4 py-2 text-sm font-medium text-spa-ink hover:bg-spa-sand"
                            >
                                Hủy
                            </button>
                            <button
                                type="button"
                                disabled={acting}
                                onClick={executeConfirmedAction}
                                className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-95 disabled:opacity-60"
                            >
                                {acting ? 'Đang xử lý...' : 'Xác nhận'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
