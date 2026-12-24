import { useEffect, useState } from 'react';

const SLIDES = [
    ['Chậm lại một chút, để cơ thể được nghỉ', 'Không gian yên tĩnh, hương thảo mộc và đôi tay chăm sóc tận tâm.'],
    ['Chăm sóc sắc đẹp', 'Nơi vẻ đẹp của bạn được nâng niu mỗi ngày.'],
    ['Thư giãn trọn vẹn', 'Chọn liệu trình và giờ hẹn phù hợp chỉ trong vài bước.'],
];

export default function HeroSlider() {
    const [slideIdx, setSlideIdx] = useState(0);

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined;
        const timer = window.setInterval(() => setSlideIdx((i) => (i + 1) % SLIDES.length), 5500);
        return () => window.clearInterval(timer);
    }, []);

    const jump = (i) => setSlideIdx((i + SLIDES.length) % SLIDES.length);
    const scrollTo = (id) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    return (
        <section className="slider slider-intro" aria-label="Banner giới thiệu" aria-roledescription="carousel">
            {SLIDES.map(([title, text], i) => (
                <div key={title} className={`slide ${i === slideIdx ? 'is-active' : ''}`} inert={i !== slideIdx ? true : undefined}>
                    <div className={`slide-bg bg-${i}`} />
                    <div className="slide-body">
                        <h2 className="theme-heading slide-title">{title}</h2>
                        <p className="slide-text">{text}</p>
                        <div className="slide-actions">
                            <button type="button" className="slide-btn focus-ring" onClick={() => scrollTo('sec-services')}>
                                Xem dịch vụ
                            </button>
                            <button type="button" className="slide-btn focus-ring" onClick={() => scrollTo('sec-date')}>
                                Đặt lịch ngay
                            </button>
                        </div>
                    </div>
                </div>
            ))}
            <button type="button" className="slide-arrow prev focus-ring" onClick={() => jump(slideIdx - 1)} aria-label="Slide trước">‹</button>
            <button type="button" className="slide-arrow next focus-ring" onClick={() => jump(slideIdx + 1)} aria-label="Slide sau">›</button>
            <div className="slide-dots">
                {SLIDES.map((_, i) => (
                    <button
                        key={i}
                        type="button"
                        className={`focus-ring ${i === slideIdx ? 'is-active' : ''}`}
                        onClick={() => jump(i)}
                        aria-label={`Slide ${i + 1}`}
                    />
                ))}
            </div>
        </section>
    );
}