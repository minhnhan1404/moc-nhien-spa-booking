const TONE_CLASSES = {
    neutral: 'bg-spa-sand text-spa-ink border-spa-border',
    success: 'bg-emerald-50 text-emerald-900 border-emerald-200',
    warning: 'bg-amber-50 text-amber-900 border-amber-200',
    danger: 'bg-red-50 text-red-900 border-red-200',
    accent: 'bg-orange-50 text-spa-accent border-orange-200',
};

export default function Badge({ tone = 'neutral', className = '', children }) {
    return (
        <span
            className={`inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-medium ${TONE_CLASSES[tone] ?? TONE_CLASSES.neutral} ${className}`}
        >
            {children}
        </span>
    );
}
