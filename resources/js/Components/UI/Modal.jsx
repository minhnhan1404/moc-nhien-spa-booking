import { useEffect, useId } from 'react';

export default function Modal({ open, onClose, title, children, footer = null }) {
    const titleId = useId();

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                onClose?.();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [open, onClose]);

    if (!open) {
        return null;
    }

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby={titleId}
        >
            <div
                className="fixed inset-0 bg-spa-ink/50"
                onClick={onClose}
                aria-hidden="true"
            />
            <div className="relative z-10 w-full max-w-lg rounded-2xl border border-spa-border bg-spa-surface shadow-xl">
                <div className="flex items-center justify-between gap-4 border-b border-spa-border px-5 py-4">
                    <h2 id={titleId} className="font-serif text-lg font-semibold text-spa-ink">
                        {title}
                    </h2>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Đóng hộp thoại"
                        className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-spa-muted transition-colors hover:bg-spa-sand hover:text-spa-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary"
                    >
                        <svg
                            className="h-5 w-5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="1.75"
                            aria-hidden="true"
                        >
                            <path d="M6 6l12 12M18 6L6 18" strokeLinecap="round" />
                        </svg>
                    </button>
                </div>

                <div className="px-5 py-4 text-sm leading-relaxed text-spa-ink">
                    {children}
                </div>

                {footer && (
                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-spa-border px-5 py-3">
                        {footer}
                    </div>
                )}
            </div>
        </div>
    );
}
