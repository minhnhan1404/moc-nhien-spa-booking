import { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import BrandLogo from '@/Components/UI/BrandLogo';

const NAV_ITEMS = [
    {
        href: '/admin',
        label: 'Tổng quan',
        match: (url) => url === '/admin' || url.startsWith('/admin?'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <rect x="3" y="3" width="7" height="7" rx="1.5" />
                <rect x="14" y="3" width="7" height="7" rx="1.5" />
                <rect x="3" y="14" width="7" height="7" rx="1.5" />
                <rect x="14" y="14" width="7" height="7" rx="1.5" />
            </svg>
        ),
    },
    {
        href: '/admin/bookings',
        label: 'Lịch đặt',
        match: (url) => url.startsWith('/admin/bookings'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <rect x="3" y="4" width="18" height="17" rx="2" />
                <path d="M8 2v4M16 2v4M3 10h18" strokeLinecap="round" />
            </svg>
        ),
    },
    {
        href: '/admin/notifications',
        label: 'Thông báo',
        match: (url) => url.startsWith('/admin/notifications'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9Z" strokeLinejoin="round" />
                <path d="M13.73 21a2 2 0 0 1-3.46 0" strokeLinecap="round" />
            </svg>
        ),
    },
    {
        href: '/admin/vouchers',
        label: 'Voucher',
        match: (url) => url.startsWith('/admin/vouchers'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <path d="M4 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v3a2 2 0 1 0 0 4v3a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-3a2 2 0 1 0 0-4V7Z" />
                <path d="M12 8v8" strokeDasharray="2 2" />
            </svg>
        ),
    },
    {
        href: '/admin/customers',
        label: 'Khách hàng',
        match: (url) => url.startsWith('/admin/customers'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <circle cx="9" cy="8" r="3.5" />
                <path d="M3 19a6 6 0 0 1 12 0" strokeLinecap="round" />
                <path d="M16 11a3 3 0 1 0 0-6" strokeLinecap="round" />
                <path d="M18 19a5 5 0 0 0-2-4" strokeLinecap="round" />
            </svg>
        ),
    },
    {
        href: '/admin/campaigns',
        label: 'Chiến dịch email',
        match: (url) => url.startsWith('/admin/campaigns'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <rect x="3" y="5" width="18" height="14" rx="2" />
                <path d="m3 7 9 6 9-6" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
        ),
    },
    {
        href: '/admin/services',
        label: 'Dịch vụ',
        match: (url) => url.startsWith('/admin/services'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <path d="M12 20c4.4 0 8-3.6 8-8 0-4-3.2-7.4-8-9-4.8 1.6-8 5-8 9 0 4.4 3.6 8 8 8Z" />
                <path d="M12 20V9" strokeLinecap="round" />
            </svg>
        ),
    },
    {
        href: '/admin/staff',
        label: 'Chuyên viên',
        match: (url) => url.startsWith('/admin/staff'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <circle cx="12" cy="8" r="4" />
                <path d="M4 20a8 8 0 0 1 16 0" strokeLinecap="round" />
            </svg>
        ),
    },
    {
        href: '/admin/settings',
        label: 'Cài đặt',
        match: (url) => url.startsWith('/admin/settings'),
        icon: (
            <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <circle cx="12" cy="12" r="3" />
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 1 1 0 4h-.09c-.66 0-1.25.4-1.51 1Z" />
            </svg>
        ),
    },
];

function getGreeting(timezone) {
    try {
        const hourStr = new Intl.DateTimeFormat('en-GB', {
            hour: 'numeric',
            hour12: false,
            timeZone: timezone,
        }).format(new Date());
        const hour = Number.parseInt(hourStr, 10);
        if (hour < 12) return { text: 'Chào buổi sáng', isEvening: false };
        if (hour < 18) return { text: 'Chào buổi chiều', isEvening: false };
        return { text: 'Chào buổi tối', isEvening: true };
    } catch {
        return { text: 'Xin chào', isEvening: false };
    }
}

function getTodayLabel(timezone) {
    try {
        return new Intl.DateTimeFormat('vi-VN', {
            weekday: 'short',
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            timeZone: timezone,
        }).format(new Date());
    } catch {
        return '';
    }
}

function getInitials(name = '') {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'AD';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

export default function AdminLayout({ title = 'Quản trị', children }) {
    const { url, props } = usePage();
    const { business, auth, flash, errors, adminNotifications } = props;
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [bellOpen, setBellOpen] = useState(false);
    const bellRef = useRef(null);

    const unreadCount = adminNotifications?.unread_count ?? 0;
    const notifItems = adminNotifications?.items ?? [];

    useEffect(() => {
        if (!bellOpen) return undefined;
        const onClickOutside = (e) => {
            if (bellRef.current && !bellRef.current.contains(e.target)) {
                setBellOpen(false);
            }
        };
        const onKeyDown = (e) => {
            if (e.key === 'Escape') setBellOpen(false);
        };
        document.addEventListener('mousedown', onClickOutside);
        window.addEventListener('keydown', onKeyDown);
        return () => {
            document.removeEventListener('mousedown', onClickOutside);
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [bellOpen]);

    const timezone = business?.timezone ?? 'Asia/Ho_Chi_Minh';
    const businessName = business?.name ?? 'Mộc Nhiên Spa';
    const userName = auth?.user?.name ?? 'Quản trị viên';
    const greeting = getGreeting(timezone);
    const todayLabel = getTodayLabel(timezone);

    useEffect(() => {
        if (!sidebarOpen) {
            return undefined;
        }

        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                setSidebarOpen(false);
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => {
            document.body.style.overflow = prevOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [sidebarOpen]);

    const sidebarContent = (
        <div
            className="relative flex h-full flex-col overflow-hidden text-white"
            style={{ backgroundColor: 'var(--sidebar-bg)' }}
        >
            {/* Subtle botanical leaf watermark */}
            <svg
                aria-hidden="true"
                viewBox="0 0 180 220"
                className="pointer-events-none absolute -bottom-6 -right-8 h-52 w-44 text-white"
                style={{ opacity: 0.14 }}
                fill="none"
                stroke="currentColor"
                strokeWidth="1.5"
            >
                <path d="M90 210 C88 150, 72 95, 32 30" strokeLinecap="round" />
                <path d="M84 170 C115 162, 138 140, 148 112 C116 116, 94 134, 84 170 Z" />
                <path d="M76 135 C42 132, 18 114, 10 86 C42 86, 66 102, 76 135 Z" />
                <path d="M62 96 C96 86, 122 64, 132 34 C98 38, 72 60, 62 96 Z" />
                <path d="M46 60 C24 52, 12 34, 10 14 C32 18, 44 36, 46 60 Z" />
            </svg>

            <div
                className="relative z-10 flex items-center justify-between gap-2 px-5 py-5"
                style={{ borderBottom: '1px solid var(--sidebar-border)' }}
            >
                <Link
                    href="/admin"
                    onClick={() => setSidebarOpen(false)}
                    className="flex items-center gap-2.5 min-w-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white rounded-lg"
                >
                    <span className="h-10 w-10 shrink-0 rounded-full bg-white/10 p-1 flex items-center justify-center">
                        <span className="brightness-0 invert block h-full w-full">
                            <BrandLogo decorative />
                        </span>
                    </span>
                    <div className="min-w-0">
                        <div className="truncate font-serif text-base font-semibold leading-tight text-white">
                            {businessName}
                        </div>
                        <div className="truncate text-[11px] text-white/75">
                            Không gian quản trị
                        </div>
                    </div>
                </Link>
                <button
                    type="button"
                    onClick={() => setSidebarOpen(false)}
                    aria-label="Đóng thanh bên"
                    className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-white/80 hover:bg-white/10 lg:hidden"
                >
                    <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
                        <path d="M6 6l12 12M18 6L6 18" strokeLinecap="round" />
                    </svg>
                </button>
            </div>

            <nav aria-label="Menu quản trị" className="relative z-10 flex-1 space-y-1 p-3.5">
                {NAV_ITEMS.map((item) => {
                    const active = item.match(url);
                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            onClick={() => setSidebarOpen(false)}
                            style={active ? { backgroundColor: 'var(--sidebar-active)' } : undefined}
                            className={`flex min-h-[44px] items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white ${
                                active
                                    ? 'font-semibold text-white'
                                    : 'font-medium text-white/80 hover:bg-white/10 hover:text-white'
                            }`}
                        >
                            {item.icon}
                            <span>{item.label}</span>
                        </Link>
                    );
                })}
            </nav>

            <div
                className="relative z-10 space-y-2 p-3.5"
                style={{ borderTop: '1px solid var(--sidebar-border)' }}
            >
                <Link
                    href="/"
                    onClick={() => setSidebarOpen(false)}
                    className="flex min-h-[42px] items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/10 px-3 py-2 text-sm font-medium text-white transition-colors hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                >
                    Về trang chủ
                </Link>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    className="flex w-full min-h-[42px] items-center justify-center rounded-xl border border-white/15 px-3 py-2 text-sm font-medium text-white/85 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                >
                    Đăng xuất
                </Link>
            </div>
        </div>
    );

    return (
        <div className="flex min-h-screen bg-spa-cream text-spa-ink">
            <aside className="hidden w-[240px] shrink-0 lg:block">
                <div className="sticky top-0 h-screen">{sidebarContent}</div>
            </aside>

            {sidebarOpen && (
                <div className="fixed inset-0 z-40 flex lg:hidden" role="dialog" aria-modal="true" aria-label="Menu quản trị">
                    <div
                        className="fixed inset-0 bg-spa-ink/55 backdrop-blur-[1px]"
                        onClick={() => setSidebarOpen(false)}
                        aria-hidden="true"
                    />
                    <aside className="relative z-10 w-64 max-w-[85vw] shadow-2xl">
                        {sidebarContent}
                    </aside>
                </div>
            )}

            <div className="flex min-w-0 flex-1 flex-col">
                {/* Mobile forest header */}
                <div
                    className="sticky top-0 z-20 flex h-14 items-center justify-between gap-3 px-4 text-white lg:hidden"
                    style={{ backgroundColor: 'var(--sidebar-bg)' }}
                >
                    <button
                        type="button"
                        onClick={() => setSidebarOpen(true)}
                        aria-expanded={sidebarOpen}
                        aria-label="Mở menu quản trị"
                        className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    >
                        <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
                            <path d="M4 7h16M4 12h16M4 17h16" strokeLinecap="round" />
                        </svg>
                    </button>
                    <span className="truncate font-serif text-base font-semibold">{businessName}</span>
                    <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/20 text-xs font-bold">
                        {getInitials(userName)}
                    </span>
                </div>

                {/* Warm cream top bar */}
                <header className="relative flex flex-wrap items-center justify-between gap-3 overflow-hidden px-4 pt-5 pb-2 sm:px-6">
                    <svg
                        aria-hidden="true"
                        viewBox="0 0 120 60"
                        className="pointer-events-none absolute -top-2 left-2 h-14 w-28 text-spa-primary"
                        style={{ opacity: 0.08 }}
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.5"
                    >
                        <path d="M8 54 C30 40, 58 24, 108 12" strokeLinecap="round" />
                        <path d="M42 36 C38 18, 52 8, 66 8 C64 24, 54 34, 42 36 Z" />
                        <path d="M72 24 C74 8, 90 2, 104 4 C98 18, 86 24, 72 24 Z" />
                    </svg>

                    <div className="relative z-10 min-w-0">
                        <p className="inline-flex items-center gap-1.5 text-xs font-medium text-spa-muted">
                            {greeting.isEvening ? (
                                <svg className="h-3.5 w-3.5 text-spa-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z" />
                                </svg>
                            ) : (
                                <svg className="h-3.5 w-3.5 text-spa-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                    <circle cx="12" cy="12" r="4" />
                                    <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" strokeLinecap="round" />
                                </svg>
                            )}
                            <span>
                                {greeting.text}, <strong className="text-spa-ink">{userName}</strong>
                            </span>
                        </p>
                        <h1 className="truncate font-serif text-xl font-semibold text-spa-ink sm:text-2xl">
                            {title}
                        </h1>
                    </div>

                    <div className="relative z-10 flex shrink-0 items-center gap-2.5">
                        {todayLabel && (
                            <span className="hidden rounded-full border border-spa-border bg-spa-surface px-3 py-1.5 text-xs font-medium text-spa-muted sm:inline-flex">
                                {todayLabel}
                            </span>
                        )}

                        <div className="relative" ref={bellRef}>
                            <button
                                type="button"
                                onClick={() => setBellOpen((o) => !o)}
                                aria-label="Thông báo quản trị"
                                aria-expanded={bellOpen}
                                className="relative inline-flex h-9 w-9 items-center justify-center rounded-full border border-spa-border bg-spa-surface text-spa-ink hover:bg-spa-sand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                            >
                                <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9Z" strokeLinejoin="round" />
                                    <path d="M13.73 21a2 2 0 0 1-3.46 0" strokeLinecap="round" />
                                </svg>
                                {unreadCount > 0 && (
                                    <span className="absolute -top-1 -right-1 inline-flex min-w-[18px] h-[18px] items-center justify-center rounded-full bg-red-700 px-1 text-[10px] font-bold text-white tabular-nums">
                                        {unreadCount > 99 ? '99+' : unreadCount}
                                    </span>
                                )}
                            </button>

                            {bellOpen && (
                                <div className="absolute right-0 mt-2 w-80 max-w-[90vw] rounded-2xl border border-spa-border bg-spa-surface shadow-xl overflow-hidden z-40">
                                    <div className="flex items-center justify-between border-b border-spa-border px-4 py-2.5">
                                        <span className="text-xs font-bold text-spa-ink">Thông báo ({unreadCount} chưa đọc)</span>
                                        {unreadCount > 0 && (
                                            <button
                                                type="button"
                                                onClick={() => router.post('/admin/notifications/read-all', {}, { preserveScroll: true })}
                                                className="text-[11px] font-semibold text-spa-primary hover:underline"
                                            >
                                                Đọc tất cả
                                            </button>
                                        )}
                                    </div>
                                    <ul className="max-h-72 overflow-y-auto divide-y divide-spa-border/70">
                                        {notifItems.length === 0 ? (
                                            <li className="px-4 py-6 text-center text-xs text-spa-muted">Chưa có thông báo nào.</li>
                                        ) : (
                                            notifItems.map((n) => (
                                                <li
                                                    key={n.id}
                                                    className={`px-4 py-2.5 text-xs ${n.is_read ? 'bg-spa-surface' : 'bg-spa-accent-soft/60'}`}
                                                >
                                                    <div className="flex items-start justify-between gap-2">
                                                        <span className="font-semibold text-spa-ink">{n.title}</span>
                                                        {!n.is_read && (
                                                            <button
                                                                type="button"
                                                                onClick={() => router.patch(`/admin/notifications/${n.id}/read`, {}, { preserveScroll: true })}
                                                                className="shrink-0 text-[10px] font-semibold text-spa-primary hover:underline"
                                                            >
                                                                Đã đọc
                                                            </button>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 text-spa-muted line-clamp-2">{n.body}</p>
                                                    <div className="mt-1 flex items-center justify-between text-[10px] text-spa-muted/80">
                                                        <span>{n.at_local}</span>
                                                        {n.target_url && (
                                                            <Link
                                                                href={n.target_url}
                                                                onClick={() => setBellOpen(false)}
                                                                className="font-semibold text-spa-primary hover:underline"
                                                            >
                                                                Mở →
                                                            </Link>
                                                        )}
                                                    </div>
                                                </li>
                                            ))
                                        )}
                                    </ul>
                                    <Link
                                        href="/admin/notifications"
                                        onClick={() => setBellOpen(false)}
                                        className="block border-t border-spa-border bg-spa-cream/60 py-2 text-center text-xs font-semibold text-spa-primary hover:bg-spa-sand"
                                    >
                                        Xem tất cả thông báo
                                    </Link>
                                </div>
                            )}
                        </div>

                        <span
                            className="inline-flex h-9 w-9 items-center justify-center rounded-full bg-spa-primary text-xs font-bold text-white"
                            title={`${userName}${auth?.user?.role ? ` (${auth.user.role})` : ''}`}
                        >
                            {getInitials(userName)}
                        </span>
                    </div>
                </header>

                <main className="flex-1 p-4 sm:p-6">
                    {flash?.success && (
                        <div
                            role="status"
                            className="mb-4 rounded-xl border px-4 py-3 text-sm font-medium"
                            style={{ backgroundColor: 'var(--st-confirmed-bg)', borderColor: '#c3decb', color: 'var(--st-confirmed-fg)' }}
                        >
                            {flash.success}
                        </div>
                    )}
                    {flash?.warning && (
                        <div
                            role="alert"
                            className="mb-4 rounded-xl border px-4 py-3 text-sm font-medium"
                            style={{ backgroundColor: 'var(--st-pending-bg)', borderColor: '#e9d29c', color: 'var(--st-pending-fg)' }}
                        >
                            {flash.warning}
                        </div>
                    )}
                    {(flash?.error || errors?.booking) && (
                        <div
                            role="alert"
                            className="mb-4 rounded-xl border px-4 py-3 text-sm font-medium"
                            style={{ backgroundColor: 'var(--st-late-bg)', borderColor: '#edc5bf', color: 'var(--st-late-fg)' }}
                        >
                            {flash?.error || errors?.booking}
                        </div>
                    )}
                    {children}
                </main>
            </div>
        </div>
    );
}
