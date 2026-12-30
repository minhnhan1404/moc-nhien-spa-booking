import { Head, Link, useForm, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import Badge from '@/Components/UI/Badge';

export default function Profile({ profile, stats, loyaltyLogs = [], availableVouchers = [] }) {
    const { flash } = usePage().props;

    const infoForm = useForm({
        name: profile.name ?? '',
        phone: profile.phone ?? '',
        email: profile.email ?? '',
        marketing_opt_in: Boolean(profile.marketing_opt_in),
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submitInfo = (e) => {
        e.preventDefault();
        if (infoForm.processing) return;
        infoForm.put('/profile', { preserveScroll: true });
    };

    const submitPassword = (e) => {
        e.preventDefault();
        if (passwordForm.processing) return;
        passwordForm.put('/profile/password', {
            preserveScroll: true,
            onSuccess: () => passwordForm.reset(),
            onError: () => passwordForm.reset('password', 'password_confirmation'),
        });
    };

    const progressPercent = profile.next_tier_threshold
        ? Math.min(
              100,
              Math.max(
                  0,
                  Math.round(
                      ((profile.loyalty_points - profile.current_threshold) /
                          Math.max(1, profile.next_tier_threshold - profile.current_threshold)) *
                          100
                  )
              )
          )
        : 100;

    const inputStyle = (hasError) => ({
        borderColor: hasError ? '#dc2626' : 'var(--border)',
        background: 'var(--surface)',
        color: 'var(--text)',
    });

    return (
        <PublicLayout>
            <Head title="Hồ sơ cá nhân" />
            <div className="mx-auto w-full max-w-3xl px-4 sm:px-6 py-8 space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="theme-heading text-xl sm:text-2xl font-bold">Hồ sơ thành viên</h1>
                        <p className="text-xs mt-0.5" style={{ color: 'var(--muted)' }}>
                            Quản lý thông tin liên hệ và xem hạng thành viên của bạn.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Link href="/my-bookings" className="theme-btn-outline focus-ring px-3 py-1.5 text-xs font-semibold">
                            Lịch hẹn của tôi
                        </Link>
                        <Link href="/" className="theme-btn-primary focus-ring px-3 py-1.5 text-xs font-semibold">
                            Đặt lịch mới
                        </Link>
                    </div>
                </div>

                {flash?.success && (
                    <div role="status" className="rounded-lg p-3.5 text-sm font-medium badge-confirmed">
                        {flash.success}
                    </div>
                )}

                <section className="theme-card p-5 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5">
                            <span className="text-sm font-semibold">Hạng hiện tại:</span>
                            <Badge tone="success">{profile.membership_tier_label}</Badge>
                        </div>
                        <div className="text-sm font-bold tabular-nums" style={{ color: 'var(--accent)' }}>
                            {profile.loyalty_points} điểm
                        </div>
                    </div>

                    <div>
                        <div className="h-2.5 w-full overflow-hidden rounded-full" style={{ background: 'var(--elevated)' }}>
                            <div
                                className="h-full rounded-full transition-all"
                                style={{ width: `${progressPercent}%`, background: 'var(--primary)' }}
                            />
                        </div>
                        <p className="mt-1.5 text-xs" style={{ color: 'var(--muted)' }}>
                            {profile.next_tier_threshold
                                ? `Còn ${Math.max(0, profile.next_tier_threshold - profile.loyalty_points)} điểm nữa để lên hạng ${profile.next_tier_label}.`
                                : 'Bạn đã đạt hạng thành viên cao nhất (VIP).'}
                        </p>
                    </div>

                    <div className="grid grid-cols-2 gap-3 pt-1">
                        <div className="rounded-lg p-3" style={{ background: 'var(--elevated)' }}>
                            <div className="text-xs" style={{ color: 'var(--muted)' }}>Tổng đơn đã đặt</div>
                            <div className="mt-1 text-lg font-bold tabular-nums">{stats?.total_bookings ?? 0}</div>
                        </div>
                        <div className="rounded-lg p-3" style={{ background: 'var(--elevated)' }}>
                            <div className="text-xs" style={{ color: 'var(--muted)' }}>Lịch sắp tới</div>
                            <div className="mt-1 text-lg font-bold tabular-nums">{stats?.upcoming_bookings ?? 0}</div>
                        </div>
                    </div>
                </section>

                <section className="theme-card p-5 space-y-4">
                    <h2 className="theme-heading text-base font-bold border-b pb-2" style={{ borderColor: 'var(--border)' }}>
                        Thông tin liên hệ
                    </h2>
                    <form onSubmit={submitInfo} noValidate className="space-y-3.5">
                        <div>
                            <label htmlFor="profile_name" className="block text-xs font-semibold mb-1">Họ và tên *</label>
                            <input
                                id="profile_name"
                                type="text"
                                aria-invalid={Boolean(infoForm.errors.name)}
                                value={infoForm.data.name}
                                onChange={(e) => infoForm.setData('name', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={inputStyle(infoForm.errors.name)}
                            />
                            {infoForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">{infoForm.errors.name}</p>
                            )}
                        </div>

                        <div className="grid sm:grid-cols-2 gap-3.5">
                            <div>
                                <label htmlFor="profile_phone" className="block text-xs font-semibold mb-1">Số điện thoại *</label>
                                <input
                                    id="profile_phone"
                                    type="tel"
                                    inputMode="tel"
                                    aria-invalid={Boolean(infoForm.errors.phone)}
                                    value={infoForm.data.phone}
                                    onChange={(e) => infoForm.setData('phone', e.target.value)}
                                    className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                    style={inputStyle(infoForm.errors.phone)}
                                />
                                {infoForm.errors.phone && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-700">{infoForm.errors.phone}</p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="profile_email" className="block text-xs font-semibold mb-1">Email *</label>
                                <input
                                    id="profile_email"
                                    type="email"
                                    aria-invalid={Boolean(infoForm.errors.email)}
                                    value={infoForm.data.email}
                                    onChange={(e) => infoForm.setData('email', e.target.value)}
                                    className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                    style={inputStyle(infoForm.errors.email)}
                                />
                                {infoForm.errors.email && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-700">{infoForm.errors.email}</p>
                                )}
                            </div>
                        </div>

                        <label className="flex items-start gap-2.5 text-xs leading-relaxed cursor-pointer" style={{ color: 'var(--muted)' }}>
                            <input
                                id="profile_marketing_opt_in"
                                type="checkbox"
                                checked={Boolean(infoForm.data.marketing_opt_in)}
                                onChange={(e) => infoForm.setData('marketing_opt_in', e.target.checked)}
                                className="mt-0.5 h-4 w-4 rounded border-spa-border accent-spa-primary"
                            />
                            <span>Nhận email khuyến mãi &amp; ưu đãi thành viên từ Mộc Nhiên Spa.</span>
                        </label>

                        <button
                            type="submit"
                            disabled={infoForm.processing}
                            className="theme-btn-primary focus-ring px-4 py-2 text-sm font-semibold disabled:opacity-60"
                        >
                            {infoForm.processing ? 'Đang lưu...' : 'Lưu thay đổi'}
                        </button>
                    </form>
                </section>

                <section className="theme-card p-5 space-y-4">
                    <h2 className="theme-heading text-base font-bold border-b pb-2" style={{ borderColor: 'var(--border)' }}>
                        Đổi mật khẩu
                    </h2>
                    <form onSubmit={submitPassword} noValidate className="space-y-3.5">
                        <div>
                            <label htmlFor="current_password" className="block text-xs font-semibold mb-1">
                                Mật khẩu hiện tại *
                            </label>
                            <input
                                id="current_password"
                                type="password"
                                autoComplete="current-password"
                                aria-invalid={Boolean(passwordForm.errors.current_password)}
                                value={passwordForm.data.current_password}
                                onChange={(e) => passwordForm.setData('current_password', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={inputStyle(passwordForm.errors.current_password)}
                            />
                            {passwordForm.errors.current_password && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">
                                    {passwordForm.errors.current_password}
                                </p>
                            )}
                        </div>

                        <div className="grid sm:grid-cols-2 gap-3.5">
                            <div>
                                <label htmlFor="new_password" className="block text-xs font-semibold mb-1">
                                    Mật khẩu mới *
                                </label>
                                <input
                                    id="new_password"
                                    type="password"
                                    autoComplete="new-password"
                                    aria-invalid={Boolean(passwordForm.errors.password)}
                                    value={passwordForm.data.password}
                                    onChange={(e) => passwordForm.setData('password', e.target.value)}
                                    className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                    style={inputStyle(passwordForm.errors.password)}
                                />
                                {passwordForm.errors.password && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-700">
                                        {passwordForm.errors.password}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="new_password_confirmation" className="block text-xs font-semibold mb-1">
                                    Xác nhận mật khẩu mới *
                                </label>
                                <input
                                    id="new_password_confirmation"
                                    type="password"
                                    autoComplete="new-password"
                                    value={passwordForm.data.password_confirmation}
                                    onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                                    className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                    style={inputStyle(false)}
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={passwordForm.processing}
                            className="theme-btn-outline focus-ring px-4 py-2 text-sm font-semibold disabled:opacity-60"
                        >
                            {passwordForm.processing ? 'Đang cập nhật...' : 'Cập nhật mật khẩu'}
                        </button>
                    </form>
                </section>

                <section className="theme-card p-5 space-y-3">
                    <h2 className="theme-heading text-base font-bold border-b pb-2" style={{ borderColor: 'var(--border)' }}>
                        Ưu đãi dành cho hạng {profile.membership_tier_label}
                    </h2>
                    {availableVouchers.length > 0 ? (
                        <ul className="space-y-2.5 text-sm">
                            {availableVouchers.map((v) => (
                                <li
                                    key={v.code}
                                    className="rounded-lg p-3 flex flex-wrap items-center justify-between gap-2"
                                    style={{ background: 'var(--elevated)' }}
                                >
                                    <div className="min-w-0">
                                        <div className="font-semibold">{v.name}</div>
                                        {v.description && (
                                            <p className="text-xs mt-0.5" style={{ color: 'var(--muted)' }}>{v.description}</p>
                                        )}
                                    </div>
                                    <span
                                        className="rounded-md px-2.5 py-1 text-xs font-mono font-bold shrink-0"
                                        style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}
                                    >
                                        {v.code}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-xs" style={{ color: 'var(--muted)' }}>
                            Hiện chưa có mã ưu đãi nào khả dụng cho hạng của bạn.
                        </p>
                    )}
                </section>

                <section className="theme-card p-5 space-y-3">
                    <h2 className="theme-heading text-base font-bold border-b pb-2" style={{ borderColor: 'var(--border)' }}>
                        Lịch sử tích điểm gần đây
                    </h2>
                    {loyaltyLogs.length > 0 ? (
                        <ul className="divide-y text-sm" style={{ borderColor: 'var(--border)' }}>
                            {loyaltyLogs.map((log) => (
                                <li key={log.id} className="py-2.5 flex items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="font-medium truncate">{log.note || log.event_type}</div>
                                        <div className="text-xs" style={{ color: 'var(--muted)' }}>{log.created_at_local}</div>
                                    </div>
                                    <div className="text-right shrink-0 tabular-nums">
                                        <div
                                            className="font-bold"
                                            style={{ color: log.points_delta >= 0 ? 'var(--primary)' : '#dc2626' }}
                                        >
                                            {log.points_delta >= 0 ? `+${log.points_delta}` : log.points_delta} điểm
                                        </div>
                                        <div className="text-[11px]" style={{ color: 'var(--muted)' }}>
                                            Số dư: {log.balance_after}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-xs" style={{ color: 'var(--muted)' }}>
                            Chưa có giao dịch tích điểm nào. Hoàn tất lịch hẹn để nhận 1 điểm / 10.000đ.
                        </p>
                    )}
                </section>
            </div>
        </PublicLayout>
    );
}
