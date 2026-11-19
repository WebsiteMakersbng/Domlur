// Domlur.com logo lockup: a map-pin mark with a small skyline inside, the
// "Domlur.com" wordmark (navy + orange ".com") and the "Your Local Guide"
// tagline. Pure SVG/text so it stays crisp at any size and needs no image.

export function BrandMark({ className = 'h-11 w-11' }: { className?: string }) {
  return (
    <svg viewBox="0 0 48 56" className={className} aria-hidden>
      <path
        d="M24 2C12.4 2 3 11.2 3 22.6 3 37.4 24 54 24 54s21-16.6 21-31.4C45 11.2 35.6 2 24 2Z"
        fill="#0b3d91"
      />
      <circle cx="24" cy="22" r="14.5" fill="#ffffff" />
      {/* skyline */}
      <rect x="14" y="20" width="5" height="12" rx="0.6" fill="#0b3d91" />
      <rect x="20.5" y="13" width="7" height="19" rx="0.6" fill="#f26b1d" />
      <rect x="29" y="17" width="5" height="15" rx="0.6" fill="#0b3d91" />
      <path d="M22 16h1.5M24.5 16H26M22 19h1.5M24.5 19H26M22 22h1.5M24.5 22H26" stroke="#fff" strokeWidth="1" />
      <path d="M11 32h26" stroke="#0b3d91" strokeWidth="1.6" strokeLinecap="round" />
    </svg>
  );
}

export function BrandLogo({ inverted = false, compact = false }: { inverted?: boolean; compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <BrandMark className={compact ? 'h-9 w-8' : 'h-11 w-10'} />
      <span className="flex flex-col leading-none">
        <span className={`font-extrabold tracking-tight ${compact ? 'text-xl' : 'text-2xl'}`}>
          <span className={inverted ? 'text-white' : 'text-brand-navy'}>Domlur</span>
          <span className="text-brand-amber">.com</span>
        </span>
        <span className={`mt-1 text-[11px] font-medium ${inverted ? 'text-white/70' : 'text-brand-navy/80'}`}>
          Your Local Guide
        </span>
      </span>
    </span>
  );
}
