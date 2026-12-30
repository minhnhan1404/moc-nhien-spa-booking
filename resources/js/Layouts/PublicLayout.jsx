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
            <header style={{ background: 'var(--surface)', borderBottom: '1px solid var(--border)' }}>
                <div className="max-w-6xl mx-auto px-4 sm:px-6 py-3.5 flex flex-wrap items-center justify-between gap-3">
                    <Link href="/" className="flex items-center gap-3 min-w-0 focus-ring rounded-lg">
                        <span className="brand-mark inline-flex shrink-0 items-center justify-center rounded-lg">
                            <BrandLogo decorative />
                        </span>
                        <div className="min-w-0">
                            <div className="theme-heading text-lg sm:text-xl font-bold leading-tight truncate">{businessName}</div>
                            <p className="text-xs truncate" style={{ color: 'var(--muted)' }}>
                                Dưỡng Sinh Thảo Mộc &amp; Trị Liệu Phục Hồi
                            </p>
                        </div>
                    </Link>

                    <nav aria-label="Điều hướng khách hàng" className="flex items-center gap-2 flex-wrap">
                        {user ? (
                            <>
                                <span
                                    className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium max-w-[180px] truncate"
                                    style={{ background: 'var(--elevated)', color: 'var(--text)', border: '1px solid var(--border)' }}
                                >
                                    <span className="truncate">{user.name}</span>
                                    {user.role === 'customer' && user.membership_tier_label && (
                                        <span className="shrink-0 font-semibold" style={{ color: 'var(--accent)' }}>
                                            · {user.membership_tier_label}
                                        </span>
                                    )}
                                </span>
                                <Link href="/my-bookings" className="theme-btn-outline focus-ring px-2.5 py-1.5 text-xs font-semibold">
                                    Lịch hẹn của tôi
                                </Link>
                                <Link href="/profile" className="theme-btn-outline focus-ring px-2.5 py-1.5 text-xs font-semibold">
                                    Hồ sơ
                                </Link>
                                {isAdmin && (
                                    <Link href="/admin" className="theme-btn-primary focus-ring px-2.5 py-1.5 text-xs font-semibold">
                                        Quản trị
                                    </Link>
                                )}
                                <Link
                                    href="/logout"
                                    method="post"
                                    as="button"
                                    className="theme-btn-outline focus-ring px-2.5 py-1.5 text-xs font-semibold"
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
                                        className="theme-btn-outline focus-ring inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold"
                                    >
                                        Tra cứu
                                    </button>
                                )}
                                <Link href="/login" className="theme-btn-outline focus-ring px-2.5 py-1.5 text-xs font-semibold">
                                    Đăng nhập
                                </Link>
                                <Link href="/register" className="theme-btn-primary focus-ring px-2.5 py-1.5 text-xs font-semibold">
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

            <footer className="mt-auto border-t py-3 px-4 text-center" style={{ borderColor: 'var(--border)', color: 'var(--muted)' }}>
                <span className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-medium" style={{ background: 'var(--elevated)', border: '1px solid var(--border)' }}>
                    © {new Date().getFullYear()} {businessName} · {timezone}
                </span>
            </footer>
        </div>
    );
}
