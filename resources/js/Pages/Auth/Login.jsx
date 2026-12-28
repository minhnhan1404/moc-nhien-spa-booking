import { Head, Link, useForm } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';

export default function Login() {
    const form = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (e) => {
        e.preventDefault();
        if (form.processing) return;
        form.post('/login', {
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <PublicLayout>
            <Head title="Đăng nhập quản trị" />
            <div className="mx-auto w-full max-w-md px-4 py-12 sm:py-16">
                <div className="theme-card p-6 sm:p-7 space-y-5">
                    <div>
                        <h1 className="theme-heading text-xl font-bold">Đăng nhập quản trị</h1>
                        <p className="mt-1 text-xs" style={{ color: 'var(--muted)' }}>
                            Dành cho chủ cửa hàng (<code>owner</code>) và nhân viên (<code>staff</code>).
                        </p>
                    </div>

                    <form onSubmit={submit} noValidate className="space-y-4">
                        <div>
                            <label htmlFor="login_email" className="block text-xs font-semibold mb-1">
                                Email
                            </label>
                            <input
                                id="login_email"
                                type="email"
                                autoComplete="email"
                                aria-invalid={Boolean(form.errors.email)}
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={{
                                    borderColor: form.errors.email ? '#dc2626' : 'var(--border)',
                                    background: 'var(--surface)',
                                    color: 'var(--text)',
                                }}
                                placeholder="admin@mocnhienspa.test"
                            />
                            {form.errors.email && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">
                                    {form.errors.email}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="login_password" className="block text-xs font-semibold mb-1">
                                Mật khẩu
                            </label>
                            <input
                                id="login_password"
                                type="password"
                                autoComplete="current-password"
                                aria-invalid={Boolean(form.errors.password)}
                                value={form.data.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                                className="w-full rounded-lg border px-3 py-2 text-sm focus-ring"
                                style={{
                                    borderColor: form.errors.password ? '#dc2626' : 'var(--border)',
                                    background: 'var(--surface)',
                                    color: 'var(--text)',
                                }}
                            />
                            {form.errors.password && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-700">
                                    {form.errors.password}
                                </p>
                            )}
                        </div>

                        <label className="flex items-center gap-2 text-xs" style={{ color: 'var(--muted)' }}>
                            <input
                                type="checkbox"
                                checked={form.data.remember}
                                onChange={(e) => form.setData('remember', e.target.checked)}
                            />
                            Ghi nhớ đăng nhập
                        </label>

                        <button
                            type="submit"
                            disabled={form.processing}
                            className="theme-btn-primary focus-ring w-full py-2.5 px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            {form.processing ? 'Đang đăng nhập...' : 'Đăng nhập'}
                        </button>
                    </form>

                    <div className="pt-2 text-center">
                        <Link href="/" className="text-xs font-medium hover:underline" style={{ color: 'var(--muted)' }}>
                            ← Về trang đặt lịch
                        </Link>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
