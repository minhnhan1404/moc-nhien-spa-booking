export default function InputError({ id, message, className = '' }) {
    if (!message) {
        return null;
    }

    return (
        <p
            id={id}
            role="alert"
            className={`mt-1.5 flex items-start gap-1.5 text-sm font-medium text-spa-danger ${className}`}
        >
            <svg
                className="mt-0.5 h-4 w-4 shrink-0"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.75"
                aria-hidden="true"
            >
                <circle cx="12" cy="12" r="9" />
                <path d="M12 8v5M12 16h.01" strokeLinecap="round" />
            </svg>
            <span>{message}</span>
        </p>
    );
}
