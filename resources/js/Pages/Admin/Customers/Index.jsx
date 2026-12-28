import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import Badge from '../../../Components/UI/Badge';

export default function CustomersIndex({
    customers,
    filters,
    tierOptions = [],
}) {
    const [q, setQ] = useState(filters?.q ?? '');
    const [tier, setTier] = useState(filters?.tier ?? '');
    const [reloading, setReloading] = useState(false);
    const [selectedCustomer, setSelectedCustomer] = useState(null);

    useEffect(() => {
        if (!selectedCustomer) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setSelectedCustomer(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [selectedCustomer]);

    const applyFilters = (next = {}) => {
        setReloading(true);
        router.get(
            '/admin/customers',
            {
                q: next.q ?? q,
                tier: next.tier ?? tier,
            },
            {
                only: ['customers', 'filters'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setReloading(false),
            }
        );
    };

    return (
        <AdminLayout title="Khách hàng thân thiết">
            <Head title="Khách hàng thân thiết" />

            <section className="rounded-2xl border border-spa-border bg-spa-surface p-4 sm:p-5">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilters({ q });
                    }}
                    className="grid gap-3 sm:grid-cols-12 items-end"
                >
                    <div className="sm:col-span-6">
                        <label htmlFor="cust_q" className="block text-xs font-semibold text-spa-ink mb-1">
                            Tìm theo tên, email hoặc SĐT
                        </label>
                        <input
                            id="cust_q"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Nguyễn..., 090..., @yahoo.com"
                            className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        />
                    </div>
                    <div className="sm:col-span-4">
                        <label htmlFor="cust_tier" className="block text-xs font-semibold text-spa-ink mb-1">
                            Hạng thành viên
                        </label>
                        <select
                            id="cust_tier"
                            value={tier}
                            onChange={(e) => {
                                setTier(e.target.value);
                                applyFilters({ tier: e.target.value });
                            }}
                            className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        >
                            <option value="">Tất cả hạng</option>
                            {tierOptions.map((t) => (
                                <option key={t.value} value={t.value}>
                                    {t.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="sm:col-span-2">
                        <button
                            type="submit"
                            disabled={reloading}
                            className="w-full rounded-lg bg-spa-primary px-3 py-2 text-sm font-semibold text-white hover:opacity-95 disabled:opacity-60"
                        >
                            Lọc
                        </button>
                    </div>
                </form>

                <div className={`mt-5 overflow-x-auto transition-opacity ${reloading ? 'opacity-60' : ''}`}>
                    <table className="w-full min-w-[680px] border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-b border-spa-border text-xs uppercase tracking-wider text-spa-muted">
                                <th className="py-2.5 pr-3">Khách hàng</th>
                                <th className="py-2.5 pr-3">Liên hệ</th>
                                <th className="py-2.5 pr-3">Hạng</th>
                                <th className="py-2.5 pr-3">Điểm tích lũy</th>
                                <th className="py-2.5 pr-3">Đơn (hoàn tất / tổng)</th>
                                <th className="py-2.5">Lịch sử điểm</th>
                            </tr>
                        </thead>
                        <tbody>
                            {customers?.data?.length ? (
                                customers.data.map((c) => (
                                    <tr key={c.id} className="border-b border-spa-border/70">
                                        <td className="py-3 pr-3 font-medium text-spa-ink">{c.name}</td>
                                        <td className="py-3 pr-3 text-xs">
                                            <div className="tabular-nums text-spa-ink">{c.phone}</div>
                                            <div className="text-spa-muted">{c.email}</div>
                                        </td>
                                        <td className="py-3 pr-3">
                                            <Badge tone="success">{c.membership_tier_label}</Badge>
                                        </td>
                                        <td className="py-3 pr-3 font-semibold tabular-nums text-spa-primary">
                                            {c.loyalty_points} điểm
                                        </td>
                                        <td className="py-3 pr-3 text-xs tabular-nums text-spa-ink">
                                            {c.completed_bookings_count} / {c.bookings_count}
                                        </td>
                                        <td className="py-3">
                                            <button
                                                type="button"
                                                onClick={() => setSelectedCustomer(c)}
                                                className="rounded-md border border-spa-border bg-spa-cream px-2.5 py-1 text-xs font-semibold text-spa-ink hover:bg-spa-sand"
                                            >
                                                Xem ({c.loyalty_logs?.length ?? 0})
                                            </button>
                                        </td>
                                    </tr>
                                ))
                            ) : (
                                <tr>
                                    <td colSpan={6} className="py-8 text-center text-sm text-spa-muted">
                                        Không tìm thấy khách hàng phù hợp.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {customers?.links?.length > 3 && (
                    <nav aria-label="Phân trang khách hàng" className="mt-4 flex flex-wrap justify-end gap-1.5 text-xs">
                        {customers.links.map((link, idx) =>
                            link.url ? (
                                <Link
                                    key={`${link.label}-${idx}`}
                                    href={link.url}
                                    preserveState
                                    preserveScroll
                                    only={['customers']}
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
                    </nav>
                )}
            </section>

            {selectedCustomer && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="customer-points-title"
                    onClick={(e) => e.target === e.currentTarget && setSelectedCustomer(null)}
                >
                    <div className="w-full max-w-lg max-h-[85vh] overflow-y-auto rounded-2xl border border-spa-border bg-spa-surface p-5 shadow-xl space-y-4">
                        <div className="flex items-start justify-between border-b border-spa-border pb-3">
                            <div>
                                <h2 id="customer-points-title" className="font-serif text-lg font-semibold text-spa-ink">
                                    Lịch sử tích điểm — {selectedCustomer.name}
                                </h2>
                                <p className="text-xs text-spa-muted mt-0.5">
                                    {selectedCustomer.membership_tier_label} · {selectedCustomer.loyalty_points} điểm hiện có
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setSelectedCustomer(null)}
                                aria-label="Đóng"
                                className="px-2 py-1 text-lg text-spa-muted"
                            >
                                ×
                            </button>
                        </div>

                        {selectedCustomer.loyalty_logs?.length ? (
                            <ul className="divide-y divide-spa-border/70 text-sm">
                                {selectedCustomer.loyalty_logs.map((log) => (
                                    <li key={log.id} className="py-2.5 flex items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="font-medium text-spa-ink truncate">{log.note || log.event_type}</div>
                                            <div className="text-xs text-spa-muted">{log.created_at_local}</div>
                                        </div>
                                        <div className="text-right shrink-0 tabular-nums">
                                            <div className={`font-bold ${log.points_delta >= 0 ? 'text-emerald-700' : 'text-red-700'}`}>
                                                {log.points_delta >= 0 ? `+${log.points_delta}` : log.points_delta}
                                            </div>
                                            <div className="text-[11px] text-spa-muted">Số dư: {log.balance_after}</div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="py-4 text-center text-sm text-spa-muted">
                                Khách hàng này chưa có lịch sử tích điểm.
                            </p>
                        )}
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
