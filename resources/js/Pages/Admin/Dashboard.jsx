import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { formatVND } from '@/data/mockBooking';

const STATUS_META = {
    pending_payment: { label: 'Chờ cọc', bg: 'var(--st-pending-bg)', fg: 'var(--st-pending-fg)', dot: '#b7791f' },
    confirmed: { label: 'Đã xác nhận', bg: 'var(--st-confirmed-bg)', fg: 'var(--st-confirmed-fg)', dot: '#2E523F' },
    completed: { label: 'Hoàn tất', bg: 'var(--st-completed-bg)', fg: 'var(--st-completed-fg)', dot: '#1D4B6B' },
    no_show: { label: 'Không đến', bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)', dot: '#6b7280' },
    cancelled: { label: 'Đã hủy', bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)', dot: '#6b6557' },
    expired: { label: 'Hết hạn', bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)', dot: '#8b806b' },
    late_payment_review: { label: 'Cần rà soát', bg: 'var(--st-late-bg)', fg: 'var(--st-late-fg)', dot: '#8B2A22' },
};

const DONUT_COLORS = ['#2E523F', '#7EA182', '#DFD1B7', '#A9B8AC'];

const RANGE_OPTIONS = [
    { key: '7d', label: '7 ngày' },
    { key: '30d', label: '30 ngày' },
    { key: 'month', label: 'Tháng' },
];

function StatusPill({ status }) {
    const meta = STATUS_META[status] ?? {
        label: status,
        bg: 'var(--st-cancelled-bg)',
        fg: 'var(--st-cancelled-fg)',
        dot: '#6b6557',
    };
    return (
        <span
            className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap"
            style={{ backgroundColor: meta.bg, color: meta.fg }}
        >
            <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: meta.dot }} aria-hidden="true" />
            {meta.label}
        </span>
    );
}

