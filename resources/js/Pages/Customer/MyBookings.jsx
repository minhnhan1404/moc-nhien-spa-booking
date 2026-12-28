import { Head, Link, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import Badge from '@/Components/UI/Badge';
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

export default function MyBookings({ bookings, timezone = 'Asia/Ho_Chi_Minh' }) {
    const { auth, flash } = usePage().props;
    const user = auth?.user;

    return (
        <PublicLayout>
            <Head title="Lịch hẹn của tôi" />
            <div className="mx-auto w-full max-w-4xl px-4 sm:px-6 py-8 space-y-5">
                {flash?.success && (
                    <div role="status" className="rounded-lg p-3.5 text-sm font-medium badge-confirmed">
                        {flash.success}
                    </div>
                )}

                <div className="theme-card p-5 flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="theme-heading text-xl font-bold">Lịch hẹn của tôi</h1>
                            {user?.membership_tier_label && (
                                <Badge tone="success">{user.membership_tier_label}</Badge>
                            )}
                        </div>
                        <p className="text-xs" style={{ color: 'var(--muted)' }}>
                            Điểm tích lũy: <strong style={{ color: 'var(--accent)' }}>{user?.loyalty_points ?? 0} điểm</strong> · Múi giờ {timezone}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Link href="/profile" className="theme-btn-outline focus-ring px-3 py-1.5 text-xs font-semibold">
                            Hồ sơ cá nhân
                        </Link>
                        <Link href="/" className="theme-btn-primary focus-ring px-3 py-1.5 text-xs font-semibold">
                            + Đặt lịch mới
                        </Link>
                    </div>
                </div>

                {bookings?.data?.length ? (
                    <div className="space-y-3">
                        {bookings.data.map((item) => {
                            const meta = STATUS_META[item.status] ?? { label: item.status, tone: 'neutral' };
                            return (
                                <article key={item.id} className="theme-card p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div className="space-y-1 min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-mono text-xs font-semibold" style={{ color: 'var(--muted)' }}>
                                                {item.booking_code}
                                            </span>
                                            <Badge tone={meta.tone}>{meta.label}</Badge>
                                        </div>
                                        <h2 className="font-semibold text-sm sm:text-base">{item.service_name}</h2>
                                        <p className="text-xs" style={{ color: 'var(--muted)' }}>
                                            Chuyên viên: {item.staff_name} · {item.duration_minutes}p ·{' '}
                                            <span className="tabular-nums font-medium">{item.start_at_local}</span>
                                        </p>
                                    </div>
                                    <div className="flex sm:flex-col items-center sm:items-end justify-between gap-2 shrink-0">
                                        <div className="sm:text-right">
                                            <div className="text-xs" style={{ color: 'var(--muted)' }}>Cọc: {formatVND(item.deposit_amount)}</div>
                                            <div className="text-sm font-bold tabular-nums">{formatVND(item.total_amount)}</div>
                                        </div>
                                        <Link
                                            href={item.checkout_url}
                                            className="theme-btn-outline focus-ring px-3 py-1.5 text-xs font-semibold"
                                        >
                                            Chi tiết / Thanh toán →
                                        </Link>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                ) : (
                    <div className="theme-card p-10 text-center space-y-3">
                        <p className="text-sm" style={{ color: 'var(--muted)' }}>
                            Bạn chưa có lịch hẹn nào gắn với tài khoản này.
                        </p>
                        <Link href="/" className="theme-btn-primary focus-ring inline-flex px-4 py-2 text-sm font-semibold">
                            Đặt lịch đầu tiên
                        </Link>
                    </div>
                )}

                {bookings?.links?.length > 3 && (
                    <nav aria-label="Phân trang lịch hẹn" className="flex flex-wrap justify-end gap-1.5 text-xs">
                        {bookings.links.map((link, idx) =>
                            link.url ? (
                                <Link
                                    key={`${link.label}-${idx}`}
                                    href={link.url}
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
            </div>
        </PublicLayout>
    );
}
