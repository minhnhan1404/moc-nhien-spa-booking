import { Link, usePage } from '@inertiajs/react';
import BrandLogo from '@/Components/UI/BrandLogo';

export default function PublicLayout({ children, onOpenLookup }) {
    const { business, auth } = usePage().props;
    const user = auth?.user;
    const isAdmin = user?.role === 'owner' || user?.role === 'staff';
    const businessName = business?.name ?? 'Mộc Nhiên Spa';
    const timezone = business?.timezone ?? 'Asia/Ho_Chi_Minh';

    return (
        <div data-theme="spa" className="preview-canvas min-h-screen flex flex-col">
            <header style={{ background: 'rgba(36, 66, 51, 0.96)', borderBottom: '1px solid rgba(255, 255, 255, 0.12)' }} className="sticky top-0 z-30 backdrop-blur">
                <div className="max-w-6xl mx-auto px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
                    <Link href="/" className="flex items-center gap-3 min-w-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white rounded-lg">
                        <span className="h-11 w-11 shrink-0 inline-flex items-center justify-center rounded-full bg-white/10 p-1">
                            <span className="brightness-0 invert block h-full w-full">
                                <BrandLogo decorative />
                            </span>
                        </span>
                        <div className="min-w-0">
                            <div className="theme-heading text-lg sm:text-xl font-bold leading-tight truncate text-white">
                                {businessName}
                            </div>
                            <p className="text-xs truncate text-white/75">
                                Dưỡng Sinh Thảo Mộc &amp; Trị Liệu Phục Hồi
                            </p>
                        </div>
                    </Link>

                    <nav aria-label="Điều hướng khách hàng" className="flex items-center gap-2 flex-wrap">
                        {user ? (
                            <>
                                <span className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium max-w-[180px] truncate bg-white/12 text-white border border-white/15">
                                    <span className="truncate">{user.name}</span>
                                    {user.role === 'customer' && user.membership_tier_label && (
                                        <span className="shrink-0 font-semibold" style={{ color: '#DFB062' }}>
                                            · {user.membership_tier_label}
                                        </span>
                                    )}
                                </span>
                                <Link href="/my-bookings" className="rounded-lg border border-white/25 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20">
                                    Lịch hẹn của tôi
                                </Link>
                                <Link href="/profile" className="rounded-lg border border-white/25 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20">
                                    Hồ sơ
                                </Link>
                                {isAdmin && (
                                    <Link
                                        href="/admin"
                                        className="rounded-lg px-2.5 py-1.5 text-xs font-semibold hover:opacity-90"
                                        style={{ backgroundColor: '#DFB062', color: '#1B3527' }}
                                    >
                                        Quản trị
                                    </Link>
                                )}
                                <Link
                                    href="/logout"
                                    method="post"
                                    as="button"
                                    className="rounded-lg border border-white/20 px-2.5 py-1.5 text-xs font-semibold text-white/85 hover:bg-white/10"
                                >
                                    Đăng xuất
                                </Link>
                            </>
                        ) : (
                            <>
                                {onOpenLookup && (
                                    <button
                                        type="button"
                                        onClick={onOpenLookup}
                                        className="inline-flex items-center gap-1 rounded-lg border border-white/25 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20"
                                    >
                                        Tra cứu
                                    </button>
                                )}
                                <Link href="/login" className="rounded-lg border border-white/25 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20">
                                    Đăng nhập
                                </Link>
                                <Link
                                    href="/register"
                                    className="rounded-lg px-3 py-1.5 text-xs font-semibold hover:opacity-90"
                                    style={{ backgroundColor: '#DFB062', color: '#1B3527' }}
                                >
                                    Đăng ký
                                </Link>
                            </>
                        )}
                    </nav>
                </div>
            </header>

            {user && user.email_verified === false && (
                <div
                    role="status"
                    className="border-b px-4 py-2 text-center text-xs font-medium"
                    style={{ background: 'var(--accent-soft)', borderColor: 'var(--border)', color: 'var(--text)' }}
                >
                    Tài khoản của bạn chưa xác thực email.{' '}
                    <Link href="/verify-email" className="font-semibold underline" style={{ color: 'var(--primary)' }}>
                        Xác thực ngay →
                    </Link>
                </div>
            )}

            <main className="flex-1 flex flex-col">{children}</main>

            <footer className="mt-auto border-t py-4 px-4 text-center" style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--muted)' }}>
                <span className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-medium" style={{ background: 'var(--elevated)', border: '1px solid var(--border)' }}>
                    © {new Date().getFullYear()} {businessName} · {timezone}
                </span>
            </footer>
        </div>
    );
}
