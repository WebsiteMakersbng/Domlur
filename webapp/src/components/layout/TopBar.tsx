import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, House, Landmark, MapPin, Search, Sparkles, Store, type LucideIcon } from 'lucide-react';
import { HeaderHelp } from '@/components/layout/HeaderHelp';
import { MARKETPLACE_ENABLED } from '@/lib/flags';

const MESSAGES: { text: string; to: string; icon: LucideIcon }[] = [
  { text: 'Find homes, food and services near you', to: MARKETPLACE_ENABLED ? '/directory' : '/browse', icon: Search },
  { text: 'Explore the history and places of Domlur', to: '/about/history', icon: Landmark },
  { text: 'Own a business? Get listed on Domlur.com', to: MARKETPLACE_ENABLED ? '/vendor' : '/become-pm', icon: Store },
];
const SHOW_MS = 4500;
/** After this many changes the line rests on the first message, so it never moves forever beside something being read. */
const CHANGES = MESSAGES.length * 3;

/** One short message at a time, rolling upwards. It waits while the pointer or keyboard focus is on it. */
function Messages() {
  const [step, setStep] = useState(0);
  const [held, setHeld] = useState(false);
  useEffect(() => {
    if (held || step >= CHANGES || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const timer = window.setTimeout(() => setStep((s) => s + 1), SHOW_MS);
    return () => window.clearTimeout(timer);
  }, [step, held]);
  const { text, to, icon: Icon } = MESSAGES[step % MESSAGES.length];
  return (
    <div className="hidden h-full min-w-0 flex-1 justify-center overflow-hidden lg:flex"
      onMouseEnter={() => setHeld(true)} onMouseLeave={() => setHeld(false)} onFocus={() => setHeld(true)} onBlur={() => setHeld(false)}>
      <Link to={to} className="group flex items-center rounded focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white">
        <span key={step} className={`flex items-center gap-2 whitespace-nowrap ${step ? 'animate-roll' : ''}`}>
          <Icon size={15} aria-hidden className="text-orange-400" /> {text}
          <ArrowRight size={14} aria-hidden className="transition-transform duration-300 ease-soft group-hover:translate-x-1" />
        </span>
      </Link>
    </div>
  );
}

/** The slim bar above the header. It is exactly h-9: the header's negative sticky offset relies on that height. */
export function TopBar() {
  return (
    <div className="relative isolate overflow-hidden bg-gradient-to-r from-brand-navy-dark via-brand-navy to-brand-navy-dark text-white">
      <span aria-hidden className="pointer-events-none absolute inset-y-0 left-0 -z-10 w-1/3 -translate-x-full animate-sheen bg-gradient-to-r from-transparent via-white/15 to-transparent" />
      <div className="mx-auto flex h-9 max-w-7xl items-center justify-between gap-4 px-4 text-xs font-medium sm:px-6 sm:text-sm lg:px-8">
        <span className="group inline-flex shrink-0 items-center gap-2">
          <span aria-hidden className="relative grid h-5 w-5 place-items-center">
            <span className="absolute inset-0 animate-radar rounded-full bg-orange-400/60" />
            <MapPin size={16} className="relative fill-orange-400/25 text-orange-400 transition-transform duration-300 ease-soft group-hover:-translate-y-0.5 group-hover:scale-110" />
          </span>
          Bengaluru, Karnataka
        </span>
        <Messages />
        <div className="flex shrink-0 items-center gap-2 md:gap-4">
          <HeaderHelp />
          <Link to="/about" className="topbar-link group hidden items-center gap-1.5 md:inline-flex">
            <Sparkles size={14} aria-hidden className="text-orange-400 transition-transform duration-500 ease-soft group-hover:rotate-90 group-hover:scale-125" /> About Domlur
          </Link>
          <Link to="/become-pm" className="group hidden h-7 items-center gap-1.5 rounded-full border border-white/30 bg-white/10 px-3 transition duration-300 ease-soft hover:border-brand-amber hover:bg-brand-amber hover:shadow-md active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-white md:inline-flex">
            <House size={14} aria-hidden className="transition-transform duration-300 ease-soft group-hover:-translate-y-0.5" /> List Your Property
          </Link>
        </div>
      </div>
    </div>
  );
}
