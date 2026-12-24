import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import Badge from '../../Components/UI/Badge';

const SUMMARY_CARDS = [
    { label: 'Lịch hẹn hôm nay', value: '—', note: 'Nối dữ liệu ở P3 / P6' },
    { label: 'Đang chờ đặt cọc', value: '—', note: 'Nối dữ liệu ở P4' },
    { label: 'Tổng cọc đã thu', value: '—', note: 'Sổ cái append-only P4' },
];

export default function Dashboard() {
    const { business, auth } = usePage().props;

    return (
        <AdminLayout title="Tổng quan quản trị">
            <Head title="Tổng quan quản trị" />

            <div className="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <strong>Lưu ý bảo mật:</strong> Route <code>/admin</code> đang mở tạm để kiểm tra{' '}
                <code>AdminLayout</code>. Bắt buộc khóa bằng đăng nhập và phân quyền ở{' '}
                <strong>P1-01</strong>.
            </div>

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {SUMMARY_CARDS.map((card) => (
                    <div
                        key={card.label}
                        className="rounded-2xl border border-spa-border bg-spa-surface p-5"
                    >
                        <p className="text-sm font-medium text-spa-muted">{card.label}</p>
                        <p className="mt-2 font-serif text-3xl font-semibold text-spa-ink">
                            {card.value}
                        </p>
                        <p className="mt-2 text-xs text-spa-muted">{card.note}</p>
                    </div>
                ))}
            </div>

            <section className="mt-6 rounded-2xl border border-spa-border bg-spa-surface p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="font-serif text-lg font-semibold text-spa-ink">
                        Dữ liệu chia sẻ từ HandleInertiaRequests
                    </h2>
                    <Badge tone="success">Shared Props OK</Badge>
                </div>
                <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                    <div className="rounded-xl bg-spa-sand/60 p-3">
                        <dt className="text-spa-muted">Tên cửa hàng</dt>
                        <dd className="mt-1 font-medium text-spa-ink">{business?.name}</dd>
                    </div>
                    <div className="rounded-xl bg-spa-sand/60 p-3">
                        <dt className="text-spa-muted">Múi giờ</dt>
                        <dd className="mt-1 font-medium text-spa-ink">{business?.timezone}</dd>
                    </div>
                    <div className="rounded-xl bg-spa-sand/60 p-3">
                        <dt className="text-spa-muted">Người dùng hiện tại</dt>
                        <dd className="mt-1 font-medium text-spa-ink">
                            {auth?.user ? auth.user.email : 'null (chưa làm auth)'}
                        </dd>
                    </div>
                </dl>
            </section>
        </AdminLayout>
    );
}
