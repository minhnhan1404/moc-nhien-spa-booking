export default function BrandLogo({ decorative = false, className = '' }) {
    return (
        <img
            src="/images/logo-moc-nhien-2-con-dau.svg"
            alt={decorative ? '' : 'Logo Mộc Nhiên Spa'}
            aria-hidden={decorative || undefined}
            decoding="async"
            className={`seal object-contain ${className}`.trim()}
        />
    );
}