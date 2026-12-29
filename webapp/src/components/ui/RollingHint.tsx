import { useEffect, useState } from 'react';

const HINT_MS = 3200;

/**
 * The hint inside an empty search box, one suggestion at a time. It goes through the list twice, then rests on the first.
 * Place it right after an <input className="peer" placeholder=" "> in a relative box: the one-space placeholder is what
 * tells CSS the box is empty.
 */
export function RollingHint({ hints, className = '' }: { hints: string[]; className?: string }) {
  const [step, setStep] = useState(0);
  const last = hints.length * 2;
  useEffect(() => {
    if (step >= last || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const timer = window.setTimeout(() => setStep((n) => n + 1), HINT_MS);
    return () => window.clearTimeout(timer);
  }, [step, last]);
  return (
    <span aria-hidden className={`pointer-events-none absolute inset-0 hidden items-center overflow-hidden text-sm text-brand-charcoal-soft peer-placeholder-shown:flex ${className}`}>
      <span key={step} className={`truncate ${step ? 'animate-roll' : ''}`}>{hints[step % hints.length]}</span>
    </span>
  );
}
