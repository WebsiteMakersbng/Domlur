import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Heart, MapPin, type LucideIcon } from 'lucide-react';

/** The listing card shared by category results and the home page's featured row: photo, price, name, area and key facts. */
export function ResultCard({ href, title, location, facts, price, kicker, photo, icon: Icon, heading: Heading = 'h2', saved, compare, list = false, className = '' }: {
  href: string;
  title: string;
  location: string;
  facts: string;
  price: { amount: string; unit: string } | null;
  /** Shown in the price's place when there is no price, so titles in one row stay level. */
  kicker?: string;
  photo: { src: string; alt: string } | null;
  icon: LucideIcon;
  heading?: 'h2' | 'h3';
  /** The save (heart) button. `noun` names the thing in its label. */
  saved?: { on: boolean; toggle: () => void; noun: string };
  compare?: ReactNode;
  list?: boolean;
  className?: string;
}) {
  return (
    <li className={`relative flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm ${list ? 'sm:grid sm:grid-cols-[14rem_minmax(0,1fr)]' : ''} ${className}`}>
      <div className={`relative grid shrink-0 place-items-center bg-gradient-to-br from-brand-navy-soft to-brand-amber-soft text-brand-navy ${list ? 'min-h-36' : 'aspect-[5/3]'}`}>
        {photo ? <img src={photo.src} alt={photo.alt} loading="lazy" className="absolute inset-0 h-full w-full object-cover" />
          : <Icon size={56} strokeWidth={1.4} aria-hidden className="opacity-70" />}
        {saved && <button type="button" aria-label={saved.on ? `Remove saved ${saved.noun}` : `Save ${saved.noun}`} aria-pressed={saved.on} onClick={saved.toggle}
          className="absolute right-3 top-3 grid h-10 w-10 place-items-center rounded-xl bg-white shadow"><Heart size={19} className={saved.on ? 'fill-brand-navy text-brand-navy' : ''} aria-hidden /></button>}
      </div>
      <div className="flex min-w-0 flex-1 flex-col px-4 pb-1 pt-2.5">
        <Link to={href} className="block focus-visible:outline-2 focus-visible:outline-brand-navy">
          {price ? <span className="block text-lg font-extrabold leading-tight">{price.amount} {price.unit && <span className="text-xs font-normal">{price.unit}</span>}</span>
            : kicker && <span className="block truncate text-sm font-semibold leading-[1.4] text-slate-600">{kicker}</span>}
          <Heading className="mt-1 text-base font-extrabold">{title}</Heading>
          <span className="mt-1 flex items-center gap-1.5 text-sm text-slate-700"><MapPin size={15} aria-hidden className="shrink-0" /> <span className="truncate">{location}</span></span>
          <span className="mt-1.5 block truncate text-sm text-slate-700">{facts}</span>
        </Link>
        <div className="mt-auto pt-2">
          <div className="flex items-center justify-between gap-2 border-t border-slate-200">
            {compare}
            <Link to={href} className="ml-auto flex min-h-9 items-center gap-1.5 text-sm font-bold text-brand-navy">
              View details <ArrowRight size={16} aria-hidden />
            </Link>
          </div>
        </div>
      </div>
    </li>
  );
}
