import { useEffect, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';

export default function VerifyEmail({ email, retryAfter = 0 }) {
    const { flash, errors: pageErrors } = usePage().props;
    const [cooldown, setCooldown] = useState(Number(retryAfter) || 0);
    const [resending, setResending] = useState(false);

    const form = useForm({ code: '' });

    useEffect(() => {
        if (typeof flash?.retry_after === 'number') {
            setCooldown(Math.max(0, flash.retry_after));
        }
    }, [flash?.retry_after]);

    useEffect(() => {
        if (cooldown <= 0) return undefined;
        const timer = window.setInterval(() => {
            setCooldown((prev) => (prev > 1 ? prev - 1 : 0));
        }, 1000);
        return () => window.clearInterval(timer);
    }, [cooldown > 0]);

    const handleChange = (e) => {
        const cleaned = e.target.value.toUpperCase().replace(/\s+/g, '').slice(0, 6);
        form.setData('code', cleaned);
    };

    const submit = (e) => {
        e.preventDefault();
        if (form.processing) return;
        form.post('/verify-email', {
            preserveScroll: true,
        });
    };

    const handleResend = () => {
        if (resending || cooldown > 0) return;
        setResending(true);
        router.post(
            '/verify-email/resend',
            {},
            {
                preserveScroll: true,
                onFinish: () => setResending(false),
            }
        );
    };

    return (
        <PublicLayout>
            <Head title="Xác thực email" />
            <div className="mx-auto w-full max-w-md px-4 py-12 sm:py-16">
                <div className="theme-card p-6 sm:p-7 space-y-5">
                    <div>
                        <h1 className="theme-heading text-xl font-bold">Xác thực địa chỉ email</h1>
                        <p className="mt-1.5 text-xs leading-relaxed" style={{ color: 'var(--muted)' }}>
                            Chúng tôi đã gửi mã xác nhận gồm 6 ký tự tới{' '}
                            <strong style={{ color: 'var(--text)' }}>{email}</strong>. Mã có hiệu lực trong 10 phút.
                        </p>
                    </div>

                    {flash?.success && (
                        <div role="status" className="rounded-lg p-3 text-xs font-medium badge-confirmed">
                            {flash.success}
                        </div>
                    )}

                    {pageErrors?.resend && (
                        <div role="alert" className="rounded-lg p-3 text-xs font-medium badge-cancelled">
                            {pageErrors.resend}
                        </div>
                    )}

                    <form onSubmit={submit} noValidate className="space-y-4">
                        <div>
                            <label htmlFor="otp_code" className="block text-xs font-semibold mb-1.5">
                                Mã xác nhận (6 ký tự chữ &amp; số)
                            </label>
                            <input
                                id="otp_code"
                                type="text"
                                inputMode="text"
                                autoComplete="one-time-code"
                                maxLength={6}
                                aria-invalid={Boolean(form.errors.code)}
                                aria-describedby={form.errors.code ? 'otp_code_error' : undefined}
                                value={form.data.code}
                                onChange={handleChange}
                                placeholder="ABCDEF"
                                className="w-full rounded-lg border px-4 py-3 text-center font-mono text-2xl font-bold tracking-[0.4em] focus-ring"
                                style={{
                                    borderColor: form.errors.code ? '#dc2626' : 'var(--border)',
                                    background: 'var(--surface)',
                                    color: 'var(--text)',
                                }}
                            />
                            {form.errors.code && (
                                <p id="otp_code_error" role="alert" className="mt-1.5 text-xs font-medium text-red-700">
                                    {form.errors.code}
                                </p>
                            )}
                        </div>

                        <button
                            type="submit"
                            disabled={form.processing}
                            className="theme-btn-primary focus-ring w-full py-2.5 px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            {form.processing ? 'Đang xác nhận...' : 'Xác nhận email'}
                        </button>
                    </form>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-xs" style={{ borderColor: 'var(--border)' }}>
                        <button
                            type="button"
                            disabled={resending || cooldown > 0}
                            onClick={handleResend}
                            className="font-semibold focus-ring disabled:opacity-50"
                            style={{ color: 'var(--primary)' }}
                        >
                            {cooldown > 0
                                ? `Gửi lại mã sau ${cooldown}s`
                                : resending
                                  ? 'Đang gửi lại...'
                                  : 'Gửi lại mã xác nhận'}
                        </button>

                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            className="font-medium hover:underline"
                            style={{ color: 'var(--muted)' }}
                        >
                            Đăng xuất
                        </Link>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
