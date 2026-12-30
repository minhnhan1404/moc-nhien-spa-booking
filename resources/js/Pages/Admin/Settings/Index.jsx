import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

export default function SettingsIndex({ settings, canManage = false }) {
    const form = useForm({
        name: settings?.name ?? '',
        tagline: settings?.tagline ?? '',
        address: settings?.address ?? '',
        phone: settings?.phone ?? '',
        timezone: settings?.timezone ?? 'Asia/Ho_Chi_Minh',
        policy_text: settings?.policy_text ?? '',
        booking_advance_days: settings?.booking_advance_days ?? 14,
        slot_interval_minutes: settings?.slot_interval_minutes ?? 30,
        hold_minutes: settings?.hold_minutes ?? 15,
        max_bookings_per_staff_slot: settings?.max_bookings_per_staff_slot ?? 1,
        allow_staff_selection: Boolean(settings?.allow_staff_selection),
        guide_before_booking: settings?.guide_before_booking ?? '',
        guide_after_booking: settings?.guide_after_booking ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        if (!canManage || form.processing) return;
        form.put('/admin/settings', { preserveScroll: true });
    };

    const disabled = !canManage;

    return (
        <AdminLayout title="Cài đặt cửa hàng">
            <Head title="Cài đặt cửa hàng" />

            <form onSubmit={submit} noValidate className="space-y-5 max-w-4xl">
                {!canManage && (
                    <div className="rounded-xl border border-spa-border bg-spa-sand/60 px-4 py-3 text-xs text-spa-ink">
                        Bạn đang xem ở chế độ chỉ đọc. Chỉ tài khoản <strong>Chủ tiệm (owner)</strong> mới có quyền thay đổi cấu hình.
                    </div>
                )}

                <section className="theme-card p-5 space-y-4">
                    <h2 className="font-serif text-base font-bold text-spa-ink border-b border-spa-border pb-2">
                        Thông tin tiệm
                    </h2>
                    <div className="grid sm:grid-cols-2 gap-4 text-sm">
                        <div>
                            <label htmlFor="st_name" className="block text-xs font-semibold mb-1">Tên thương hiệu *</label>
                            <input
                                id="st_name"
                                type="text"
                                disabled={disabled}
                                aria-invalid={Boolean(form.errors.name)}
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                            {form.errors.name && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.name}</p>}
                        </div>

                        <div>
                            <label htmlFor="st_phone" className="block text-xs font-semibold mb-1">Số điện thoại hotline</label>
                            <input
                                id="st_phone"
                                type="tel"
                                disabled={disabled}
                                aria-invalid={Boolean(form.errors.phone)}
                                value={form.data.phone}
                                onChange={(e) => form.setData('phone', e.target.value)}
                                placeholder="028 3822 1234"
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                            {form.errors.phone && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.phone}</p>}
                        </div>

                        <div className="sm:col-span-2">
                            <label htmlFor="st_tagline" className="block text-xs font-semibold mb-1">Khẩu hiệu ngắn</label>
                            <input
                                id="st_tagline"
                                type="text"
                                disabled={disabled}
                                value={form.data.tagline}
                                onChange={(e) => form.setData('tagline', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <label htmlFor="st_address" className="block text-xs font-semibold mb-1">Địa chỉ cửa hàng (hiển thị trong email xác nhận &amp; nhắc hẹn)</label>
                            <input
                                id="st_address"
                                type="text"
                                disabled={disabled}
                                value={form.data.address}
                                onChange={(e) => form.setData('address', e.target.value)}
                                placeholder="123 Đường Hoa Sứ, Phú Nhuận, TP.HCM"
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>

                        <div>
                            <label htmlFor="st_tz" className="block text-xs font-semibold mb-1">Múi giờ *</label>
                            <input
                                id="st_tz"
                                type="text"
                                disabled={disabled}
                                value={form.data.timezone}
                                onChange={(e) => form.setData('timezone', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                            {form.errors.timezone && <p role="alert" className="mt-1 text-xs text-red-700">{form.errors.timezone}</p>}
                        </div>

                        <div className="sm:col-span-2">
                            <label htmlFor="st_policy" className="block text-xs font-semibold mb-1">Tóm tắt chính sách hủy/đổi lịch</label>
                            <textarea
                                id="st_policy"
                                rows={2}
                                disabled={disabled}
                                value={form.data.policy_text}
                                onChange={(e) => form.setData('policy_text', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>
                    </div>
                </section>

                <section className="theme-card p-5 space-y-4">
                    <h2 className="font-serif text-base font-bold text-spa-ink border-b border-spa-border pb-2">
                        Quy trình đặt lịch
                    </h2>
                    <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                        <div>
                            <label htmlFor="st_adv" className="block text-xs font-semibold mb-1">Số ngày đặt trước *</label>
                            <input
                                id="st_adv"
                                type="number"
                                min="1"
                                max="90"
                                disabled={disabled}
                                value={form.data.booking_advance_days}
                                onChange={(e) => form.setData('booking_advance_days', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>
                        <div>
                            <label htmlFor="st_int" className="block text-xs font-semibold mb-1">Bước nhảy khung giờ (phút) *</label>
                            <input
                                id="st_int"
                                type="number"
                                min="15"
                                max="120"
                                disabled={disabled}
                                value={form.data.slot_interval_minutes}
                                onChange={(e) => form.setData('slot_interval_minutes', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>
                        <div>
                            <label htmlFor="st_hold" className="block text-xs font-semibold mb-1">Thời gian giữ chỗ (phút) *</label>
                            <input
                                id="st_hold"
                                type="number"
                                min="5"
                                max="60"
                                disabled={disabled}
                                value={form.data.hold_minutes}
                                onChange={(e) => form.setData('hold_minutes', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>
                        <div>
                            <label htmlFor="st_max" className="block text-xs font-semibold mb-1">Khách tối đa / KTV / slot *</label>
                            <input
                                id="st_max"
                                type="number"
                                min="1"
                                max="10"
                                disabled={disabled}
                                value={form.data.max_bookings_per_staff_slot}
                                onChange={(e) => form.setData('max_bookings_per_staff_slot', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>
                    </div>

                    <label className="flex items-center gap-2.5 text-sm cursor-pointer">
                        <input
                            type="checkbox"
                            disabled={disabled}
                            checked={Boolean(form.data.allow_staff_selection)}
                            onChange={(e) => form.setData('allow_staff_selection', e.target.checked)}
                            className="h-4 w-4 rounded border-spa-border accent-spa-primary"
                        />
                        <span>Cho phép khách hàng chủ động chọn chuyên viên</span>
                    </label>

                    <div className="grid sm:grid-cols-2 gap-4 text-sm">
                        <div>
                            <label htmlFor="st_gb" className="block text-xs font-semibold mb-1">Hướng dẫn trước khi đặt lịch</label>
                            <textarea
                                id="st_gb"
                                rows={3}
                                disabled={disabled}
                                value={form.data.guide_before_booking}
                                onChange={(e) => form.setData('guide_before_booking', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>
                        <div>
                            <label htmlFor="st_ga" className="block text-xs font-semibold mb-1">Hướng dẫn sau khi đặt lịch</label>
                            <textarea
                                id="st_ga"
                                rows={3}
                                disabled={disabled}
                                value={form.data.guide_after_booking}
                                onChange={(e) => form.setData('guide_after_booking', e.target.value)}
                                className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm disabled:opacity-70"
                            />
                        </div>
                    </div>
                </section>

                {canManage && (
                    <div className="flex justify-end">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="rounded-xl bg-spa-primary px-6 py-2.5 text-sm font-semibold text-white hover:opacity-95 disabled:opacity-60"
                        >
                            {form.processing ? 'Đang lưu...' : 'Lưu cài đặt'}
                        </button>
                    </div>
                )}
            </form>
        </AdminLayout>
    );
}
