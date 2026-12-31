import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

const TYPE_STYLES = {
    late_payment_review: { bg: 'var(--st-late-bg)', fg: 'var(--st-late-fg)', label: 'Cần rà soát' },
    booking_confirmed: { bg: 'var(--st-confirmed-bg)', fg: 'var(--st-confirmed-fg)', label: 'Xác nhận' },
    booking_cancelled: { bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)', label: 'Đã hủy' },
    booking_rescheduled: { bg: 'var(--st-pending-bg)', fg: 'var(--st-pending-fg)', label: 'Đổi lịch' },
    time_off_conflict: { bg: 'var(--st-pending-bg)', fg: 'var(--st-pending-fg)', label: 'Trùng nghỉ' },
};

export default function NotificationsIndex({ notifications, filter = 'all' }) {
    const rows = notifications?.data ?? [];

    const switchFilter = (next) => {
        router.get('/admin/notifications', { filter: next }, { preserveState: true, replace: true });
    };

    return (
        <AdminLayout title="Trung tâm thông báo">
            <Head title="Trung tâm thông báo" />

            <div className="space-y-4 max-w-4xl">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="inline-flex rounded-full border border-spa-border bg-spa-surface p-1 text-xs">
                        <button
                            type="button"
                            onClick={() => switchFilter('all')}
                            className={`rounded-full px-3.5 py-1.5 font-semibold ${filter === 'all' ? 'bg-spa-primary text-white' : 'text-spa-muted'}`}
                        >
                            Tất cả
                        </button>
                        <button
                            type="button"
                            onClick={() => switchFilter('unread')}
                            className={`rounded-full px-3.5 py-1.5 font-semibold ${filter === 'unread' ? 'bg-spa-primary text-white' : 'text-spa-muted'}`}
                        >
                            Chưa đọc
                        </button>
                    </div>

                    <button
                        type="button"
                        onClick={() => router.post('/admin/notifications/read-all', {}, { preserveScroll: true })}
                        className="rounded-xl border border-spa-border bg-spa-surface px-3.5 py-2 text-xs font-semibold text-spa-ink hover:bg-spa-sand"
                    >
                        Đánh dấu tất cả đã đọc
                    </button>
                </div>

                <div className="theme-card divide-y divide-spa-border overflow-hidden">
                    {rows.length === 0 ? (
                        <p className="py-10 text-center text-sm text-spa-muted">Không có thông báo nào.</p>
                    ) : (
                        rows.map((n) => {
                            const st = TYPE_STYLES[n.type] ?? { bg: 'var(--elevated)', fg: 'var(--primary)', label: n.type };
                            return (
                                <div
                                    key={n.id}
                                    className={`p-4 flex flex-wrap items-start justify-between gap-3 ${n.is_read ? 'bg-spa-surface' : 'bg-spa-accent-soft/50'}`}
                                >
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {!n.is_read && (
                                                <span className="h-2 w-2 rounded-full bg-spa-primary" aria-label="Chưa đọc" />
                                            )}
                                            <span
                                                className="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                                style={{ backgroundColor: st.bg, color: st.fg }}
                                            >
                                                {st.label}
                                            </span>
                                            <h2 className="text-sm font-semibold text-spa-ink">{n.title}</h2>
                                        </div>
                                        <p className="text-xs text-spa-muted">{n.body}</p>
                                        <div className="text-[11px] text-spa-muted/80 tabular-nums">{n.at_local}</div>
                                    </div>

                                    <div className="flex items-center gap-2 shrink-0">
                                        {n.target_url && (
                                            <Link
                                                href={n.target_url}
                                                className="rounded-lg bg-spa-primary px-3 py-1.5 text-xs font-semibold text-white hover:opacity-95"
                                            >
                                                Mở
                                            </Link>
                                        )}
                                        {!n.is_read && (
                                            <button
                                                type="button"
                                                onClick={() => router.patch(`/admin/notifications/${n.id}/read`, {}, { preserveScroll: true })}
                                                className="rounded-lg border border-spa-border bg-spa-cream px-3 py-1.5 text-xs font-semibold text-spa-ink hover:bg-spa-sand"
                                            >
                                                Đã đọc
                                            </button>
                                        )}
                                    </div>
                                </div>
                            );
                        })
                    )}
                </div>

                {notifications?.links?.length > 3 && (
                    <nav className="flex flex-wrap justify-end gap-1.5 text-xs">
                        {notifications.links.map((link, idx) =>
                            link.url ? (
                                <Link
                                    key={idx}
                                    href={link.url}
                                    preserveScroll
                                    className={`rounded-md border px-2.5 py-1 ${link.active ? 'bg-spa-primary text-white border-spa-primary' : 'bg-spa-surface border-spa-border'}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span key={idx} className="rounded-md border border-spa-border/50 px-2.5 py-1 text-spa-muted/60" dangerouslySetInnerHTML={{ __html: link.label }} />
                            )
                        )}
                    </nav>
                )}
            </div>
        </AdminLayout>
    );
}
