const VARIANT_CLASSES = {
    primary: 'bg-spa-primary text-white hover:bg-spa-primary-hover border border-transparent',
    secondary: 'bg-spa-surface text-spa-ink hover:bg-spa-sand border border-spa-border',
    ghost: 'bg-transparent text-spa-ink hover:bg-spa-sand border border-transparent',
    danger: 'bg-spa-danger text-white hover:bg-red-900 border border-transparent',
};

const SIZE_CLASSES = {
    sm: 'px-3 py-2 text-sm min-h-[36px]',
    md: 'px-4 py-2.5 text-sm min-h-[44px]',
    lg: 'px-6 py-3 text-base min-h-[48px]',
};

export default function Button({
    type = 'button',
    variant = 'primary',
    size = 'md',
    className = '',
    disabled = false,
    children,
    ...props
}) {
    return (
        <button
            type={type}
            disabled={disabled}
            className={`inline-flex items-center justify-center gap-2 rounded-lg font-medium transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spa-primary disabled:cursor-not-allowed disabled:opacity-50 ${VARIANT_CLASSES[variant] ?? VARIANT_CLASSES.primary} ${SIZE_CLASSES[size] ?? SIZE_CLASSES.md} ${className}`}
            {...props}
        >
            {children}
        </button>
    );
}
