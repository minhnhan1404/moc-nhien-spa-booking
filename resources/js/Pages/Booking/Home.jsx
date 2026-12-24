import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import Badge from '../../Components/UI/Badge';
import Button from '../../Components/UI/Button';
import InputError from '../../Components/UI/InputError';
import Modal from '../../Components/UI/Modal';

const PREVIEW_SERVICES = [
    {
        name: 'Gội đầu dưỡng sinh thảo mộc',
        duration: '60 phút',
        price: '280.000đ',
        deposit: 'Cọc 100.000đ',
    },
    {
        name: 'Massage cổ vai gáy chuyên sâu',
        duration: '75 phút',
        price: '420.000đ',
        deposit: 'Cọc 150.000đ',
    },
    {
        name: 'Chăm sóc da mặt cấp ẩm phục hồi',
        duration: '90 phút',
        price: '550.000đ',
        deposit: 'Cọc 30%',
    },
];

export default function Home() {
    const [demoModalOpen, setDemoModalOpen] = useState(false);

    return (
        <PublicLayout>
            <Head title="Đặt lịch thư giãn" />

            <section className="rounded-3xl border border-spa-border bg-spa-sand/60 px-6 py-10 sm:px-10 sm:py-14">
                <Badge tone="accent">Khung giao diện P0-04</Badge>
                <h1 className="mt-4 max-w-2xl font-serif text-3xl font-semibold leading-tight text-spa-ink sm:text-4xl">
                    Không gian an yên, đặt lịch chọn đúng kỹ thuật viên và khung giờ trống.
                </h1>
                <p className="mt-4 max-w-xl text-base leading-relaxed text-spa-muted">
                    Trang mẫu xác nhận cầu nối Laravel 12 + React 19 + Inertia v3 hoạt động ổn định. Luồng chọn slot trống và giữ chỗ đặt cọc sẽ được nối dữ liệu thật từ Phase 1–4.
                </p>
                <div className="mt-7 flex flex-wrap gap-3">
                    <Button size="lg" onClick={() => setDemoModalOpen(true)}>
                        Xem thử modal đặt lịch
                    </Button>
                    <Link
                        href="/admin"
                        className="inline-flex min-h-[48px] items-center justify-center rounded-lg border border-spa-border bg-spa-surface px-6 py-3 text-base font-medium text-spa-ink transition-colors hover:bg-spa-sand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                    >
                        Mở khu quản trị
                    </Link>
                </div>
            </section>

            <section id="dich-vu" className="mt-12 scroll-mt-24">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 className="font-serif text-2xl font-semibold text-spa-ink">
                            Dịch vụ tiêu biểu
                        </h2>
                        <p className="mt-1 text-sm text-spa-muted">
                            Dữ liệu tĩnh minh họa bố cục — sẽ thay bằng bảng services ở P1-03.
                        </p>
                    </div>
                    <Badge tone="neutral">Dữ liệu mẫu</Badge>
                </div>

                <div className="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    {PREVIEW_SERVICES.map((service) => (
                        <article
                            key={service.name}
                            className="flex flex-col justify-between rounded-2xl border border-spa-border bg-spa-surface p-5 shadow-xs"
                        >
                            <div>
                                <h3 className="font-serif text-lg font-semibold text-spa-ink">
                                    {service.name}
                                </h3>
                                <p className="mt-2 text-sm text-spa-muted">
                                    Thời lượng: {service.duration}
                                </p>
                            </div>
                            <div className="mt-5 flex items-center justify-between gap-2 border-t border-spa-border pt-4">
                                <span className="text-base font-semibold text-spa-primary">
                                    {service.price}
                                </span>
                                <Badge tone="success">{service.deposit}</Badge>
                            </div>
                        </article>
                    ))}
                </div>
            </section>

            <section className="mt-12 rounded-2xl border border-spa-border bg-spa-surface p-5 sm:p-6">
                <h2 className="font-serif text-lg font-semibold text-spa-ink">
                    Kiểm tra nhanh UI gốc (Contrast & Trạng thái)
                </h2>
                <div className="mt-4 flex flex-wrap gap-2">
                    <Badge tone="neutral">Mặc định</Badge>
                    <Badge tone="success">Đã xác nhận</Badge>
                    <Badge tone="warning">Chờ cọc</Badge>
                    <Badge tone="danger">Đã hủy</Badge>
                    <Badge tone="accent">Giữ chỗ 15p</Badge>
                </div>
                <InputError message="Ví dụ thông báo lỗi validate từ Laravel useForm() (không chỉ dùng màu)." />
            </section>

            <Modal
                open={demoModalOpen}
                onClose={() => setDemoModalOpen(false)}
                title="Quy trình đặt lịch Mộc Yên Spa"
                footer={
                    <Button variant="secondary" onClick={() => setDemoModalOpen(false)}>
                        Đóng
                    </Button>
                }
            >
                <p>
                    Hộp thoại này kiểm tra khả năng khóa cuộn nền, đóng bằng phím{' '}
                    <strong>Escape</strong> hoặc bấm vùng nền tối xung quanh. Khi tới{' '}
                    <strong>P4-04</strong>, component Modal này sẽ được tái sử dụng cho luồng xác
                    nhận hủy và đổi lịch.
                </p>
            </Modal>
        </PublicLayout>
    );
}
