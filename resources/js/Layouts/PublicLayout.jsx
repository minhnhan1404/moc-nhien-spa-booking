import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';

export default function PublicLayout({ children }) {
    const { url, props } = usePage();
    const { business, flash } = props;
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    const isHome = url === '/';

    return (
        <div className="flex min-h-screen flex-col bg-spa-cream text-spa-ink">
            <header className="sticky top-0 z-30 border-b border-spa-border bg-spa-cream/95 backdrop-blur-sm">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
                    <Link
                        href="/"
                        className="inline-flex min-h-[44px] items-center gap-2.5 rounded-lg pr-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                    >
                        <span className="inline-flex h-9 w-9 items-center justify-center rounded-full bg-spa-primary text-white">
                            <svg
                                className="h-5 w-5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="1.75"
                                aria-hidden="true"
                            >
                                <path
                                    d="M12 20c4.5-2.5 7-6.5 7-11.5C15 8.5 12 6 12 4c0 2-3 4.5-7 4.5 0 5 2.5 9 7 11.5Z"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                />
                                <path d="M12 20V11" strokeLinecap="round" />
                            </svg>
                        </span>
                        <span className="font-serif text-lg font-semibold tracking-tight text-spa-ink">
                            {business?.name ?? 'Mộc Yên Spa'}
                        </span>
                    </Link>

                    <nav aria-label="Điều hướng chính" className="hidden items-center gap-1 md:flex">
                        <Link
                            href="/"
                            className={`rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary ${isHome
                                    ? 'bg-spa-sand text-spa-primary'
                                    : 'text-spa-muted hover:bg-spa-sand hover:text-spa-ink'
                                }`}
                        >
                            Trang chủ
                        </Link>
                        <a
                            href="#dich-vu"
                            className="rounded-lg px-3.5 py-2 text-sm font-medium text-spa-muted transition-colors hover:bg-spa-sand hover:text-spa-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                        >
                            Dịch vụ
                        </a>
                        <Link
                            href="/admin"
                            className="ml-2 inline-flex min-h-[40px] items-center rounded-lg border border-spa-border bg-spa-surface px-4 py-2 text-sm font-medium text-spa-ink transition-colors hover:bg-spa-sand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                        >
                            Khu quản trị
                        </Link>
                    </nav>

                    <button
                        type="button"
                        onClick={() => setMobileMenuOpen((prev) => !prev)}
                        aria-expanded={mobileMenuOpen}
                        aria-label={mobileMenuOpen ? 'Đóng menu' : 'Mở menu'}
                        className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg border border-spa-border bg-spa-surface text-spa-ink hover:bg-spa-sand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary md:hidden"
                    >
                        <svg
                            className="h-5 w-5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="1.75"
                            aria-hidden="true"
                        >
                            {mobileMenuOpen ? (
                                <path d="M6 6l12 12M18 6L6 18" strokeLinecap="round" />
                            ) : (
                                <path d="M4 7h16M4 12h16M4 17h16" strokeLinecap="round" />
                            )}
                        </svg>
                    </button>
                </div>

                {mobileMenuOpen && (
                    <nav
                        aria-label="Điều hướng di động"
                        className="border-t border-spa-border bg-spa-surface px-4 py-3 md:hidden"
                    >
                        <div className="flex flex-col gap-1">
                            <Link
                                href="/"
                                onClick={() => setMobileMenuOpen(false)}
                                className="min-h-[44px] rounded-lg px-3 py-2.5 text-sm font-medium text-spa-ink hover:bg-spa-sand"
                            >
                                Trang chủ
                            </Link>
                            <a
                                href="#dich-vu"
                                onClick={() => setMobileMenuOpen(false)}
                                className="min-h-[44px] rounded-lg px-3 py-2.5 text-sm font-medium text-spa-ink hover:bg-spa-sand"
                            >
                                Dịch vụ
                            </a>
                            <Link
                                href="/admin"
                                onClick={() => setMobileMenuOpen(false)}
                                className="min-h-[44px] rounded-lg px-3 py-2.5 text-sm font-medium text-spa-primary hover:bg-spa-sand"
                            >
                                Khu quản trị
                            </Link>
                        </div>
                    </nav>
                )}
            </header>

            {(flash?.success || flash?.error) && (
                <div className="mx-auto w-full max-w-6xl px-4 pt-4 sm:px-6 lg:px-8">
                    {flash.success && (
                        <div
                            role="status"
                            className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900"
                        >
                            {flash.success}
                        </div>
                    )}
                    {flash.error && (
                        <div
                            role="alert"
                            className="mt-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-900"
                        >
                            {flash.error}
                        </div>
                    )}
                </div>
            )}

            <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6 lg:px-8">
                {children}
            </main>

            <footer className="border-t border-spa-border bg-spa-sand/70">
                <div className="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-sm text-spa-muted sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                    <p>© 2026 {business?.name ?? 'Mộc Yên Spa'}. Hệ thống đặt lịch trực tuyến.</p>
                    <p>Múi giờ hiển thị: {business?.timezone ?? 'Asia/Ho_Chi_Minh'}</p>
                </div>
            </footer>
        </div>
    );
}
