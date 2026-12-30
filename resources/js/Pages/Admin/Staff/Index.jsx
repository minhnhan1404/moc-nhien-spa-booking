import { useEffect, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

const DOW_LABELS = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];

const EMPTY_STAFF = {
    name: '',
    role_title: '',
    phone: '',
    bio: '',
    initials: '',
    sort_order: 0,
    service_ids: [],
    user_id: '',
};

export default function StaffIndex({
    staffProfiles = [],
    services = [],
    businessHours = [],
    timeOffs = [],
    linkableUsers = [],
    canManage = false,
    timezone = 'Asia/Ho_Chi_Minh',
}) {
    const [tab, setTab] = useState('staff');
    const [staffModal, setStaffModal] = useState(null); // null | { mode: 'create' | 'edit', staff? }
    const [scheduleModal, setScheduleModal] = useState(null); // null | staff
    const [confirmDeleteOff, setConfirmDeleteOff] = useState(null);

    const staffForm = useForm(EMPTY_STAFF);
    const scheduleForm = useForm({ schedules: [] });
    const hoursForm = useForm({ hours: businessHours });
    const timeOffForm = useForm({ staff_profile_id: '', start_at: '', end_at: '', reason: '' });

    useEffect(() => {
        if (!staffModal && !scheduleModal && !confirmDeleteOff) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setStaffModal(null);
                setScheduleModal(null);
                setConfirmDeleteOff(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [staffModal, scheduleModal, confirmDeleteOff]);

    const openCreateStaff = () => {
        staffForm.clearErrors();
        staffForm.setData({ ...EMPTY_STAFF, service_ids: services.map((s) => s.id) });
        setStaffModal({ mode: 'create' });
    };

    const openEditStaff = (st) => {
        staffForm.clearErrors();
        staffForm.setData({
            name: st.name ?? '',
            role_title: st.role_title ?? '',
            phone: st.phone ?? '',
            bio: st.bio ?? '',
            initials: st.initials ?? '',
            sort_order: st.sort_order ?? 0,
            service_ids: st.service_ids ?? [],
            user_id: st.user_id ? String(st.user_id) : '',
        });
        setStaffModal({ mode: 'edit', staff: st });
    };

    const toggleServiceSelection = (id) => {
        const current = staffForm.data.service_ids || [];
        const next = current.includes(id) ? current.filter((x) => x !== id) : [...current, id];
        staffForm.setData('service_ids', next);
    };

    const submitStaff = (e) => {
        e.preventDefault();
        if (staffForm.processing) return;
        const opts = { preserveScroll: true, onSuccess: () => setStaffModal(null) };
        if (staffModal.mode === 'create') {
            staffForm.post('/admin/staff', opts);
        } else {
            staffForm.put(`/admin/staff/${staffModal.staff.id}`, opts);
        }
    };

    const openSchedules = (st) => {
        scheduleForm.clearErrors();
        scheduleForm.setData('schedules', st.schedules.map((row) => ({ ...row })));
        setScheduleModal(st);
    };

    const updateScheduleRow = (idx, patch) => {
        const next = scheduleForm.data.schedules.map((row, i) => (i === idx ? { ...row, ...patch } : row));
        scheduleForm.setData('schedules', next);
    };

    const submitSchedules = (e) => {
        e.preventDefault();
        if (!scheduleModal || scheduleForm.processing) return;
        scheduleForm.put(`/admin/staff/${scheduleModal.id}/schedules`, {
            preserveScroll: true,
            onSuccess: () => setScheduleModal(null),
        });
    };

    const updateHourRow = (idx, patch) => {
        const next = hoursForm.data.hours.map((row, i) => (i === idx ? { ...row, ...patch } : row));
        hoursForm.setData('hours', next);
    };

    const submitHours = (e) => {
        e.preventDefault();
        if (!canManage || hoursForm.processing) return;
        hoursForm.put('/admin/business-hours', { preserveScroll: true });
    };

    const submitTimeOff = (e) => {
        e.preventDefault();
        if (!canManage || timeOffForm.processing) return;
        timeOffForm.post('/admin/time-offs', {
            preserveScroll: true,
            onSuccess: () => timeOffForm.reset(),
        });
    };

    return (
        <AdminLayout title="Chuyên viên & Lịch làm việc">
            <Head title="Chuyên viên & Lịch làm việc" />

            <div className="space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="inline-flex rounded-full border border-spa-border bg-spa-surface p-1 text-xs sm:text-sm">
                        {[
                            { key: 'staff', label: 'Chuyên viên' },
                            { key: 'hours', label: 'Giờ mở cửa tiệm' },
                            { key: 'timeoffs', label: 'Ngày nghỉ & Lễ' },
                        ].map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                onClick={() => setTab(t.key)}
                                className={`rounded-full px-3.5 py-1.5 font-semibold transition-colors ${
                                    tab === t.key ? 'bg-spa-primary text-white' : 'text-spa-muted hover:text-spa-ink'
                                }`}
                            >
                                {t.label}
                            </button>
                        ))}
                    </div>

                    {tab === 'staff' && canManage && (
                        <button
                            type="button"
                            onClick={openCreateStaff}
                            className="rounded-xl bg-spa-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-95"
                        >
                            + Thêm chuyên viên
                        </button>
                    )}
                </div>

                {tab === 'staff' && (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {staffProfiles.map((st) => (
                            <article key={st.id} className="theme-card p-5 flex flex-col gap-3">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="flex items-center gap-3 min-w-0">
                                        <span className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-sm font-bold" style={{ backgroundColor: 'var(--accent-soft)', color: 'var(--primary)' }}>
                                            {st.initials || st.name.slice(0, 2).toUpperCase()}
                                        </span>
                                        <div className="min-w-0">
                                            <h2 className="font-serif text-base font-bold text-spa-ink truncate">{st.name}</h2>
                                            <p className="text-xs text-spa-muted truncate">{st.role_title || 'Chuyên viên'}</p>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        role="switch"
                                        aria-checked={st.is_active}
                                        aria-label={`${st.is_active ? 'Tạm ngưng' : 'Kích hoạt'} chuyên viên ${st.name}`}
                                        disabled={!canManage}
                                        onClick={() => router.patch(`/admin/staff/${st.id}/toggle`, {}, { preserveScroll: true })}
                                        className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors disabled:opacity-50 ${
                                            st.is_active ? 'bg-spa-primary' : 'bg-spa-border'
                                        }`}
                                    >
                                        <span className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform ${st.is_active ? 'translate-x-6' : 'translate-x-1'}`} />
                                    </button>
                                </div>

                                <div className="text-xs text-spa-muted space-y-1">
                                    {st.phone && <div>SĐT nội bộ: <span className="text-spa-ink tabular-nums">{st.phone}</span></div>}
                                    {st.user_label && <div>Tài khoản: <span className="text-spa-ink">{st.user_label}</span></div>}
                                    <div>Tổng đơn đã nhận: <strong className="text-spa-ink tabular-nums">{st.bookings_count}</strong></div>
                                </div>

                                <div className="flex flex-wrap gap-1.5">
                                    {st.service_names.length > 0 ? (
                                        st.service_names.map((name) => (
                                            <span key={name} className="rounded-full bg-spa-sand px-2.5 py-0.5 text-[11px] font-medium text-spa-ink">
                                                {name}
                                            </span>
                                        ))
                                    ) : (
                                        <span className="text-xs text-red-700">Chưa gán dịch vụ nào</span>
                                    )}
                                </div>

                                <div className="mt-auto pt-3 flex gap-2 border-t border-spa-border/70">
                                    {canManage && (
                                        <>
                                            <button
                                                type="button"
                                                onClick={() => openEditStaff(st)}
                                                className="flex-1 rounded-lg border border-spa-border bg-spa-cream px-3 py-1.5 text-xs font-semibold text-spa-ink hover:bg-spa-sand"
                                            >
                                                Sửa
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => openSchedules(st)}
                                                className="flex-1 rounded-lg bg-spa-primary px-3 py-1.5 text-xs font-semibold text-white hover:opacity-95"
                                            >
                                                Ca làm việc
                                            </button>
                                        </>
                                    )}
                                </div>
                            </article>
                        ))}
                    </div>
                )}

                {tab === 'hours' && (
                    <form onSubmit={submitHours} className="theme-card p-5 space-y-4 max-w-3xl">
                        <div className="flex items-center justify-between gap-2">
                            <div>
                                <h2 className="font-serif text-base font-bold text-spa-ink">Giờ mở cửa hàng tuần</h2>
                                <p className="text-xs text-spa-muted">Áp dụng theo múi giờ {timezone}</p>
                            </div>
                        </div>
                        {hoursForm.errors.hours && <p role="alert" className="text-xs text-red-700">{hoursForm.errors.hours}</p>}
                        <div className="divide-y divide-spa-border">
                            {hoursForm.data.hours.map((row, idx) => (
                                <div key={row.day_of_week} className="py-3 flex flex-wrap items-center gap-3 text-sm">
                                    <label className="flex items-center gap-2.5 w-32 font-medium">
                                        <input
                                            type="checkbox"
                                            disabled={!canManage}
                                            checked={Boolean(row.is_open)}
                                            onChange={(e) => updateHourRow(idx, { is_open: e.target.checked })}
                                            className="h-4 w-4 accent-spa-primary"
                                        />
                                        <span>{DOW_LABELS[row.day_of_week]}</span>
                                    </label>
                                    {row.is_open ? (
                                        <div className="flex items-center gap-2 text-xs">
                                            <input
                                                type="time"
                                                disabled={!canManage}
                                                value={row.open_time}
                                                onChange={(e) => updateHourRow(idx, { open_time: e.target.value })}
                                                className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-1.5"
                                            />
                                            <span className="text-spa-muted">đến</span>
                                            <input
                                                type="time"
                                                disabled={!canManage}
                                                value={row.close_time}
                                                onChange={(e) => updateHourRow(idx, { close_time: e.target.value })}
                                                className="rounded-lg border border-spa-border bg-spa-cream px-2.5 py-1.5"
                                            />
                                        </div>
                                    ) : (
                                        <span className="text-xs text-spa-muted">Đóng cửa</span>
                                    )}
                                </div>
                            ))}
                        </div>
                        {canManage && (
                            <div className="flex justify-end">
                                <button
                                    type="submit"
                                    disabled={hoursForm.processing}
                                    className="rounded-xl bg-spa-primary px-5 py-2 text-sm font-semibold text-white disabled:opacity-60"
                                >
                                    {hoursForm.processing ? 'Đang lưu...' : 'Lưu giờ mở cửa'}
                                </button>
                            </div>
                        )}
                    </form>
                )}

                {tab === 'timeoffs' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                        {canManage && (
                            <form onSubmit={submitTimeOff} noValidate className="theme-card p-5 space-y-3.5 lg:col-span-5 text-sm">
                                <h2 className="font-serif text-base font-bold text-spa-ink">Thêm lịch nghỉ / lễ</h2>
                                <p className="text-xs text-spa-muted">Nhập theo múi giờ {timezone} (GMT+7).</p>
                                <div>
                                    <label htmlFor="off_staff" className="block text-xs font-semibold mb-1">Phạm vi</label>
                                    <select
                                        id="off_staff"
                                        value={timeOffForm.data.staff_profile_id}
                                        onChange={(e) => timeOffForm.setData('staff_profile_id', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    >
                                        <option value="">Toàn tiệm (nghỉ lễ)</option>
                                        {staffProfiles.map((st) => (
                                            <option key={st.id} value={st.id}>{st.name}</option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="off_start" className="block text-xs font-semibold mb-1">Bắt đầu *</label>
                                    <input
                                        id="off_start"
                                        type="datetime-local"
                                        value={timeOffForm.data.start_at}
                                        onChange={(e) => timeOffForm.setData('start_at', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="off_end" className="block text-xs font-semibold mb-1">Kết thúc *</label>
                                    <input
                                        id="off_end"
                                        type="datetime-local"
                                        value={timeOffForm.data.end_at}
                                        onChange={(e) => timeOffForm.setData('end_at', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                    {timeOffForm.errors.end_at && <p role="alert" className="mt-1 text-xs text-red-700">{timeOffForm.errors.end_at}</p>}
                                </div>
                                <div>
                                    <label htmlFor="off_reason" className="block text-xs font-semibold mb-1">Lý do</label>
                                    <input
                                        id="off_reason"
                                        type="text"
                                        value={timeOffForm.data.reason}
                                        onChange={(e) => timeOffForm.setData('reason', e.target.value)}
                                        placeholder="Nghỉ lễ, đào tạo..."
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2 text-sm"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={timeOffForm.processing}
                                    className="w-full rounded-xl bg-spa-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                                >
                                    {timeOffForm.processing ? 'Đang thêm...' : 'Thêm lịch nghỉ'}
                                </button>
                            </form>
                        )}

                        <div className={`theme-card p-5 ${canManage ? 'lg:col-span-7' : 'lg:col-span-12'}`}>
                            <h2 className="font-serif text-base font-bold text-spa-ink mb-3">Danh sách lịch nghỉ</h2>
                            {timeOffs.length === 0 ? (
                                <p className="py-6 text-center text-sm text-spa-muted">Chưa có lịch nghỉ nào.</p>
                            ) : (
                                <ul className="divide-y divide-spa-border text-sm">
                                    {timeOffs.map((off) => (
                                        <li key={off.id} className="py-3 flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <div className="font-semibold text-spa-ink">
                                                    {off.staff_name ? off.staff_name : 'Toàn tiệm (Nghỉ lễ)'}
                                                </div>
                                                <div className="text-xs text-spa-muted tabular-nums">
                                                    {off.start_at_local} → {off.end_at_local}
                                                </div>
                                                {off.reason && <div className="text-xs text-spa-ink/80 mt-0.5">{off.reason}</div>}
                                            </div>
                                            {canManage && (
                                                <button
                                                    type="button"
                                                    onClick={() => setConfirmDeleteOff(off)}
                                                    className="rounded-lg border border-spa-border px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50"
                                                >
                                                    Xóa
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </div>
                )}
            </div>

            {/* Staff Create/Edit Modal */}
            {staffModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label={staffModal.mode === 'create' ? 'Thêm chuyên viên' : 'Sửa chuyên viên'}>
                    <div className="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-spa-border bg-spa-surface p-5 shadow-xl">
                        <h2 className="font-serif text-lg font-bold text-spa-ink">
                            {staffModal.mode === 'create' ? 'Thêm chuyên viên' : `Cập nhật: ${staffModal.staff.name}`}
                        </h2>
                        <form onSubmit={submitStaff} noValidate className="mt-4 space-y-3.5 text-sm">
                            <div className="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label htmlFor="sp_name" className="block text-xs font-semibold mb-1">Họ tên *</label>
                                    <input
                                        id="sp_name"
                                        type="text"
                                        value={staffForm.data.name}
                                        onChange={(e) => staffForm.setData('name', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2"
                                    />
                                    {staffForm.errors.name && <p role="alert" className="mt-1 text-xs text-red-700">{staffForm.errors.name}</p>}
                                </div>
                                <div>
                                    <label htmlFor="sp_role" className="block text-xs font-semibold mb-1">Chức danh</label>
                                    <input
                                        id="sp_role"
                                        type="text"
                                        value={staffForm.data.role_title}
                                        onChange={(e) => staffForm.setData('role_title', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2"
                                    />
                                </div>
                            </div>
                            <div className="grid sm:grid-cols-3 gap-3">
                                <div className="sm:col-span-2">
                                    <label htmlFor="sp_phone" className="block text-xs font-semibold mb-1">SĐT nội bộ (ẩn trên trang chủ)</label>
                                    <input
                                        id="sp_phone"
                                        type="tel"
                                        value={staffForm.data.phone}
                                        onChange={(e) => staffForm.setData('phone', e.target.value)}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="sp_init" className="block text-xs font-semibold mb-1">Chữ tắt</label>
                                    <input
                                        id="sp_init"
                                        type="text"
                                        maxLength={4}
                                        value={staffForm.data.initials}
                                        onChange={(e) => staffForm.setData('initials', e.target.value.toUpperCase())}
                                        className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2"
                                    />
                                </div>
                            </div>
                            <div>
                                <label htmlFor="sp_user" className="block text-xs font-semibold mb-1">Liên kết tài khoản quản trị (tùy chọn)</label>
                                <select
                                    id="sp_user"
                                    value={staffForm.data.user_id}
                                    onChange={(e) => staffForm.setData('user_id', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2"
                                >
                                    <option value="">Chưa liên kết</option>
                                    {linkableUsers.map((u) => (
                                        <option key={u.id} value={u.id}>{u.label}</option>
                                    ))}
                                </select>
                                {staffForm.errors.user_id && <p role="alert" className="mt-1 text-xs text-red-700">{staffForm.errors.user_id}</p>}
                            </div>
                            <div>
                                <label htmlFor="sp_bio" className="block text-xs font-semibold mb-1">Giới thiệu ngắn</label>
                                <textarea
                                    id="sp_bio"
                                    rows={2}
                                    value={staffForm.data.bio}
                                    onChange={(e) => staffForm.setData('bio', e.target.value)}
                                    className="w-full rounded-lg border border-spa-border bg-spa-cream px-3 py-2"
                                />
                            </div>
                            <div>
                                <span className="block text-xs font-semibold mb-1.5">Dịch vụ đảm nhận</span>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-40 overflow-y-auto rounded-lg border border-spa-border bg-spa-cream/60 p-3">
                                    {services.map((svc) => (
                                        <label key={svc.id} className="flex items-center gap-2 text-xs cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={(staffForm.data.service_ids || []).includes(svc.id)}
                                                onChange={() => toggleServiceSelection(svc.id)}
                                                className="h-4 w-4 accent-spa-primary"
                                            />
                                            <span className="truncate">{svc.name}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <button type="button" onClick={() => setStaffModal(null)} className="rounded-lg border border-spa-border px-4 py-2 text-sm">
                                    Hủy
                                </button>
                                <button type="submit" disabled={staffForm.processing} className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-60">
                                    {staffForm.processing ? 'Đang lưu...' : 'Lưu'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Schedule Modal */}
            {scheduleModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label={`Ca làm việc ${scheduleModal.name}`}>
                    <div className="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl border border-spa-border bg-spa-surface p-5 shadow-xl">
                        <h2 className="font-serif text-lg font-bold text-spa-ink">Ca làm việc: {scheduleModal.name}</h2>
                        {scheduleForm.errors.schedules && <p role="alert" className="mt-2 text-xs text-red-700">{scheduleForm.errors.schedules}</p>}
                        <form onSubmit={submitSchedules} className="mt-4 divide-y divide-spa-border text-xs">
                            {scheduleForm.data.schedules.map((row, idx) => (
                                <div key={row.day_of_week} className="py-2.5 flex flex-wrap items-center gap-2">
                                    <label className="flex items-center gap-2 w-28 font-semibold">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(row.is_working)}
                                            onChange={(e) => updateScheduleRow(idx, { is_working: e.target.checked })}
                                            className="h-4 w-4 accent-spa-primary"
                                        />
                                        <span>{DOW_LABELS[row.day_of_week]}</span>
                                    </label>
                                    {row.is_working ? (
                                        <>
                                            <input type="time" value={row.start_time} onChange={(e) => updateScheduleRow(idx, { start_time: e.target.value })} className="rounded border border-spa-border bg-spa-cream px-2 py-1" />
                                            <span>–</span>
                                            <input type="time" value={row.end_time} onChange={(e) => updateScheduleRow(idx, { end_time: e.target.value })} className="rounded border border-spa-border bg-spa-cream px-2 py-1" />
                                            <span className="ml-2 text-spa-muted">Nghỉ:</span>
                                            <input type="time" value={row.break_start_time} onChange={(e) => updateScheduleRow(idx, { break_start_time: e.target.value })} className="rounded border border-spa-border bg-spa-cream px-2 py-1" />
                                            <span>–</span>
                                            <input type="time" value={row.break_end_time} onChange={(e) => updateScheduleRow(idx, { break_end_time: e.target.value })} className="rounded border border-spa-border bg-spa-cream px-2 py-1" />
                                        </>
                                    ) : (
                                        <span className="text-spa-muted">Nghỉ</span>
                                    )}
                                </div>
                            ))}
                            <div className="pt-4 flex justify-end gap-2">
                                <button type="button" onClick={() => setScheduleModal(null)} className="rounded-lg border border-spa-border px-4 py-2 text-sm">
                                    Hủy
                                </button>
                                <button type="submit" disabled={scheduleForm.processing} className="rounded-lg bg-spa-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-60">
                                    {scheduleForm.processing ? 'Đang lưu...' : 'Lưu ca làm'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Delete TimeOff Confirm Modal */}
            {confirmDeleteOff && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-spa-ink/50 p-4" role="dialog" aria-modal="true" aria-label="Xóa lịch nghỉ">
                    <div className="w-full max-w-sm rounded-2xl border border-spa-border bg-spa-surface p-5 shadow-xl space-y-4">
                        <h2 className="font-serif text-base font-bold text-spa-ink">Xóa lịch nghỉ?</h2>
                        <p className="text-xs text-spa-muted">Các khung giờ bị chặn bởi lịch nghỉ này sẽ mở đặt lịch trở lại.</p>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setConfirmDeleteOff(null)} className="rounded-lg border border-spa-border px-3.5 py-1.5 text-sm">
                                Hủy
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    router.delete(`/admin/time-offs/${confirmDeleteOff.id}`, {
                                        preserveScroll: true,
                                        onFinish: () => setConfirmDeleteOff(null),
                                    });
                                }}
                                className="rounded-lg bg-red-700 px-3.5 py-1.5 text-sm font-semibold text-white"
                            >
                                Xóa
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
