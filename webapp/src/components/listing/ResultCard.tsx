import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Heart, MapPin, type LucideIcon } from 'lucide-react';

/**
 * The listing card shared by category results, saved listings and the home page's featured row. The price tag sits half over
 * the photo and takes no room of its own, so names and areas line up across a row whether or not a listing has a price.
 */
export function ResultCard({ href, title, location, facts, price, kicker, photo, icon: Icon, heading: Heading = 'h2', saved, compare, list = false, className = '' }: {
  href: string;
  title: string;
  location: string;
  facts: string;
  price: { amount: string; unit: string } | null;
  /** The category, as a badge on the photo. For rows that mix categories. */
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
    <li className={`group relative flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition duration-300 ease-soft hover:-translate-y-1.5 hover:border-brand-navy/30 hover:shadow-xl ${list ? 'sm:grid sm:grid-cols-[14rem_minmax(0,1fr)]' : ''} ${className}`}>
      <div className={`relative grid shrink-0 place-items-center overflow-hidden bg-gradient-to-br from-brand-navy-soft to-brand-amber-soft text-brand-navy ${list ? 'min-h-36' : 'aspect-[5/3]'}`}>
        {photo ? <img src={photo.src} alt={photo.alt} loading="lazy" className="absolute inset-0 h-full w-full object-cover transition-transform duration-700 ease-soft group-hover:scale-110" />
          : <span className="grid h-20 w-20 place-items-center rounded-full bg-white/80 shadow-sm ring-1 ring-white transition-transform duration-500 ease-soft group-hover:scale-110"><Icon size={38} strokeWidth={1.5} aria-hidden /></span>}
        {/* A little shade so the badge and heart stand out on bright photos, and a sheen on hover. */}
        {photo && <span aria-hidden className="absolute inset-0 bg-gradient-to-b from-black/25 via-transparent to-black/15" />}
        <span aria-hidden className="absolute inset-y-0 left-0 w-1/2 -translate-x-[160%] skew-x-[-20deg] bg-gradient-to-r from-transparent via-white/40 to-transparent transition-transform duration-1000 ease-soft group-hover:translate-x-[260%]" />
        {kicker && <span className="absolute left-2.5 top-2.5 flex max-w-[calc(100%-4.5rem)] items-center gap-1.5 rounded-full bg-brand-navy-dark py-1 pl-2 pr-2.5 text-[11px] font-bold text-white shadow-md">
          <Icon size={12} aria-hidden className="shrink-0 text-orange-300" /> <span className="truncate">{kicker}</span></span>}
        {/* The ::before is a wider touch area: a near miss should save the listing, not open it. */}
        {saved && <button type="button" aria-label={saved.on ? `Remove saved ${saved.noun}` : `Save ${saved.noun}`} aria-pressed={saved.on} onClick={saved.toggle}
          className="absolute right-2.5 top-2.5 z-10 grid h-9 w-9 place-items-center before:absolute before:-inset-3 before:rounded-full rounded-full bg-white/95 shadow-md transition duration-200 hover:scale-110 hover:text-brand-amber active:scale-90 max-lg:h-10 max-lg:w-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"><Heart size={18} className={saved.on ? 'animate-pop fill-brand-amber text-brand-amber' : ''} aria-hidden /></button>}
      </div>
      <div className="flex min-w-0 flex-1 flex-col px-4 pb-1 pt-2.5">
        {/* The ::after covers the whole card, so the photo opens the listing too. */}
        <Link to={href} className="block after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:rounded-2xl focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-brand-navy">
          {price ? <span className={`relative flex h-8 w-fit max-w-full items-center gap-1 rounded-full bg-white px-3 text-base font-extrabold text-brand-ink shadow-md ring-1 ring-black/5 transition-colors duration-300 group-hover:bg-brand-amber group-hover:text-white ${list ? 'mb-1 max-sm:-mt-6' : '-mt-6'}`}>{price.amount} {price.unit && <span className="text-xs font-medium">{price.unit}</span>}</span>
            : !list && <span aria-hidden className="block h-2" />}
          <Heading className="mt-1.5 line-clamp-2 text-base font-extrabold leading-snug text-brand-ink transition-colors group-hover:text-brand-navy">{title}</Heading>
          <span className="mt-1 flex items-center gap-1.5 text-sm text-slate-700"><MapPin size={15} aria-hidden className="shrink-0 text-brand-amber" /> <span className="truncate">{location}</span></span>
          {/* One line of tags. A tag that does not fit wraps out of sight whole, never cut in half. */}
          {facts && <span className="mt-2.5 flex h-6 flex-wrap gap-1.5 overflow-hidden">
            {facts.split(' · ').map((fact, i) => (
              <span key={fact} className="inline-flex h-6 max-w-full items-center rounded-md bg-slate-100 px-2 text-xs font-medium text-slate-700">{i > 0 && <span className="sr-only"> · </span>}<span className="truncate">{fact}</span></span>
            ))}
          </span>}
        </Link>
        <div className="mt-auto pt-3">
          <div className="relative z-10 flex items-center justify-between gap-2 border-t border-slate-200 py-1">
            {compare}
            <Link to={href} className={`flex min-h-10 items-center gap-2 text-sm font-bold text-brand-navy ${compare ? 'ml-auto' : 'flex-1 justify-between'}`}>
              View details <span aria-hidden className="grid h-7 w-7 place-items-center rounded-full bg-brand-navy-soft transition duration-300 ease-soft group-hover:translate-x-0.5 group-hover:bg-brand-navy group-hover:text-white"><ArrowRight size={15} /></span>
            </Link>
          </div>
        </div>
      </div>
    </li>
  );
}
