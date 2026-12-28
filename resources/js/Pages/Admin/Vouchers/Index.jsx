import { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import Badge from '../../../Components/UI/Badge';
import { formatVND } from '@/data/mockBooking';

const EMPTY_FORM = {
    code: '',
    name: '',
    description: '',
    discount_type: 'fixed',
    discount_value: '',
    max_discount_amount: '',
    min_order_amount: '0',
    usage_limit: '',
    per_user_limit: '1',
    min_tier: '',
    starts_at: '',
    expires_at: '',
};

export default function VouchersIndex({
    vouchers,
    canManage = false,
    timezone = 'Asia/Ho_Chi_Minh',
    tierOptions = [],
}) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editingVoucher, setEditingVoucher] = useState(null);

    const form = useForm(EMPTY_FORM);

    useEffect(() => {
        if (!modalOpen) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && !form.processing) {
                setModalOpen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [modalOpen, form.processing]);

    const openCreate = () => {
        setEditingVoucher(null);
        form.clearErrors();
        form.setData(EMPTY_FORM);
        setModalOpen(true);
    };

    const openEdit = (voucher) => {
        setEditingVoucher(voucher);
        form.clearErrors();
        form.setData({
            code: voucher.code,
            name: voucher.name,
            description: voucher.description ?? '',
            discount_type: voucher.discount_type,
            discount_value: String(voucher.discount_value),
            max_discount_amount: voucher.max_discount_amount ? String(voucher.max_discount_amount) : '',
            min_order_amount: String(voucher.min_order_amount ?? 0),
            usage_limit: voucher.usage_limit ? String(voucher.usage_limit) : '',
            per_user_limit: voucher.per_user_limit ? String(voucher.per_user_limit) : '',
            min_tier: voucher.min_tier ?? '',
            starts_at: voucher.starts_at ?? '',
            expires_at: voucher.expires_at ?? '',
        });
        setModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (form.processing) return;
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                form.reset();
            },
        };
        if (editingVoucher) {
            form.put(`/admin/vouchers/${editingVoucher.id}`, options);
        } else {
            form.post('/admin/vouchers', options);
        }
    };

    const handleToggle = (voucher) => {
        router.patch(`/admin/vouchers/${voucher.id}/toggle`, {}, { preserveScroll: true });
    };

    return (
        <AdminLayout title="Quản lý Voucher">
            <Head title="Quản lý Voucher" />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p className="text-xs text-spa-muted">
                    {canManage
                        ? `Voucher không hỗ trợ xóa cứng để giữ lịch sử đối soát; hãy bật/tắt trạng thái. Múi giờ nhập liệu: ${timezone}.`
                        : 'Chế độ chỉ đọc — chỉ chủ cửa hàng (owner) mới có quyền tạo, sửa hoặc bật/tắt voucher.'}
                </p>
                {canManage && (
                    <button
                        type="button"
                        onClick={openCreate}
                        className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-95"
                    >
                        + Tạo voucher
                    </button>
                )}
            </div>

            <section className="rounded-2xl border border-spa-border bg-spa-surface p-4 sm:p-5">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[760px] border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-b border-spa-border text-xs uppercase tracking-wider text-spa-muted">
                                <th className="py-2.5 pr-3">Mã / Tên</th>
                                <th className="py-2.5 pr-3">Mức giảm</th>
                                <th className="py-2.5 pr-3">Đơn tối thiểu</th>
                                <th className="py-2.5 pr-3">Lượt dùng</th>
                                <th className="py-2.5 pr-3">Hạng tối thiểu</th>
                                <th className="py-2.5 pr-3">Hiệu lực (GMT+7)</th>
                                <th className="py-2.5 pr-3">Trạng thái</th>
                                {canManage && <th className="py-2.5">Thao tác</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {vouchers?.data?.length ? (
                                vouchers.data.map((v) => (
                                    <tr key={v.id} className="border-b border-spa-border/70">
                                        <td className="py-3 pr-3">
                                            <div className="font-mono text-xs font-bold text-spa-primary">{v.code}</div>
                                            <div className="text-xs text-spa-ink">{v.name}</div>
                                        </td>
                                        <td className="py-3 pr-3 text-xs tabular-nums">
                                            {v.discount_type === 'percent' ? (
                                                <>
                                                    <strong>{v.discount_value}%</strong>
                                                    {v.max_discount_amount && (
                                                        <div className="text-spa-muted">Tối đa {formatVND(v.max_discount_amount)}</div>
                                                    )}
                                                </>
                                            ) : (
                                                <strong>{formatVND(v.discount_value)}</strong>
                                            )}
                                        </td>
                                        <td className="py-3 pr-3 text-xs tabular-nums text-spa-ink">
                                            {formatVND(v.min_order_amount)}
                                        </td>
                                        <td className="py-3 pr-3 text-xs tabular-nums text-spa-ink">
                                            {v.used_count} / {v.usage_limit ?? 'Không giới hạn'}
                                            <div className="text-spa-muted">Mỗi khách: {v.per_user_limit ?? '∞'}</div>
                                        </td>
                                        <td className="py-3 pr-3 text-xs">
                                            {v.min_tier_label ?? 'Tất cả (kể cả vãng lai)'}
                                        </td>
                                        <td className="py-3 pr-3 text-xs tabular-nums text-spa-muted">
                                            <div>Từ: {v.starts_at_display ?? 'Ngay lập tức'}</div>
                                            <div>Đến: {v.expires_at_display ?? 'Không giới hạn'}</div>
                                        </td>
                                        <td className="py-3 pr-3">
                                            <Badge tone={v.is_active ? 'success' : 'neutral'}>
                                                {v.is_active ? 'Đang bật' : 'Đã tắt'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="py-3">
                                                <div className="flex flex-wrap gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => openEdit(v)}
                                                        className="rounded-md border border-spa-border bg-spa-cream px-2.5 py-1 text-xs font-semibold text-spa-ink hover:bg-spa-sand"
                                                    >
                                                        Sửa
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleToggle(v)}
                                                        className="rounded-md border border-spa-border bg-spa-surface px-2.5 py-1 text-xs font-semibold text-spa-ink hover:bg-spa-sand"
                                                    >
                                                        {v.is_active ? 'Tắt' : 'Bật'}
                                                    </button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))
                            ) : (
                                <tr>
                                    <td colSpan={canManage ? 8 : 7} className="py-8 text-center text-sm text-spa-muted">
                                        Chưa có voucher nào.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {vouchers?.links?.length > 3 && (
                    <nav aria-label="Phân trang voucher" className="mt-4 flex flex-wrap justify-end gap-1.5 text-xs">
                        {vouchers.links.map((link, idx) =>
                            link.url ? (
                                <Link
                                    key={`${link.label}-${idx}`}
                                    href={link.url}
                                    className={`rounded-md border px-2.5 py-1 ${
                                        link.active
                                            ? 'border-spa-primary bg-spa-primary text-white font-semibold'
                                            : 'border-spa-border bg-spa-cream text-spa-ink hover:bg-spa-sand'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={`${link.label}-${idx}`}
                                    className="rounded-md border border-spa-border/60 px-2.5 py-1 text-spa-muted/60"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            )
                        )}
                    </nav>
                )}
            </section>

            {modalOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="voucher-modal-title"
                    onClick={(e) => e.target === e.currentTarget && !form.processing && setModalOpen(false)}
                >
                    <div className="w-full max-w-xl max-h-[90vh] overflow-y-auto rounded-2xl border border-spa-border bg-spa-surface p-5 sm:p-6 shadow-xl space-y-4">
                        <div className="flex items-center justify-between border-b border-spa-border pb-3">
                            <h2 id="voucher-modal-title" className="font-serif text-lg font-semibold text-spa-ink">
                                {editingVoucher ? `Sửa voucher ${editingVoucher.code}` : 'Tạo voucher mới'}
                            </h2>
                            <button
                                type="button"
                                disabled={form.processing}
                                onClick={() => setModalOpen(false)}
                                aria-label="Đóng"
                                className="px-2 py-1 text-lg text-spa-muted"
                            >
                                ×
                            </button>
                        </div>

                        <form onSubmit={submit} noValidate className="space-y-3.5 text-sm">
                            <div className="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label htmlFor="v_code" className="block text-xs font-semibold mb-1">Mã voucher *</label>
                                    <input
                                        id="v_code"
                                        type="text"
                                        aria-invalid={Boolean(form.errors.code)}
                                        value={form.data.code}
                                        onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 font-mono text-sm"
                                        placeholder="VD: TET2027"
                                    />
                                    {form.errors.code && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.code}</p>}
                                </div>
                                <div>
                                    <label htmlFor="v_name" className="block text-xs font-semibold mb-1">Tên chương trình *</label>
                                    <input
                                        id="v_name"
                                        type="text"
                                        aria-invalid={Boolean(form.errors.name)}
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                    {form.errors.name && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.name}</p>}
                                </div>
                            </div>

                            <div>
                                <label htmlFor="v_desc" className="block text-xs font-semibold mb-1">Mô tả</label>
                                <textarea
                                    id="v_desc"
                                    rows={2}
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                />
                            </div>

                            <div className="grid sm:grid-cols-3 gap-3">
                                <div>
                                    <label htmlFor="v_type" className="block text-xs font-semibold mb-1">Loại giảm *</label>
                                    <select
                                        id="v_type"
                                        value={form.data.discount_type}
                                        onChange={(e) => form.setData('discount_type', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    >
                                        <option value="fixed">Số tiền (VND)</option>
                                        <option value="percent">Phần trăm (%)</option>
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="v_val" className="block text-xs font-semibold mb-1">Giá trị giảm *</label>
                                    <input
                                        id="v_val"
                                        type="number"
                                        aria-invalid={Boolean(form.errors.discount_value)}
                                        value={form.data.discount_value}
                                        onChange={(e) => form.setData('discount_value', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                    {form.errors.discount_value && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.discount_value}</p>}
                                </div>
                                <div>
                                    <label htmlFor="v_max" className="block text-xs font-semibold mb-1">Trần giảm (nếu %)</label>
                                    <input
                                        id="v_max"
                                        type="number"
                                        disabled={form.data.discount_type !== 'percent'}
                                        value={form.data.max_discount_amount}
                                        onChange={(e) => form.setData('max_discount_amount', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-50"
                                    />
                                </div>
                            </div>

                            <div className="grid sm:grid-cols-3 gap-3">
                                <div>
                                    <label htmlFor="v_min" className="block text-xs font-semibold mb-1">Đơn tối thiểu (VND)</label>
                                    <input
                                        id="v_min"
                                        type="number"
                                        value={form.data.min_order_amount}
                                        onChange={(e) => form.setData('min_order_amount', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="v_limit" className="block text-xs font-semibold mb-1">Tổng lượt (trống = ∞)</label>
                                    <input
                                        id="v_limit"
                                        type="number"
                                        value={form.data.usage_limit}
                                        onChange={(e) => form.setData('usage_limit', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="v_per" className="block text-xs font-semibold mb-1">Lượt / khách</label>
                                    <input
                                        id="v_per"
                                        type="number"
                                        value={form.data.per_user_limit}
                                        onChange={(e) => form.setData('per_user_limit', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>

                            <div>
                                <label htmlFor="v_tier" className="block text-xs font-semibold mb-1">Hạng tối thiểu</label>
                                <select
                                    id="v_tier"
                                    value={form.data.min_tier}
                                    onChange={(e) => form.setData('min_tier', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                >
                                    <option value="">Tất cả khách hàng (kể cả vãng lai)</option>
                                    {tierOptions.map((t) => (
                                        <option key={t.value} value={t.value}>
                                            {t.label} trở lên (bắt buộc đăng nhập)
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label htmlFor="v_start" className="block text-xs font-semibold mb-1">Bắt đầu (GMT+7)</label>
                                    <input
                                        id="v_start"
                                        type="datetime-local"
                                        value={form.data.starts_at}
                                        onChange={(e) => form.setData('starts_at', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="v_end" className="block text-xs font-semibold mb-1">Kết thúc (GMT+7)</label>
                                    <input
                                        id="v_end"
                                        type="datetime-local"
                                        aria-invalid={Boolean(form.errors.expires_at)}
                                        value={form.data.expires_at}
                                        onChange={(e) => form.setData('expires_at', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                    {form.errors.expires_at && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.expires_at}</p>}
                                </div>
                            </div>
                            <p className="text-[11px] text-spa-muted">
                                Thời gian nhập theo múi giờ {timezone} (GMT+7) và tự động lưu ở UTC trong CSDL.
                            </p>

                            <div className="flex justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() => setModalOpen(false)}
                                    className="rounded-lg border border-spa-border bg-spa-cream px-4 py-2 text-sm font-medium text-spa-ink hover:bg-spa-sand"
                                >
                                    Đóng
                                </button>
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-95 disabled:opacity-60"
                                >
                                    {form.processing ? 'Đang lưu...' : editingVoucher ? 'Lưu cập nhật' : 'Tạo voucher'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
