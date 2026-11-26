import { createElement, useState } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { categoryIcon } from '@/lib/categoryIcons';

/** A listing's photos: one large photo with previous/next and a counter, and a row of thumbnails when there are several. */
export function ListingGallery({ photos, icon }: { photos: { src: string; alt: string }[]; icon: string | null | undefined }) {
  const [index, setIndex] = useState(0);
  const count = photos.length;
  const current = count ? index % count : 0;
  const go = (next: number) => setIndex((next + count) % count);
  const arrow = 'absolute top-1/2 grid h-10 w-10 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-brand-ink shadow hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-navy';

  return (
    <div>
      <div className="relative grid aspect-[16/10] place-items-center overflow-hidden rounded-2xl bg-gradient-to-br from-brand-navy-soft to-brand-amber-soft text-brand-navy">
        {count ? <img src={photos[current].src} alt={photos[current].alt} className="absolute inset-0 h-full w-full object-cover" />
          : createElement(categoryIcon(icon), { size: 72, strokeWidth: 1.3, 'aria-hidden': true, className: 'opacity-70' })}
        {count > 1 && (
          <>
            <button type="button" onClick={() => go(current - 1)} aria-label="Previous photo" className={`${arrow} left-3`}><ChevronLeft size={20} aria-hidden /></button>
            <button type="button" onClick={() => go(current + 1)} aria-label="Next photo" className={`${arrow} right-3`}><ChevronRight size={20} aria-hidden /></button>
          </>
        )}
        {count > 0 && <span aria-live="polite" className="absolute bottom-3 right-3 rounded-full bg-slate-950/70 px-2.5 py-1 text-xs font-semibold text-white">{current + 1}/{count}</span>}
      </div>
      {count > 1 && (
        <ul className="mt-2 flex gap-2 overflow-x-auto pb-1 [scrollbar-width:thin]" aria-label="All photos">
          {photos.map((photo, i) => (
            <li key={photo.src} className="shrink-0">
              <button type="button" onClick={() => setIndex(i)} aria-label={`Show photo ${i + 1} of ${count}`} aria-current={i === current}
                className={`block h-16 w-24 overflow-hidden rounded-lg border-2 sm:h-20 sm:w-28 ${i === current ? 'border-brand-navy' : 'border-transparent opacity-80 hover:opacity-100'}`}>
                <img src={photo.src} alt="" loading="lazy" className="h-full w-full object-cover" />
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
