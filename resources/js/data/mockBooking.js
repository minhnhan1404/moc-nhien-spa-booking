export const BUSINESS_MOCK = {
    name: 'Mộc Nhiên Spa',
    tagline: 'Dưỡng Sinh Thảo Mộc & Trị Liệu Phục Hồi',
    timezone: 'Asia/Ho_Chi_Minh (GMT+7)',
    policy: 'Hủy ≥ 24h hoàn 100% cọc · 6h–24h hoàn 50% · < 6h không hoàn cọc',
};

export const SERVICES_MOCK = [
    { id: 'p1', name: 'Gội Đầu Dưỡng Sinh Thảo Mộc', desc: 'Nước bồ kết sả gừng tươi, massage ấn huyệt thư giãn đầu vai.', duration: 60, buffer: 15, price: 350000, depositType: 'fixed', depositValue: 100000 },
    { id: 'p2', name: 'Trị Liệu Cổ Vai Gáy 75p', desc: 'Đá nóng bazan và tinh dầu gừng ấm giúp giải tỏa căng cơ.', duration: 75, buffer: 15, price: 520000, depositType: 'percent', depositValue: 30 },
    { id: 'p3', name: 'Chăm Sóc Da Phục Hồi', desc: 'Làm sạch dịu nhẹ, cấp ẩm chuyên sâu và mặt nạ sinh học.', duration: 90, buffer: 20, price: 780000, depositType: 'fixed', depositValue: 250000 },
];

export const STAFF_MOCK = [
    { id: 'ps1', name: 'Ngọc Hân', role: 'Chuyên viên Trị liệu', initials: 'NH' },
    { id: 'ps2', name: 'Mai Phương', role: 'KTV Chăm sóc da', initials: 'MP' },
    { id: 'any', name: 'Bất kỳ chuyên viên nào', role: 'Tự động xếp phòng yên tĩnh', initials: 'BK' },
];

export const UPCOMING_DATES = [
    { key: '2026-12-24', dow: 'T5', day: '24/12', label: 'Hôm nay' },
    { key: '2026-12-25', dow: 'T6', day: '25/12', label: 'Thứ 6' },
    { key: '2026-12-26', dow: 'T7', day: '26/12', label: 'Thứ 7' },
    { key: '2026-12-27', dow: 'CN', day: '27/12', label: 'Chủ nhật' },
    { key: '2026-12-28', dow: 'T2', day: '28/12', label: 'Thứ 2' },
    { key: '2026-12-29', dow: 'T3', day: '29/12', label: 'Thứ 3' },
    { key: '2026-12-30', dow: 'T4', day: '30/12', label: 'Thứ 4' },
];

export function getSlotsForDate(dateKey) {
    const baseTimes = ['08:30', '09:30', '10:30', '11:30', '13:30', '14:00', '15:00', '16:00', '17:00', '18:30'];
    const dayNum = parseInt(dateKey.split('-')[2], 10);
    return baseTimes.map((t, idx) => {
        const [hh, mm] = t.split(':').map(Number);
        const utcH = (hh - 7 + 24) % 24;
        const utc = `${String(utcH).padStart(2, '0')}:${String(mm).padStart(2, '0')}`;
        let status = 'available';
        if ((idx + dayNum) % 5 === 1) status = 'held';
        if ((idx + dayNum) % 4 === 2) status = 'booked';
        return { time: t, utc, status };
    });
}

export const formatVND = (amount) => `${String(amount).replace(/\B(?=(\d{3})+(?!\d))/g, '.')}đ`;
export const computeDeposit = (service) =>
    service.depositType === 'percent' ? Math.round((service.price * service.depositValue) / 100) : service.depositValue;
export const formatDepositLabel = (service) =>
    service.depositType === 'percent'
        ? `Cọc ${service.depositValue}% (${formatVND(computeDeposit(service))})`
        : `Cọc ${formatVND(service.depositValue)}`;