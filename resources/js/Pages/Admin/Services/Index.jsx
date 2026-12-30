import { useEffect, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatVND } from '@/data/mockBooking';

const STATUS_BADGES = {
    active: { label: 'Đang mở', bg: 'var(--st-confirmed-bg)', fg: 'var(--st-confirmed-fg)' },
    hidden: { label: 'Tạm ẩn', bg: 'var(--st-pending-bg)', fg: 'var(--st-pending-fg)' },
    discontinued: { label: 'Ngừng KD', bg: 'var(--st-cancelled-bg)', fg: 'var(--st-cancelled-fg)' },
};

const EMPTY_SERVICE = {
    category_id: '',
    code: '',
    name: '',
    short_description: '',
    description: '',
    duration_minutes: 60,
    buffer_before_minutes: 0,
    buffer_after_minutes: 15,
    price: 350000,
    surcharge_amount: 0,
    deposit_type: 'fixed',
    deposit_value: 100000,
    status: 'active',
    sort_order: 0,
    terms_note: '',
    cancellation_note: '',
    allow_staff_selection: true,
    image: null,
};

export default function ServicesIndex({ services = [], categories = [], filters = {}, canManage = false }) {
    const [q, setQ] = useState(filters?.q ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const [categoryId, setCategoryId] = useState(filters?.category_id ?? '');
    const [reloading, setReloading] = useState(false);

    const [serviceModal, setServiceModal] = useState(null); // null | { mode: 'create' | 'edit', service? }
    const [categoryModalOpen, setCategoryModalOpen] = useState(false);
    const [previewUrl, setPreviewUrl] = useState(null);

    const serviceForm = useForm(EMPTY_SERVICE);
    const categoryForm = useForm({ name: '', sort_order: 0 });

    useEffect(() => {
        if (!serviceModal && !categoryModalOpen) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setServiceModal(null);
                setCategoryModalOpen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [serviceModal, categoryModalOpen]);

    useEffect(() => {
        return () => {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
        };
    }, [previewUrl]);

    const applyFilters = (next = {}) => {
        setReloading(true);
        router.get(
            '/admin/services',
            {
                q: next.q ?? q,
                status: next.status ?? status,
                category_id: next.category_id ?? categoryId,
            },
            {
                only: ['services', 'filters'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setReloading(false),
            }
        );
    };

    const openCreateService = () => {
        serviceForm.reset();
        serviceForm.clearErrors();
        serviceForm.setData(EMPTY_SERVICE);
        setPreviewUrl(null);
        setServiceModal({ mode: 'create' });
    };

    const openEditService = (svc) => {
        serviceForm.clearErrors();
        serviceForm.setData({
            category_id: svc.category_id ? String(svc.category_id) : '',
            code: svc.code ?? '',
            name: svc.name ?? '',
            short_description: svc.short_description ?? '',
            description: svc.description ?? '',
            duration_minutes: svc.duration_minutes ?? 60,
            buffer_before_minutes: svc.buffer_before_minutes ?? 0,
            buffer_after_minutes: svc.buffer_after_minutes ?? 15,
            price: svc.price ?? 0,
            surcharge_amount: svc.surcharge_amount ?? 0,
            deposit_type: svc.deposit_type ?? 'fixed',
            deposit_value: svc.deposit_value ?? 0,
            status: svc.status ?? 'active',
            sort_order: svc.sort_order ?? 0,
            terms_note: svc.terms_note ?? '',
            cancellation_note: svc.cancellation_note ?? '',
            allow_staff_selection: Boolean(svc.allow_staff_selection),
            image: null,
        });
        setPreviewUrl(svc.image_url || null);
        setServiceModal({ mode: 'edit', service: svc });
    };

    const submitService = (e) => {
        e.preventDefault();
        if (serviceForm.processing) return;

        if (serviceModal.mode === 'create') {
            serviceForm.post('/admin/services', {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => setServiceModal(null),
            });
            return;
        }

        serviceForm.transform((data) => ({ ...data, _method: 'put' }));
        serviceForm.post(`/admin/services/${serviceModal.service.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setServiceModal(null),
            onFinish: () => serviceForm.transform((data) => data),
        });
    };

    const toggleServiceStatus = (svc) => {
        if (!canManage) return;
        const nextStatus = svc.status === 'active' ? 'hidden' : 'active';
        router.patch(`/admin/services/${svc.id}/status`, { status: nextStatus }, { preserveScroll: true });
    };

    const setDiscontinued = (svc) => {
        if (!canManage) return;
        router.patch(`/admin/services/${svc.id}/status`, { status: 'discontinued' }, { preserveScroll: true });
    };

    const duplicateService = (svc) => {
        if (!canManage) return;
        router.post(`/admin/services/${svc.id}/duplicate`, {}, { preserveScroll: true });
    };

    const submitCategory = (e) => {
        e.preventDefault();
        if (categoryForm.processing) return;
        categoryForm.post('/admin/service-categories', {
            preserveScroll: true,
            onSuccess: () => categoryForm.reset(),
        });
    };

    return (
        <AdminLayout title="Danh mục dịch vụ">
            <Head title="Quản lý dịch vụ" />

            <div className="space-y-5">
                <div className="theme-card p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ q });
                        }}
                        className="flex flex-1 flex-wrap items-center gap-2.5"
                    >
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Tìm tên hoặc mã dịch vụ..."
                            aria-label="Tìm kiếm dịch vụ"
                            className="w-full sm:w-56 rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        />
                        <select
                            value={categoryId}
                            onChange={(e) => {
                                setCategoryId(e.target.value);
                                applyFilters({ category_id: e.target.value });
                            }}
                            aria-label="Lọc theo danh mục"
                            className="rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        >
                            <option value="">Tất cả danh mục</option>
                            {categories.map((cat) => (
                                <option key={cat.id} value={cat.id}>{cat.name}</option>
                            ))}
                        </select>
                        <select
                            value={status}
                            onChange={(e) => {
                                setStatus(e.target.value);
                                applyFilters({ status: e.target.value });
                            }}
                            aria-label="Lọc theo trạng thái"
                            className="rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm text-spa-ink"
                        >
                            <option value="">Mọi trạng thái</option>
                            <option value="active">Đang mở</option>
                            <option value="hidden">Tạm ẩn</option>
                            <option value="discontinued">Ngừng kinh doanh</option>
                        </select>
                        <button
                            type="submit"
                            disabled={reloading}
                            className="rounded-lg border border-spa-border bg-spa-surface px-3 py-2 text-sm font-semibold text-spa-ink hover:bg-spa-sand"
                        >
                            Lọc
                        </button>
                    </form>

                    {canManage && (
                        <div className="flex flex-wrap gap-2 shrink-0">
                            <button
                                type="button"
                                onClick={() => setCategoryModalOpen(true)}
                                className="rounded-xl border border-spa-border bg-spa-cream px-3.5 py-2 text-sm font-semibold text-spa-ink hover:bg-spa-sand"
                            >
                                Danh mục ({categories.length})
                            </button>
                            <button
                                type="button"
                                onClick={openCreateService}
                                className="rounded-xl bg-spa-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-95"
                            >
                                + Thêm dịch vụ
                            </button>
                        </div>
                    )}
                </div>

                {/* Service Card Grid */}
                {services.length === 0 ? (
                    <div className="theme-card p-10 text-center text-sm text-spa-muted">
                        Chưa có dịch vụ nào phù hợp với bộ lọc hiện tại.
                    </div>
                ) : (
                    <div className={`grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 transition-opacity ${reloading ? 'opacity-60' : ''}`}>
                        {services.map((svc) => {
                            const badge = STATUS_BADGES[svc.status] ?? STATUS_BADGES.hidden;
                            const isOn = svc.status === 'active';
                            return (
                                <article
                                    key={svc.id}
                                    className="theme-card flex flex-col overflow-hidden"
                                >
                                    <div className="relative aspect-[16/10] w-full overflow-hidden bg-spa-sand/60">
                                        {svc.image_url ? (
                                            <img
                                                src={svc.image_url}
                                                alt={svc.name}
                                                className="h-full w-full object-cover"
                                            />
                                        ) : (
                                            <div
                                                className="flex h-full w-full items-center justify-center"
                                                style={{ background: 'linear-gradient(135deg, #E5EFE7 0%, #EFE8DA 100%)' }}
                                                aria-hidden="true"
                                            >
                                                <svg className="h-12 w-12 text-spa-primary/40" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.4">
                                                    <path d="M12 20c4.4 0 8-3.6 8-8 0-4-3.2-7.4-8-9-4.8 1.6-8 5-8 9 0 4.4 3.6 8 8 8Z" />
                                                    <path d="M12 20V9M12 14l3-2.5M12 16l-3-2" strokeLinecap="round" />
                                                </svg>
                                            </div>
                                        )}
                                        <span
                                            className="absolute top-3 left-3 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                            style={{ backgroundColor: badge.bg, color: badge.fg }}
                                        >
                                            {badge.label}
                                        </span>
                                        {svc.category_name && (
                                            <span className="absolute top-3 right-3 rounded-full bg-spa-surface/90 px-2.5 py-0.5 text-[11px] font-medium text-spa-ink backdrop-blur-sm">
                                                {svc.category_name}
                                            </span>
                                        )}
                                    </div>

                                    <div className="flex flex-1 flex-col p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <h2 className="font-serif text-base font-bold text-spa-ink leading-snug">
                                                {svc.name}
                                            </h2>
                                            {svc.code && (
                                                <span className="shrink-0 font-mono text-[10px] font-semibold text-spa-muted">
                                                    {svc.code}
                                                </span>
                                            )}
                                        </div>

                                        {svc.short_description && (
                                            <p className="mt-1 line-clamp-2 text-xs text-spa-muted">
                                                {svc.short_description}
                                            </p>
                                        )}

                                        <div className="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-xs text-spa-muted">
                                            <span>{svc.duration_minutes} phút</span>
                                            <span>· Nghỉ {svc.buffer_after_minutes}p</span>
                                            {svc.surcharge_amount > 0 && (
                                                <span>· Phụ phí +{formatVND(svc.surcharge_amount)}</span>
                                            )}
                                            <span>· {svc.bookings_count} lượt đặt</span>
                                        </div>

                                        <div className="mt-auto pt-4 flex items-center justify-between gap-2 border-t border-spa-border/70">
                                            <div>
                                                <div className="font-serif text-lg font-bold tabular-nums text-spa-primary">
                                                    {formatVND(svc.price)}
                                                </div>
                                                <div className="text-[11px] text-spa-muted">
                                                    Cọc: {svc.deposit_type === 'percent' ? `${svc.deposit_value}%` : formatVND(svc.deposit_value)}
                                                </div>
                                            </div>

                                            <button
                                                type="button"
                                                role="switch"
                                                aria-checked={isOn}
                                                aria-label={`${isOn ? 'Tạm ẩn' : 'Mở bán'} dịch vụ ${svc.name}`}
                                                disabled={!canManage}
                                                onClick={() => toggleServiceStatus(svc)}
                                                className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary disabled:opacity-50 ${
                                                    isOn ? 'bg-spa-primary' : 'bg-spa-border'
                                                }`}
                                            >
                                                <span
                                                    className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform ${
                                                        isOn ? 'translate-x-6' : 'translate-x-1'
                                                    }`}
                                                />
                                            </button>
                                        </div>

                                        {canManage && (
                                            <div className="mt-3 flex flex-wrap gap-1.5 text-xs">
                                                <button
                                                    type="button"
                                                    onClick={() => openEditService(svc)}
                                                    className="flex-1 rounded-lg border border-spa-border bg-spa-cream px-2.5 py-1.5 font-semibold text-spa-ink hover:bg-spa-sand"
                                                >
                                                    Sửa
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => duplicateService(svc)}
                                                    className="rounded-lg border border-spa-border bg-spa-surface px-2.5 py-1.5 font-medium text-spa-ink hover:bg-spa-sand"
                                                >
                                                    Nhân bản
                                                </button>
                                                {svc.status !== 'discontinued' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => setDiscontinued(svc)}
                                                        className="rounded-lg border border-spa-border bg-spa-surface px-2.5 py-1.5 font-medium text-spa-muted hover:text-red-700"
                                                    >
                                                        Ngừng KD
                                                    </button>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Service Create/Edit Modal */}
            {serviceModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label={serviceModal.mode === 'create' ? 'Thêm dịch vụ' : 'Sửa dịch vụ'}>
                    <div className="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl border border-spa-border bg-spa-surface p-5 sm:p-6 shadow-xl">
                        <h2 className="font-serif text-lg font-bold text-spa-ink">
                            {serviceModal.mode === 'create' ? 'Thêm dịch vụ mới' : `Cập nhật: ${serviceModal.service.name}`}
                        </h2>
                        <form onSubmit={submitService} noValidate className="mt-4 space-y-3.5 text-sm">
                            <div className="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label htmlFor="svc_name" className="block text-xs font-semibold mb-1">Tên dịch vụ *</label>
                                    <input
                                        id="svc_name"
                                        type="text"
                                        aria-invalid={Boolean(serviceForm.errors.name)}
                                        value={serviceForm.data.name}
                                        onChange={(e) => serviceForm.setData('name', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                    {serviceForm.errors.name && <p role="alert" className="mt-1 text-xs text-red-700">{serviceForm.errors.name}</p>}
                                </div>
                                <div>
                                    <label htmlFor="svc_code" className="block text-xs font-semibold mb-1">Mã dịch vụ (tùy chọn)</label>
                                    <input
                                        id="svc_code"
                                        type="text"
                                        aria-invalid={Boolean(serviceForm.errors.code)}
                                        value={serviceForm.data.code}
                                        onChange={(e) => serviceForm.setData('code', e.target.value.toUpperCase())}
                                        placeholder="VD: GOI-VIP"
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm font-mono"
                                    />
                                    {serviceForm.errors.code && <p role="alert" className="mt-1 text-xs text-red-700">{serviceForm.errors.code}</p>}
                                </div>
                            </div>

                            <div className="grid sm:grid-cols-3 gap-3">
                                <div>
                                    <label htmlFor="svc_cat" className="block text-xs font-semibold mb-1">Danh mục</label>
                                    <select
                                        id="svc_cat"
                                        value={serviceForm.data.category_id}
                                        onChange={(e) => serviceForm.setData('category_id', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    >
                                        <option value="">Chưa phân loại</option>
                                        {categories.map((cat) => (
                                            <option key={cat.id} value={cat.id}>{cat.name}</option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="svc_status" className="block text-xs font-semibold mb-1">Trạng thái</label>
                                    <select
                                        id="svc_status"
                                        value={serviceForm.data.status}
                                        onChange={(e) => serviceForm.setData('status', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    >
                                        <option value="active">Đang mở</option>
                                        <option value="hidden">Tạm ẩn</option>
                                        <option value="discontinued">Ngừng kinh doanh</option>
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="svc_sort" className="block text-xs font-semibold mb-1">Thứ tự</label>
                                    <input
                                        id="svc_sort"
                                        type="number"
                                        min="0"
                                        value={serviceForm.data.sort_order}
                                        onChange={(e) => serviceForm.setData('sort_order', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>

                            <div className="grid sm:grid-cols-3 gap-3">
                                <div>
                                    <label htmlFor="svc_dur" className="block text-xs font-semibold mb-1">Thời lượng (phút) *</label>
                                    <input
                                        id="svc_dur"
                                        type="number"
                                        min="15"
                                        value={serviceForm.data.duration_minutes}
                                        onChange={(e) => serviceForm.setData('duration_minutes', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="svc_buf_b" className="block text-xs font-semibold mb-1">Chuẩn bị (phút)</label>
                                    <input
                                        id="svc_buf_b"
                                        type="number"
                                        min="0"
                                        value={serviceForm.data.buffer_before_minutes}
                                        onChange={(e) => serviceForm.setData('buffer_before_minutes', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="svc_buf_a" className="block text-xs font-semibold mb-1">Dọn dẹp (phút)</label>
                                    <input
                                        id="svc_buf_a"
                                        type="number"
                                        min="0"
                                        value={serviceForm.data.buffer_after_minutes}
                                        onChange={(e) => serviceForm.setData('buffer_after_minutes', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>

                            <div className="grid sm:grid-cols-4 gap-3">
                                <div>
                                    <label htmlFor="svc_price" className="block text-xs font-semibold mb-1">Giá (VNĐ) *</label>
                                    <input
                                        id="svc_price"
                                        type="number"
                                        min="0"
                                        value={serviceForm.data.price}
                                        onChange={(e) => serviceForm.setData('price', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="svc_surcharge" className="block text-xs font-semibold mb-1">Phụ phí</label>
                                    <input
                                        id="svc_surcharge"
                                        type="number"
                                        min="0"
                                        value={serviceForm.data.surcharge_amount}
                                        onChange={(e) => serviceForm.setData('surcharge_amount', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="svc_dep_type" className="block text-xs font-semibold mb-1">Loại cọc</label>
                                    <select
                                        id="svc_dep_type"
                                        value={serviceForm.data.deposit_type}
                                        onChange={(e) => serviceForm.setData('deposit_type', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    >
                                        <option value="fixed">Số tiền cố định</option>
                                        <option value="percent">Phần trăm (%)</option>
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="svc_dep_val" className="block text-xs font-semibold mb-1">Mức cọc *</label>
                                    <input
                                        id="svc_dep_val"
                                        type="number"
                                        min="0"
                                        aria-invalid={Boolean(serviceForm.errors.deposit_value)}
                                        value={serviceForm.data.deposit_value}
                                        onChange={(e) => serviceForm.setData('deposit_value', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                    {serviceForm.errors.deposit_value && (
                                        <p role="alert" className="mt-1 text-xs text-red-700">{serviceForm.errors.deposit_value}</p>
                                    )}
                                </div>
                            </div>

                            <div>
                                <label htmlFor="svc_short" className="block text-xs font-semibold mb-1">Mô tả ngắn</label>
                                <input
                                    id="svc_short"
                                    type="text"
                                    value={serviceForm.data.short_description}
                                    onChange={(e) => serviceForm.setData('short_description', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                />
                            </div>

                            <div>
                                <label htmlFor="svc_desc" className="block text-xs font-semibold mb-1">Mô tả chi tiết</label>
                                <textarea
                                    id="svc_desc"
                                    rows={3}
                                    value={serviceForm.data.description}
                                    onChange={(e) => serviceForm.setData('description', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                />
                            </div>

                            <div>
                                <label htmlFor="svc_image" className="block text-xs font-semibold mb-1">Ảnh đại diện (JPG, PNG, WEBP ≤ 2MB)</label>
                                <input
                                    id="svc_image"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0] || null;
                                        serviceForm.setData('image', file);
                                        if (file) {
                                            setPreviewUrl(URL.createObjectURL(file));
                                        }
                                    }}
                                    className="block w-full text-xs text-spa-muted file:mr-3 file:rounded-lg file:border-0 file:bg-spa-sand file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-spa-ink"
                                />
                                {serviceForm.errors.image && <p role="alert" className="mt-1 text-xs text-red-700">{serviceForm.errors.image}</p>}
                                {previewUrl && (
                                    <img src={previewUrl} alt="Xem trước ảnh dịch vụ" className="mt-2 h-28 w-44 rounded-xl object-cover border border-spa-border" />
                                )}
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    onClick={() => setServiceModal(null)}
                                    className="rounded-lg border border-spa-border px-4 py-2 text-sm font-medium text-spa-ink hover:bg-spa-sand"
                                >
                                    Hủy
                                </button>
                                <button
                                    type="submit"
                                    disabled={serviceForm.processing}
                                    className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                                >
                                    {serviceForm.processing ? 'Đang lưu...' : 'Lưu dịch vụ'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Category Modal */}
            {categoryModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label="Quản lý danh mục dịch vụ">
                    <div className="w-full max-w-md rounded-2xl border border-spa-border bg-spa-surface p-5 shadow-xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h2 className="font-serif text-lg font-bold text-spa-ink">Danh mục dịch vụ</h2>
                            <button type="button" onClick={() => setCategoryModalOpen(false)} className="text-sm text-spa-muted hover:text-spa-ink">
                                Đóng
                            </button>
                        </div>

                        <form onSubmit={submitCategory} noValidate className="flex gap-2">
                            <input
                                type="text"
                                value={categoryForm.data.name}
                                onChange={(e) => categoryForm.setData('name', e.target.value)}
                                placeholder="Tên danh mục mới..."
                                className="flex-1 rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                            />
                            <button
                                type="submit"
                                disabled={categoryForm.processing}
                                className="rounded-lg bg-spa-primary px-3.5 py-2 text-sm font-semibold text-white disabled:opacity-60"
                            >
                                Thêm
                            </button>
                        </form>
                        {categoryForm.errors.name && <p role="alert" className="text-xs text-red-700">{categoryForm.errors.name}</p>}

                        <ul className="divide-y divide-spa-border text-sm max-h-60 overflow-y-auto">
                            {categories.length === 0 ? (
                                <li className="py-4 text-center text-xs text-spa-muted">Chưa có danh mục nào.</li>
                            ) : (
                                categories.map((cat) => (
                                    <li key={cat.id} className="py-2.5 flex items-center justify-between gap-2">
                                        <div>
                                            <div className="font-medium text-spa-ink">{cat.name}</div>
                                            <div className="text-xs text-spa-muted">{cat.services_count} dịch vụ</div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => router.patch(`/admin/service-categories/${cat.id}/toggle`, {}, { preserveScroll: true })}
                                            className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                cat.is_active ? 'bg-spa-accent-soft text-spa-primary' : 'bg-spa-sand text-spa-muted'
                                            }`}
                                        >
                                            {cat.is_active ? 'Đang hiện' : 'Đang ẩn'}
                                        </button>
                                    </li>
                                ))
                            )}
                        </ul>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
