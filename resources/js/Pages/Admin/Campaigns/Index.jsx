import { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

const STATUS_BADGES = {
    draft: { label: 'Nháp', className: 'bg-spa-sand text-spa-ink border-spa-border' },
    queued: { label: 'Đang gửi', className: 'bg-amber-50 text-amber-800 border-amber-200' },
    sent: { label: 'Đã gửi', className: 'bg-emerald-50 text-emerald-800 border-emerald-200' },
};

export default function CampaignsIndex({ campaigns, activeVouchers = [], canManage = false, tierOptions = [] }) {
    const { errors: pageErrors } = usePage().props;
    const [showCreate, setShowCreate] = useState(false);
    const [confirmSend, setConfirmSend] = useState(null);
    const [sending, setSending] = useState(false);
    const [previewCount, setPreviewCount] = useState(null);
    const [previewLoading, setPreviewLoading] = useState(false);

    const form = useForm({
        title: '',
        subject: '',
        body: '',
        voucher_id: '',
        inactive_days: 14,
        min_tier: '',
    });

    useEffect(() => {
        if (!showCreate && !confirmSend) {
            return undefined;
        }
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setShowCreate(false);
                setConfirmSend(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [showCreate, confirmSend]);

    const handlePreviewCount = async () => {
        setPreviewLoading(true);
        try {
            const params = new URLSearchParams({
                inactive_days: String(form.data.inactive_days ?? 14),
                min_tier: form.data.min_tier || '',
            });
            const res = await fetch(`/admin/campaigns/preview-count?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) {
                const data = await res.json();
                setPreviewCount(data.count);
            }
        } finally {
            setPreviewLoading(false);
        }
    };

    const submitCreate = (e) => {
        e.preventDefault();
        if (form.processing) return;
        form.post('/admin/campaigns', {
            preserveScroll: true,
            onSuccess: () => {
                setShowCreate(false);
                setPreviewCount(null);
                form.reset();
            },
        });
    };

    const submitSend = () => {
        if (!confirmSend || sending) return;
        setSending(true);
        router.post(
            `/admin/campaigns/${confirmSend.id}/send`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setSending(false);
                    setConfirmSend(null);
                },
            }
        );
    };

    return (
        <AdminLayout title="Email khuyến mãi">
            <Head title="Quản lý chiến dịch khuyến mãi" />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-spa-muted">
                        Chỉ gửi tới khách hàng đã xác thực email và chủ động đồng ý nhận tin ưu đãi.
                    </p>
                    {canManage && (
                        <button
                            type="button"
                            onClick={() => {
                                setPreviewCount(null);
                                setShowCreate(true);
                            }}
                            className="inline-flex min-h-[40px] items-center rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                        >
                            + Tạo chiến dịch
                        </button>
                    )}
                </div>

                {pageErrors?.campaign && (
                    <div role="alert" className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-900">
                        {pageErrors.campaign}
                    </div>
                )}

                <div className="overflow-x-auto rounded-xl border border-spa-border bg-spa-surface">
                    <table className="min-w-full divide-y divide-spa-border text-sm">
                        <thead className="bg-spa-sand/60 text-left text-xs font-semibold uppercase tracking-wide text-spa-muted">
                            <tr>
                                <th className="px-4 py-3">Chiến dịch</th>
                                <th className="px-4 py-3">Đối tượng</th>
                                <th className="px-4 py-3">Voucher</th>
                                <th className="px-4 py-3">Trạng thái</th>
                                <th className="px-4 py-3 text-right">Kết quả</th>
                                {canManage && <th className="px-4 py-3 text-right">Thao tác</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-spa-border">
                            {campaigns.data.length === 0 ? (
                                <tr>
                                    <td colSpan={canManage ? 6 : 5} className="px-4 py-8 text-center text-spa-muted">
                                        Chưa có chiến dịch khuyến mãi nào.
                                    </td>
                                </tr>
                            ) : (
                                campaigns.data.map((item) => {
                                    const badge = STATUS_BADGES[item.status] || STATUS_BADGES.draft;
                                    return (
                                        <tr key={item.id} className="align-top">
                                            <td className="px-4 py-3">
                                                <div className="font-semibold text-spa-ink">{item.title}</div>
                                                <div className="text-xs text-spa-muted mt-0.5">{item.subject}</div>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-spa-ink whitespace-nowrap">
                                                <div>{item.inactive_days > 0 ? `Vắng ≥ ${item.inactive_days} ngày` : 'Tất cả khách opt-in'}</div>
                                                <div className="text-spa-muted">{item.min_tier_label ? `Hạng ≥ ${item.min_tier_label}` : 'Mọi hạng'}</div>
                                            </td>
                                            <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                {item.voucher_code ? (
                                                    <span className="rounded bg-spa-sand px-2 py-0.5 font-mono font-semibold text-spa-primary">
                                                        {item.voucher_code}
                                                    </span>
                                                ) : (
                                                    <span className="text-spa-muted">—</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <span className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ${badge.className}`}>
                                                    {badge.label}
                                                </span>
                                                {item.sent_at_display && (
                                                    <div className="mt-1 text-[11px] text-spa-muted">{item.sent_at_display}</div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right text-xs tabular-nums whitespace-nowrap">
                                                <div className="font-semibold text-spa-ink">{item.total_recipients} người nhận</div>
                                                <div className="text-spa-muted">
                                                    Gửi: {item.sent_count} · Bỏ qua: {item.skipped_count} · Lỗi: {item.failed_count}
                                                </div>
                                            </td>
                                            {canManage && (
                                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                                    {item.status === 'draft' ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => setConfirmSend(item)}
                                                            className="inline-flex min-h-[34px] items-center rounded-lg border border-spa-primary px-3 py-1.5 text-xs font-semibold text-spa-primary hover:bg-spa-primary hover:text-white transition-colors"
                                                        >
                                                            Gửi ngay
                                                        </button>
                                                    ) : (
                                                        <span className="text-xs text-spa-muted">—</span>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {showCreate && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label="Tạo chiến dịch khuyến mãi">
                    <div className="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-spa-border bg-spa-surface p-5 sm:p-6 shadow-xl">
                        <h2 className="font-serif text-lg font-bold text-spa-ink">Tạo chiến dịch khuyến mãi</h2>
                        <form onSubmit={submitCreate} noValidate className="mt-4 space-y-3.5">
                            <div>
                                <label htmlFor="camp_title" className="block text-xs font-semibold mb-1">Tên chiến dịch *</label>
                                <input
                                    id="camp_title"
                                    type="text"
                                    aria-invalid={Boolean(form.errors.title)}
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border px-3 py-2 text-sm"
                                    placeholder="Ưu đãi khách quay lại tháng 1"
                                />
                                {form.errors.title && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.title}</p>}
                            </div>

                            <div>
                                <label htmlFor="camp_subject" className="block text-xs font-semibold mb-1">Tiêu đề email *</label>
                                <input
                                    id="camp_subject"
                                    type="text"
                                    aria-invalid={Boolean(form.errors.subject)}
                                    value={form.data.subject}
                                    onChange={(e) => form.setData('subject', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border px-3 py-2 text-sm"
                                    placeholder="[Mộc Nhiên Spa] Quà tặng đặc biệt dành riêng cho bạn"
                                />
                                {form.errors.subject && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.subject}</p>}
                            </div>

                            <div>
                                <label htmlFor="camp_body" className="block text-xs font-semibold mb-1">Nội dung email *</label>
                                <textarea
                                    id="camp_body"
                                    rows={4}
                                    aria-invalid={Boolean(form.errors.body)}
                                    value={form.data.body}
                                    onChange={(e) => form.setData('body', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border px-3 py-2 text-sm"
                                    placeholder="Nhập nội dung văn bản thuần (tự động xuống dòng an toàn)..."
                                />
                                {form.errors.body && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.body}</p>}
                            </div>

                            <div className="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label htmlFor="camp_inactive" className="block text-xs font-semibold mb-1">Vắng mặt tối thiểu (ngày)</label>
                                    <input
                                        id="camp_inactive"
                                        type="number"
                                        min="0"
                                        max="365"
                                        value={form.data.inactive_days}
                                        onChange={(e) => {
                                            setPreviewCount(null);
                                            form.setData('inactive_days', e.target.value);
                                        }}
                                        className="w-full rounded-lg border border-spa-border px-3 py-2 text-sm"
                                    />
                                    <p className="mt-0.5 text-[11px] text-spa-muted">0 = gửi tất cả khách opt-in.</p>
                                </div>

                                <div>
                                    <label htmlFor="camp_tier" className="block text-xs font-semibold mb-1">Hạng tối thiểu</label>
                                    <select
                                        id="camp_tier"
                                        value={form.data.min_tier}
                                        onChange={(e) => {
                                            setPreviewCount(null);
                                            form.setData('min_tier', e.target.value);
                                        }}
                                        className="w-full rounded-lg border border-spa-border px-3 py-2 text-sm"
                                    >
                                        <option value="">Mọi hạng</option>
                                        {tierOptions.map((t) => (
                                            <option key={t.value} value={t.value}>{t.label}</option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label htmlFor="camp_voucher" className="block text-xs font-semibold mb-1">Voucher đính kèm (tùy chọn)</label>
                                <select
                                    id="camp_voucher"
                                    value={form.data.voucher_id}
                                    onChange={(e) => form.setData('voucher_id', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border px-3 py-2 text-sm"
                                >
                                    <option value="">Không đính kèm</option>
                                    {activeVouchers.map((v) => (
                                        <option key={v.id} value={v.id}>{v.code} — {v.name}</option>
                                    ))}
                                </select>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-spa-sand/60 px-3 py-2 text-xs">
                                <button
                                    type="button"
                                    disabled={previewLoading}
                                    onClick={handlePreviewCount}
                                    className="font-semibold text-spa-primary hover:underline disabled:opacity-60"
                                >
                                    {previewLoading ? 'Đang tính...' : 'Xem trước số người nhận'}
                                </button>
                                {previewCount !== null && (
                                    <span className="font-bold text-spa-ink tabular-nums">{previewCount} khách hàng</span>
                                )}
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    onClick={() => setShowCreate(false)}
                                    className="rounded-lg border border-spa-border px-4 py-2 text-sm font-medium text-spa-ink hover:bg-spa-sand"
                                >
                                    Hủy
                                </button>
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                                >
                                    {form.processing ? 'Đang lưu...' : 'Lưu nháp'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {confirmSend && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label="Xác nhận gửi chiến dịch">
                    <div className="w-full max-w-md rounded-2xl border border-spa-border bg-spa-surface p-6 shadow-xl space-y-4">
                        <h2 className="font-serif text-lg font-bold text-spa-ink">Xác nhận gửi chiến dịch?</h2>
                        <p className="text-sm text-spa-muted">
                            Chiến dịch <strong className="text-spa-ink">{confirmSend.title}</strong> sẽ được đưa vào hàng đợi gửi email ngay. Mỗi chiến dịch chỉ gửi một lần duy nhất.
                        </p>
                        <div className="flex justify-end gap-2">
                            <button
                                type="button"
                                disabled={sending}
                                onClick={() => setConfirmSend(null)}
                                className="rounded-lg border border-spa-border px-4 py-2 text-sm font-medium text-spa-ink hover:bg-spa-sand disabled:opacity-60"
                            >
                                Đóng
                            </button>
                            <button
                                type="button"
                                disabled={sending}
                                onClick={submitSend}
                                className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                            >
                                {sending ? 'Đang xếp hàng...' : 'Xác nhận gửi'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
