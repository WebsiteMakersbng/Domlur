// Domlur.com logo, exactly as in the brand guideline PDF: the pin mark, the "Domlur.com" wordmark and the
// "Your Local Business Growth Partner" tagline, as the guideline's own vector artwork (extracted, not redrawn).
// Two files ship because the guideline draws it on white (navy wordmark) and on navy (white wordmark) separately.
import logo from '@/assets/brand/domlur-logo.svg';
import logoInverse from '@/assets/brand/domlur-logo-inverse.svg';
import markLight from '@/assets/brand/domlur-mark.svg';
import markInverse from '@/assets/brand/domlur-mark-inverse.svg';

export function BrandMark({ className = 'h-11 w-auto', inverted = false }: { className?: string; inverted?: boolean }) {
  return <img src={inverted ? markInverse : markLight} alt="" aria-hidden className={`shrink-0 ${className}`} />;
}

export function BrandLogo({ inverted = false, compact = false }: { inverted?: boolean; compact?: boolean }) {
  return (
    <img src={inverted ? logoInverse : logo} alt="Domlur.com, Your Local Business Growth Partner" width={compact ? 193 : 242} height={compact ? 64 : 80}
      className={`w-auto max-w-none ${compact ? 'h-16' : 'h-12 sm:h-16 max-[379px]:h-10'}`} />
  );
}