function Sparkline({ color = '#7EA182', points = [12, 18, 15, 24, 20, 29, 26] }) {
    const max = Math.max(...points, 1);
    const min = Math.min(...points, 0);
    const span = Math.max(1, max - min);
    const coords = points.map((v, i) => {
        const x = (i / Math.max(1, points.length - 1)) * 72;
        const y = 26 - ((v - min) / span) * 20;
        return `${x.toFixed(1)},${y.toFixed(1)}`;
    });

    return (
        <svg viewBox="0 0 72 28" className="h-7 w-16 opacity-60" fill="none" aria-hidden="true">
            <polyline
                points={coords.join(' ')}
                stroke={color}
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

function RevenueChart({ series = [] }) {
    const hasData = series.some((item) => item.amount !== 0);
    if (!series.length || !hasData) {
        return (
            <div className="flex h-52 items-center justify-center rounded-xl border border-dashed border-spa-border bg-spa-cream/60 text-sm text-spa-muted">
                Chưa có giao dịch cọc thành công trong khoảng thời gian này.
            </div>
        );
    }

    const w = 640;
    const h = 210;
    const padX = 28;
    const padTop = 24;
    const padBottom = 30;
    const innerW = w - padX * 2;
    const innerH = h - padTop - padBottom;
    const values = series.map((d) => Math.max(0, d.amount));
    const maxVal = Math.max(...values, 1);

    const pts = series.map((item, idx) => {
        const x = padX + (series.length === 1 ? innerW / 2 : (idx / (series.length - 1)) * innerW);
        const y = padTop + innerH - (Math.max(0, item.amount) / maxVal) * innerH;
        return { x, y, ...item };
    });

    let linePath = `M ${pts[0].x.toFixed(1)} ${pts[0].y.toFixed(1)}`;
    for (let i = 1; i < pts.length; i += 1) {
        const prev = pts[i - 1];
        const curr = pts[i];
        const cx = ((prev.x + curr.x) / 2).toFixed(1);
        linePath += ` C ${cx} ${prev.y.toFixed(1)}, ${cx} ${curr.y.toFixed(1)}, ${curr.x.toFixed(1)} ${curr.y.toFixed(1)}`;
    }
    const last = pts[pts.length - 1];
    const first = pts[0];
    const areaPath = `${linePath} L ${last.x.toFixed(1)} ${(padTop + innerH).toFixed(1)} L ${first.x.toFixed(1)} ${(padTop + innerH).toFixed(1)} Z`;

    const labelStep = Math.max(1, Math.ceil(pts.length / 7));

    return (
        <div className="relative">
            <svg
                viewBox={`0 0 ${w} ${h}`}
                className="h-56 w-full"
                role="img"
                aria-label={`Biểu đồ doanh thu cọc ròng ${series.length} ngày, ngày gần nhất ${formatVND(last.amount)}`}
            >
                <defs>
                    <linearGradient id="revGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="#2E523F" stopOpacity="0.22" />
                        <stop offset="100%" stopColor="#2E523F" stopOpacity="0.01" />
                    </linearGradient>
                </defs>
                {[0, 0.5, 1].map((t) => {
                    const y = padTop + innerH * t;
                    return (
                        <line
                            key={t}
                            x1={padX}
                            y1={y}
                            x2={w - padX}
                            y2={y}
                            stroke="#E3DAC9"
                            strokeDasharray={t === 1 ? undefined : '4 4'}
                        />
                    );
                })}
                <path d={areaPath} fill="url(#revGrad)" />
                <path d={linePath} fill="none" stroke="#2E523F" strokeWidth="2.5" strokeLinecap="round" />
                <circle cx={last.x} cy={last.y} r="4.5" fill="#2E523F" stroke="#FFFCF7" strokeWidth="2" />
                {pts.map((p, idx) =>
                    idx % labelStep === 0 || idx === pts.length - 1 ? (
                        <text
                            key={p.date}
                            x={p.x}
                            y={h - 8}
                            textAnchor="middle"
                            fontSize="11"
                            fill="#54665B"
                        >
                            {p.label}
                        </text>
                    ) : null
                )}
            </svg>
            <div className="pointer-events-none absolute top-1 right-2 rounded-full bg-spa-primary px-2.5 py-0.5 text-xs font-semibold text-white tabular-nums">
                {last.label}: {formatVND(last.amount)}
            </div>
        </div>
    );
}

function ServicesDonut({ services = [] }) {
    if (!services.length) {
        return (
            <div className="flex h-52 items-center justify-center rounded-xl border border-dashed border-spa-border bg-spa-cream/60 text-sm text-spa-muted px-4 text-center">
                Chưa có đơn xác nhận hoặc hoàn tất trong kỳ này.
            </div>
        );
    }

    const r = 52;
    const circumference = 2 * Math.PI * r;
    const totalCount = Math.max(
        1,
        services.reduce((sum, s) => sum + s.count, 0)
    );
    let offset = 0;

    return (
        <div className="flex flex-col items-center gap-4 sm:flex-row lg:flex-col xl:flex-row">
            <div className="relative h-36 w-36 shrink-0">
                <svg
                    viewBox="0 0 140 140"
                    className="h-full w-full -rotate-90"
                    role="img"
                    aria-label={`Dịch vụ yêu thích nhất: ${services[0].name} chiếm ${services[0].percent}%`}
                >
                    <circle cx="70" cy="70" r={r} fill="none" stroke="#EFE8DA" strokeWidth="18" />
                    {services.map((s, idx) => {
                        const length = (s.count / totalCount) * circumference;
                        const currentOffset = offset;
                        offset += length;
                        return (
                            <circle
                                key={`${s.name}-${idx}`}
                                cx="70"
                                cy="70"
                                r={r}
                                fill="none"
                                stroke={DONUT_COLORS[idx % DONUT_COLORS.length]}
                                strokeWidth="18"
                                strokeDasharray={`${length} ${circumference - length}`}
                                strokeDashoffset={-currentOffset}
                            />
                        );
                    })}
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span className="font-serif text-xl font-bold text-spa-ink tabular-nums">
                        {services[0].percent}%
                    </span>
                    <span className="text-[10px] font-medium text-spa-muted">Top 1</span>
                </div>
            </div>

            <ul className="w-full space-y-2.5 text-xs">
                {services.map((s, idx) => (
                    <li key={`${s.name}-${idx}`} className="flex items-center justify-between gap-2">
                        <span className="inline-flex min-w-0 items-center gap-2">
                            <span
                                className="h-2.5 w-2.5 shrink-0 rounded-full"
                                style={{ backgroundColor: DONUT_COLORS[idx % DONUT_COLORS.length] }}
                                aria-hidden="true"
                            />
                            <span className="truncate text-spa-ink">{s.name}</span>
                        </span>
                        <span className="shrink-0 font-semibold tabular-nums text-spa-ink">
                            {s.percent}%
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function Dashboard({
    stats,
    bookings,
    filters,
    range = '7d',
    revenueSeries = [],
    topServices = [],
    kpiComparison = {},
    recentActivities = [],
    statusOptions = [],
    timezone = 'Asia/Ho_Chi_Minh',
}) {
    const [from, setFrom] = useState(filters?.from ?? '');
    const [to, setTo] = useState(filters?.to ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const [q, setQ] = useState(filters?.q ?? '');
    const [reloading, setReloading] = useState(false);
    const [rangeLoading, setRangeLoading] = useState(false);
    const [confirmAction, setConfirmAction] = useState(null);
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
                range,
            },
            {
                only: ['stats', 'bookings', 'filters', 'topServices', 'kpiComparison', 'recentActivities'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setReloading(false),
            }
        );
    };

    const switchRange = (nextRange) => {
        if (nextRange === range || rangeLoading) return;
        setRangeLoading(true);
        router.get(
            '/admin',
            { from, to, status, q, range: nextRange },
            {
                only: ['range', 'revenueSeries'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setRangeLoading(false),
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

    const delta = kpiComparison?.bookings_delta ?? 0;
    const sparkValues = revenueSeries.length > 1
        ? revenueSeries.slice(-7).map((item) => Math.max(0, item.amount))
        : [10, 18, 14, 22, 19, 27, 25];

    return (
        <AdminLayout title="Tổng quan hoạt động">
            <Head title="Tổng quan hoạt động" />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-spa-muted">
                <span>
                    Khoảng lọc lịch hẹn: <strong className="text-spa-ink">{filters?.from}</strong> →{' '}
                    <strong className="text-spa-ink">{filters?.to}</strong> ({timezone})
                </span>
                {(status || q) && (
                    <button
                        type="button"
                        onClick={() => {
                            setStatus('');
                            setQ('');
                            applyFilters({ status: '', q: '' });
                        }}
                        className="font-semibold text-spa-primary hover:underline"
                    >
                        Đặt lại bộ lọc
                    </button>
                )}
            </div>

            {/* 4 KPI cards */}
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div className="theme-card p-5 flex flex-col justify-between gap-3">
                    <div className="flex items-start justify-between gap-2">
                        <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl" style={{ backgroundColor: 'var(--accent-soft)', color: 'var(--primary)' }}>
                            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                        </span>
                        <Sparkline color="#2E523F" points={sparkValues} />
                    </div>
                    <div>
                        <p className="text-xs font-medium text-spa-muted">Tiền cọc ròng</p>
                        <p className="mt-1 font-serif text-2xl font-bold tabular-nums text-spa-ink">
                            {formatVND(stats?.net_deposit ?? 0)}
                        </p>
                        <p className="mt-1 text-xs text-spa-muted tabular-nums">
                            Thu: {formatVND(stats?.gross_deposit ?? 0)} · Hoàn: {formatVND(stats?.refunded ?? 0)}
                        </p>
                    </div>
                </div>

                <div className="theme-card p-5 flex flex-col justify-between gap-3">
                    <div className="flex items-start justify-between gap-2">
                        <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl" style={{ backgroundColor: 'var(--st-pending-bg)', color: 'var(--st-pending-fg)' }}>
                            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="17" rx="2" />
                                <path d="M8 2v4M16 2v4M3 10h18" strokeLinecap="round" />
                            </svg>
                        </span>
                        <Sparkline color="#b7791f" points={[8, 12, 10, 16, 15, 19, 17]} />
                    </div>
                    <div>
                        <p className="text-xs font-medium text-spa-muted">Tổng lịch trong kỳ</p>
                        <p className="mt-1 font-serif text-2xl font-bold tabular-nums text-spa-ink">
                            {stats?.total ?? 0}
                        </p>
                        <p className="mt-1 text-xs text-spa-muted tabular-nums">
                            Hôm nay: {kpiComparison?.bookings_today ?? 0} ({delta >= 0 ? `+${delta}` : delta} so với hôm qua)
                        </p>
                    </div>
                </div>

                <div className="theme-card p-5 flex flex-col justify-between gap-3">
                    <div className="flex items-start justify-between gap-2">
                        <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl" style={{ backgroundColor: 'var(--st-confirmed-bg)', color: 'var(--st-confirmed-fg)' }}>
                            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                <circle cx="9" cy="8" r="3.5" />
                                <path d="M3 19a6 6 0 0 1 12 0" strokeLinecap="round" />
                                <path d="M17 11h4M19 9v4" strokeLinecap="round" />
                            </svg>
                        </span>
                        <Sparkline color="#7EA182" points={[4, 7, 9, 10, 12, 14, 16]} />
                    </div>
                    <div>
                        <p className="text-xs font-medium text-spa-muted">Khách hàng</p>
                        <p className="mt-1 font-serif text-2xl font-bold tabular-nums text-spa-ink">
                            {kpiComparison?.customers_total ?? 0}
                        </p>
                        <p className="mt-1 text-xs text-spa-muted">
                            Tài khoản thành viên
                        </p>
                    </div>
                </div>

                <div className="theme-card p-5 flex flex-col justify-between gap-3">
                    <div className="flex items-start justify-between gap-2">
                        <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl" style={{ backgroundColor: 'var(--elevated)', color: 'var(--primary)' }}>
                            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                <path d="M12 3l2.2 4.5 5 .7-3.6 3.5.9 5-4.5-2.4-4.5 2.4.9-5L4.8 8.2l5-.7L12 3Z" strokeLinejoin="round" />
                            </svg>
                        </span>
                        <Sparkline color="#8B806B" points={[5, 5, 6, 6, 7, 7, 7]} />
                    </div>
                    <div>
                        <p className="text-xs font-medium text-spa-muted">Chuyên viên hoạt động</p>
                        <p className="mt-1 font-serif text-2xl font-bold tabular-nums text-spa-ink">
                            {kpiComparison?.staff_active_count ?? 0}
                        </p>
                        <p className="mt-1 text-xs text-spa-muted">
                            Đang nhận lịch hẹn
                        </p>
                    </div>
                </div>
            </div>

            {/* Charts row */}
            <div className="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-12">
                <section className="theme-card p-5 lg:col-span-8">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="font-serif text-base font-bold text-spa-ink">Doanh thu cọc theo ngày</h2>
                            <p className="text-xs text-spa-muted">Tính ròng (tiền cọc thu − hoàn cọc) theo {timezone}</p>
                        </div>
                        <div className="inline-flex rounded-full border border-spa-border bg-spa-cream p-0.5 text-xs">
                            {RANGE_OPTIONS.map((opt) => (
                                <button
                                    key={opt.key}
                                    type="button"
                                    onClick={() => switchRange(opt.key)}
                                    disabled={rangeLoading}
                                    className={`rounded-full px-3 py-1 font-semibold transition-colors ${
                                        range === opt.key
                                            ? 'bg-spa-primary text-white'
                                            : 'text-spa-muted hover:text-spa-ink'
                                    }`}
                                >
                                    {opt.label}
                                </button>
                            ))}
                        </div>
                    </div>
                    <div className={rangeLoading ? 'opacity-50 transition-opacity' : 'transition-opacity'}>
                        <RevenueChart series={revenueSeries} />
                    </div>
                </section>

                <section className="theme-card p-5 lg:col-span-4 flex flex-col">
                    <div className="mb-4">
                        <h2 className="font-serif text-base font-bold text-spa-ink">Dịch vụ được yêu thích</h2>
                        <p className="text-xs text-spa-muted">Theo đơn xác nhận &amp; hoàn tất trong kỳ</p>
                    </div>
                    <div className="flex-1 flex items-center">
                        <div className="w-full">
                            <ServicesDonut services={topServices} />
                        </div>
                    </div>
                </section>
            </div>

            {/* Bookings + Activity row */}
            <div className="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-12">
                <section className="theme-card p-4 sm:p-5 lg:col-span-8">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-serif text-base font-bold text-spa-ink">Lịch hẹn</h2>
                        <div className="flex flex-wrap items-center gap-3 text-xs text-spa-muted">
                            <span>Xác nhận: <strong className="text-spa-ink tabular-nums">{stats?.confirmed ?? 0}</strong></span>
                            <span>·</span>
                            <span>Chờ cọc: <strong className="text-spa-ink tabular-nums">{stats?.pending_payment ?? 0}</strong></span>
                            <span>·</span>
                            <span>Hủy: <strong className="text-spa-ink tabular-nums">{stats?.cancelled ?? 0}</strong></span>
                            <Link href="/admin/bookings" className="font-semibold text-spa-primary hover:underline">
                                Xem tất cả →
                            </Link>
                        </div>
                    </div>

                    <form
                        onSubmit={handleSearchSubmit}
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 items-end"
                    >
                        <div className="lg:col-span-3">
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
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-2.5 py-2 text-xs text-spa-ink"
                            />
                        </div>

                        <div className="lg:col-span-3">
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
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-2.5 py-2 text-xs text-spa-ink"
                            />
                        </div>

                        <div className="lg:col-span-2">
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
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-2 py-2 text-xs text-spa-ink"
                            >
                                <option value="">Tất cả</option>
                                {statusOptions.map((st) => (
                                    <option key={st} value={st}>
                                        {STATUS_META[st]?.label ?? st}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="lg:col-span-2">
                            <label htmlFor="filter_q" className="block text-xs font-semibold text-spa-ink mb-1">
                                Mã / SĐT
                            </label>
                            <input
                                id="filter_q"
                                type="search"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="BK- / 090..."
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-2.5 py-2 text-xs text-spa-ink"
                            />
                        </div>

                        <div className="lg:col-span-2">
                            <button
                                type="submit"
                                disabled={reloading}
                                className="w-full rounded-lg bg-spa-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-95 disabled:opacity-60"
                            >
                                Lọc
                            </button>
                        </div>
                    </form>

                    {/* Mobile cards (< md) */}
                    <div className={`mt-4 space-y-3 md:hidden ${reloading ? 'opacity-60' : ''}`}>
                        {bookings?.data?.length ? (
                            bookings.data.map((row) => (
                                <div key={row.id} className="rounded-xl border border-spa-border bg-spa-cream/50 p-3.5 space-y-2 text-xs">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="font-mono font-semibold text-spa-ink">{row.booking_code}</div>
                                            <div className="text-spa-muted">{row.start_at_local}</div>
                                        </div>
                                        <StatusPill status={row.status} />
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <div className="min-w-0">
                                            <div className="font-semibold text-spa-ink truncate">{row.customer_name}</div>
                                            <div className="text-spa-muted tabular-nums">{row.customer_phone}</div>
                                        </div>
                                        <div className="text-right shrink-0 tabular-nums">
                                            <div className="font-semibold text-spa-ink">{formatVND(row.total_amount)}</div>
                                            <div className="text-spa-muted">Cọc {formatVND(row.deposit_amount)}</div>
                                        </div>
                                    </div>
                                    <div className="text-spa-muted">{row.service_name} · {row.staff_name}</div>
                                    {row.status === 'confirmed' && (
                                        <div className="flex gap-2 pt-1">
                                            <button
                                                type="button"
                                                onClick={() => setConfirmAction({ type: 'complete', booking: row })}
                                                className="flex-1 rounded-lg bg-spa-primary px-3 py-1.5 text-xs font-semibold text-white"
                                            >
                                                Hoàn thành
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setConfirmAction({ type: 'no-show', booking: row })}
                                                className="flex-1 rounded-lg border border-spa-border bg-spa-surface px-3 py-1.5 text-xs font-semibold text-spa-ink"
                                            >
                                                Không đến
                                            </button>
                                        </div>
                                    )}
                                </div>
                            ))
                        ) : (
                            <p className="py-6 text-center text-sm text-spa-muted">
                                Không có lịch hẹn phù hợp với bộ lọc hiện tại.
                            </p>
                        )}
                    </div>

                    {/* Desktop table (>= md) */}
                    <div className={`mt-5 hidden overflow-x-auto md:block transition-opacity ${reloading ? 'opacity-60' : ''}`}>
                        <table className="w-full min-w-[680px] border-collapse text-left text-sm">
                            <thead>
                                <tr className="border-b border-spa-border text-[11px] uppercase tracking-wider text-spa-muted">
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
                                    bookings.data.map((row) => (
                                        <tr key={row.id} className="border-b border-spa-border/70">
                                            <td className="py-3 pr-3 font-mono text-xs font-semibold text-spa-ink">
                                                <div>{row.booking_code}</div>
                                                {row.discount_amount > 0 && row.voucher_code && (
                                                    <span className="mt-0.5 inline-block rounded bg-spa-sand px-1.5 py-0.5 text-[10px] font-semibold text-spa-primary">
                                                        {row.voucher_code}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 text-xs">
                                                <div className="font-semibold text-spa-ink">{row.customer_name}</div>
                                                <div className="text-spa-muted tabular-nums">{row.customer_phone}</div>
                                            </td>
                                            <td className="py-3 pr-3 text-xs">
                                                <div className="text-spa-ink">{row.service_name}</div>
                                                <div className="text-spa-muted">{row.staff_name}</div>
                                            </td>
                                            <td className="py-3 pr-3 text-xs tabular-nums text-spa-ink whitespace-nowrap">
                                                {row.start_at_local}
                                            </td>
                                            <td className="py-3 pr-3 text-xs tabular-nums whitespace-nowrap">
                                                <div className="font-semibold text-spa-ink">{formatVND(row.total_amount)}</div>
                                                <div className="text-spa-muted">Cọc: {formatVND(row.deposit_amount)}</div>
                                            </td>
                                            <td className="py-3 pr-3">
                                                <StatusPill status={row.status} />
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
                                    ))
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

                <section className="theme-card p-5 lg:col-span-4">
                    <h2 className="font-serif text-base font-bold text-spa-ink">Hoạt động gần đây</h2>
                    <p className="text-xs text-spa-muted mb-4">Cập nhật trạng thái mới nhất</p>

                    {recentActivities.length > 0 ? (
                        <ul className="space-y-3">
                            {recentActivities.map((act) => {
                                const meta = STATUS_META[act.type] ?? {
                                    bg: 'var(--elevated)',
                                    fg: 'var(--primary)',
                                    dot: '#54665B',
                                };
                                return (
                                    <li key={act.id} className="flex items-start gap-3">
                                        <span
                                            className="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full"
                                            style={{ backgroundColor: meta.bg, color: meta.fg }}
                                            aria-hidden="true"
                                        >
                                            <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: meta.dot }} />
                                        </span>
                                        <div className="min-w-0 flex-1 text-xs">
                                            <div className="font-semibold text-spa-ink truncate">{act.title}</div>
                                            <div className="text-spa-muted truncate">{act.subtitle}</div>
                                            <div className="mt-0.5 text-[11px] text-spa-muted/80 tabular-nums">{act.at_human}</div>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    ) : (
                        <div className="flex h-36 items-center justify-center rounded-xl border border-dashed border-spa-border bg-spa-cream/60 text-xs text-spa-muted">
                            Chưa có hoạt động nào được ghi nhận.
                        </div>
                    )}
                </section>
            </div>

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
