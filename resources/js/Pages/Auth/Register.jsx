import { Head, Link, useForm } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';

export default function Register() {
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
        marketing_opt_in: false,
    });

    const submit = (e) => {
        e.preventDefault();
        if (form.processing) return;
        form.post('/register', {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    };

    const inputStyle = (hasError) => ({
        borderColor: hasError ? '#dc2626' : 'var(--border)',
        background: 'var(--surface)',
        color: 'var(--text)',
    });

    return (
        <PublicLayout>
            <Head title="Đăng ký tài khoản" />
            <div className="mx-auto w-full max-w-md px-4 py-10 sm:py-14">
                <div className="theme-card p-6 sm:p-7 space-y-5">
                    <div>
                        <h1 className="theme-heading text-xl font-bold">Đăng ký thành viên</h1>
                        <p className="mt-1 text-xs" style={{ color: 'var(--muted)' }}>
                            Tạo tài khoản để quản lý lịch hẹn và tích điểm thành viên tại Mộc Nhiên Spa.
                        </p>
                    </div>

                    <form onSubmit={submit} noValidate className="space-y-3.5">
                        <div>
                            <label htmlFor="reg_name" className="block text-xs font-semibold mb-1">
                                Họ và tên *
                            </label>
                            <input
                                id="reg_name"
                                type="text"
                                autoComplete="name"
                                aria-invalid={Boolean(form.errors.name)}
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={inputStyle(form.errors.name)}
                                placeholder="Nguyễn Minh Anh"
                            />
                            {form.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">{form.errors.name}</p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="reg_phone" className="block text-xs font-semibold mb-1">
                                Số điện thoại *
                            </label>
                            <input
                                id="reg_phone"
                                type="tel"
                                inputMode="tel"
                                autoComplete="tel"
                                aria-invalid={Boolean(form.errors.phone)}
                                value={form.data.phone}
                                onChange={(e) => form.setData('phone', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={inputStyle(form.errors.phone)}
                                placeholder="0901234567"
                            />
                            {form.errors.phone && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">{form.errors.phone}</p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="reg_email" className="block text-xs font-semibold mb-1">
                                Email *
                            </label>
                            <input
                                id="reg_email"
                                type="email"
                                autoComplete="email"
                                aria-invalid={Boolean(form.errors.email)}
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={inputStyle(form.errors.email)}
                                placeholder="ten@domain.com"
                            />
                            {form.errors.email && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">{form.errors.email}</p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="reg_password" className="block text-xs font-semibold mb-1">
                                Mật khẩu *
                            </label>
                            <input
                                id="reg_password"
                                type="password"
                                autoComplete="new-password"
                                aria-invalid={Boolean(form.errors.password)}
                                value={form.data.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={inputStyle(form.errors.password)}
                                placeholder="Ít nhất 8 ký tự"
                            />
                            {form.errors.password && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">{form.errors.password}</p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="reg_password_confirmation" className="block text-xs font-semibold mb-1">
                                Xác nhận mật khẩu *
                            </label>
                            <input
                                id="reg_password_confirmation"
                                type="password"
                                autoComplete="new-password"
                                value={form.data.password_confirmation}
                                onChange={(e) => form.setData('password_confirmation', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={inputStyle(false)}
                            />
                        </div>

                        <label className="flex items-start gap-2.5 pt-1 text-xs leading-relaxed cursor-pointer" style={{ color: 'var(--muted)' }}>
                            <input
                                id="reg_marketing_opt_in"
                                type="checkbox"
                                checked={Boolean(form.data.marketing_opt_in)}
                                onChange={(e) => form.setData('marketing_opt_in', e.target.checked)}
                                className="mt-0.5 h-4 w-4 rounded border-spa-border accent-spa-primary"
                            />
                            <span>Nhận thông tin ưu đãi &amp; khuyến mãi từ Mộc Nhiên Spa (có thể hủy bất cứ lúc nào).</span>
                        </label>

                        <button
                            type="submit"
                            disabled={form.processing}
                            className="theme-btn-primary focus-ring w-full py-2.5 px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            {form.processing ? 'Đang tạo tài khoản...' : 'Đăng ký'}
                        </button>
                    </form>

                    <div className="flex items-center justify-between pt-2 text-xs" style={{ color: 'var(--muted)' }}>
                        <Link href="/login" className="font-medium hover:underline">
                            Đã có tài khoản? Đăng nhập
                        </Link>
                        <Link href="/" className="hover:underline">
                            ← Đặt lịch ngay
                        </Link>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
