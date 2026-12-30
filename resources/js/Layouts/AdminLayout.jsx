import { useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';

const NAV_ITEMS = [
    { href: '/admin', label: 'Tổng quan', match: (url) => url === '/admin' || url.startsWith('/admin?') },
    { href: '/admin/vouchers', label: 'Voucher', match: (url) => url.startsWith('/admin/vouchers') },
    { href: '/admin/customers', label: 'Khách hàng', match: (url) => url.startsWith('/admin/customers') },
    { href: '/admin/campaigns', label: 'Khuyến mãi', match: (url) => url.startsWith('/admin/campaigns') },
];

export default function AdminLayout({ title = 'Quản trị', children }) {
    const { url, props } = usePage();
    const { business, auth, flash, errors } = props;
    const [sidebarOpen, setSidebarOpen] = useState(false);

    useEffect(() => {
        if (!sidebarOpen) {
            return undefined;
        }

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                setSidebarOpen(false);
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [sidebarOpen]);

    const sidebarContent = (
        <div className="flex h-full flex-col bg-spa-surface">
            <div className="flex h-16 items-center justify-between border-b border-spa-border px-5">
                <Link
                    href="/admin"
                    onClick={() => setSidebarOpen(false)}
                    className="font-serif text-lg font-semibold text-spa-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                >
                    {business?.name ?? 'Mộc Nhiên Spa'}
                </Link>
                <button
                    type="button"
                    onClick={() => setSidebarOpen(false)}
                    aria-label="Đóng thanh bên"
                    className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-spa-muted hover:bg-spa-sand lg:hidden"
                >
                    <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
                        <path d="M6 6l12 12M18 6L6 18" strokeLinecap="round" />
                    </svg>
                </button>
            </div>

            <nav aria-label="Menu quản trị" className="flex-1 space-y-1 p-4">
                {NAV_ITEMS.map((item) => {
                    const active = item.match(url);
                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            onClick={() => setSidebarOpen(false)}
                            className={`flex min-h-[44px] items-center rounded-lg px-3.5 py-2.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary ${
                                active
                                    ? 'bg-spa-primary text-white'
                                    : 'text-spa-ink hover:bg-spa-sand'
                            }`}
                        >
                            {item.label}
                        </Link>
                    );
                })}
            </nav>

            <div className="space-y-2 border-t border-spa-border p-4">
                <Link
                    href="/"
                    className="flex min-h-[40px] items-center justify-center rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm font-medium text-spa-ink transition-colors hover:bg-spa-sand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                >
                    Trang chủ
                </Link>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    className="flex w-full min-h-[40px] items-center justify-center rounded-lg border border-spa-border bg-spa-surface px-3 py-2 text-sm font-medium text-red-700 transition-colors hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700"
                >
                    Đăng xuất
                </Link>
            </div>
        </div>
    );

    return (
        <div className="flex min-h-screen bg-spa-cream text-spa-ink">
            <aside className="hidden w-64 shrink-0 border-r border-spa-border lg:block">
                {sidebarContent}
            </aside>

            {sidebarOpen && (
                <div className="fixed inset-0 z-40 flex lg:hidden" role="dialog" aria-modal="true" aria-label="Menu quản trị">
                    <div
                        className="fixed inset-0 bg-spa-ink/50"
                        onClick={() => setSidebarOpen(false)}
                        aria-hidden="true"
                    />
                    <aside className="relative z-10 w-72 max-w-[85vw] border-r border-spa-border shadow-xl">
                        {sidebarContent}
                    </aside>
                </div>
            )}

            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-spa-border bg-spa-surface px-4 sm:px-6">
                    <div className="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            onClick={() => setSidebarOpen(true)}
                            aria-expanded={sidebarOpen}
                            aria-label="Mở menu quản trị"
                            className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg border border-spa-border text-spa-ink hover:bg-spa-sand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary lg:hidden"
                        >
                            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
                                <path d="M4 7h16M4 12h16M4 17h16" strokeLinecap="round" />
                            </svg>
                        </button>
                        <h1 className="truncate font-serif text-lg font-semibold text-spa-ink sm:text-xl">
                            {title}
                        </h1>
                    </div>

                    <div className="flex shrink-0 items-center gap-3 text-sm text-spa-muted">
                        <span className="hidden rounded-full border border-spa-border bg-spa-sand px-2.5 py-1 text-xs font-medium text-spa-ink sm:inline-flex">
                            {business?.timezone ?? 'Asia/Ho_Chi_Minh'}
                        </span>
                        <span className="truncate max-w-[140px]">
                            {auth?.user?.name ?? 'Chưa đăng nhập'}
                            {auth?.user?.role && ` (${auth.user.role})`}
                        </span>
                    </div>
                </header>

                <main className="flex-1 p-4 sm:p-6">
                    {flash?.success && (
                        <div role="status" className="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                            {flash.success}
                        </div>
                    )}
                    {(flash?.error || errors?.booking) && (
                        <div role="alert" className="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-900">
                            {flash?.error || errors?.booking}
                        </div>
                    )}
                    {children}
                </main>
            </div>
        </div>
    );
}
