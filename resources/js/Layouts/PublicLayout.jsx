import BrandLogo from '@/Components/UI/BrandLogo';
import { BUSINESS_MOCK } from '@/data/mockBooking';

export default function PublicLayout({ children, onOpenLookup }) {
    return (
        <div data-theme="spa" className="preview-canvas min-h-screen flex flex-col">
            <header style={{ background: 'var(--surface)', borderBottom: '1px solid var(--border)' }}>
                <div className="max-w-6xl mx-auto px-4 sm:px-6 py-4 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3 min-w-0">
                        <span className="brand-mark inline-flex shrink-0 items-center justify-center rounded-lg">
                            <BrandLogo decorative />
                        </span>
                        <div className="min-w-0">
                            <h1 className="theme-heading text-lg sm:text-xl font-bold leading-tight truncate">{BUSINESS_MOCK.name}</h1>
                            <p className="text-xs truncate" style={{ color: 'var(--muted)' }}>{BUSINESS_MOCK.tagline}</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2 flex-wrap">
                        <span className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium" style={{ background: 'var(--elevated)', color: 'var(--muted)', border: '1px solid var(--border)' }}>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10" /><line x1="2" y1="12" x2="22" y2="12" /><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z" /></svg>
                            <span>{BUSINESS_MOCK.timezone}</span>
                        </span>
                        <button type="button" onClick={onOpenLookup} className="theme-btn-outline focus-ring inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8" /><line x1="21" y1="21" x2="16.65" y2="16.65" /></svg>
                            <span>Tra cứu lịch hẹn</span>
                        </button>
                    </div>
                </div>
            </header>

            <main className="flex-1 flex flex-col">{children}</main>

            <footer className="mt-auto border-t py-3 px-4 text-center" style={{ borderColor: 'var(--border)', color: 'var(--muted)' }}>
                <span className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-medium" style={{ background: 'var(--elevated)', border: '1px solid var(--border)' }}>
                    © {new Date().getFullYear()} {BUSINESS_MOCK.name} · {BUSINESS_MOCK.timezone}
                </span>
            </footer>
        </div>
    );
}