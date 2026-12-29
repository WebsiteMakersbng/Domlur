import { useEffect, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ChevronLeft, ChevronRight, Megaphone, Pause, Play } from 'lucide-react';
import { marketplaceApi } from '@/api/marketplace';
import { apiUrl } from '@/api/client';
import { MARKETPLACE_ENABLED } from '@/lib/flags';

const ROTATE_MS = 6000;

/**
 * The sponsor card under the home search: up to three approved banners ("home_hero", 5:1 cards), then the single wide
 * strip ("home_top") if one is live. One slide shows at a time; a card of any shape fits because the slides share one grid
 * cell, so the carousel is as tall as its tallest slide and nothing is cropped or jumps when it rotates. The label and the
 * controls sit in a bar under the picture, never on it: the artwork is the advertiser's, and on a phone it is only ~70px tall.
 *
 * It rotates by itself unless the visitor prefers reduced motion; there is an explicit pause button, the bar in the
 * current dot shows how long is left, and phones can swipe. It also stops
 * while the pointer or keyboard focus is on it. Renders nothing with no live banner, so it never leaves an empty slot.
 */
export function HomeSponsorCarousel() {
  const hero = useQuery({ queryKey: ['marketplace', 'banners', 'home_hero'], queryFn: () => marketplaceApi.banners('home_hero'), enabled: MARKETPLACE_ENABLED, staleTime: 60_000 });
  const top = useQuery({ queryKey: ['marketplace', 'banners', 'home_top'], queryFn: () => marketplaceApi.banners('home_top'), enabled: MARKETPLACE_ENABLED, staleTime: 60_000 });
  const banners = [...(hero.data ?? []), ...(top.data ?? [])];
  const count = banners.length;

  const [index, setIndex] = useState(0);
  const [playing, setPlaying] = useState(() => !window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  const [hovering, setHovering] = useState(false);
  const current = count ? index % count : 0;

  const running = count > 1 && playing && !hovering;
  const touchX = useRef<number | null>(null);

  // Counts from the latest change, so an ad picked by hand gets its full time too.
  useEffect(() => {
    if (!running) return;
    const timer = window.setTimeout(() => setIndex((i) => i + 1), ROTATE_MS);
    return () => window.clearTimeout(timer);
  }, [running, index]);

  if (count === 0) return null;
  const go = (next: number) => setIndex((next + count) % count);
  const onSwipeEnd = (x: number) => {
    const moved = touchX.current === null ? 0 : x - touchX.current;
    touchX.current = null;
    if (count > 1 && Math.abs(moved) > 40) go(current + (moved < 0 ? 1 : -1));
  };
  const circle = 'group/btn grid h-9 w-9 shrink-0 place-items-center rounded-full border border-brand-hairline bg-brand-surface text-brand-navy transition duration-200 ease-soft hover:border-brand-navy hover:bg-brand-navy hover:text-white hover:shadow-md active:scale-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';

  return (
    <section
      aria-label="Sponsored"
      aria-roledescription={count > 1 ? 'carousel' : undefined}
      className="mx-auto max-w-6xl px-4 pt-6 sm:pt-8"
      onMouseEnter={() => setHovering(true)}
      onMouseLeave={() => setHovering(false)}
      onFocus={() => setHovering(true)}
      onBlur={() => setHovering(false)}
    >
      <div className="overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface shadow-md transition duration-300 ease-soft hover:shadow-xl sm:rounded-3xl">
        <div className="grid touch-pan-y overflow-hidden bg-brand-amber-soft"
          onTouchStart={(e) => { touchX.current = e.touches[0].clientX; }} onTouchEnd={(e) => onSwipeEnd(e.changedTouches[0].clientX)}>
          {banners.map((banner, i) => (
            <a
              key={banner.id}
              href={banner.target_url}
              rel="sponsored noopener noreferrer"
              target="_blank"
              draggable={false}
              aria-roledescription={count > 1 ? 'slide' : undefined}
              aria-label={count > 1 ? `${i + 1} of ${count}` : undefined}
              className={`group/ad relative col-start-1 row-start-1 grid place-items-center overflow-hidden transition-[translate,visibility] duration-700 ease-soft focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-brand-navy ${i === current ? 'translate-x-0' : `invisible ${i < current ? '-translate-x-full' : 'translate-x-full'}`}`}
            >
              <img src={apiUrl(banner.image_url)} alt={banner.alt_text} draggable={false} className="block h-auto w-full transition-transform duration-1000 ease-soft group-hover/ad:scale-[1.02]" />
              <span aria-hidden className="absolute inset-y-0 left-0 w-1/4 -translate-x-[150%] skew-x-[-20deg] bg-gradient-to-r from-transparent via-white/35 to-transparent transition-transform duration-1000 ease-soft group-hover/ad:translate-x-[450%]" />
              <span className="sr-only"> — sponsored by {banner.advertiser}; opens in a new tab</span>
            </a>
          ))}
        </div>
        <div className="flex min-h-13 items-center gap-2 border-t border-brand-hairline px-3 py-2 sm:gap-3 sm:px-4">
          <span aria-hidden className="grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-brand-amber-soft text-brand-amber"><Megaphone size={16} /></span>
          <p className="min-w-0 flex-1 text-xs leading-tight">
            <span className="block font-bold text-brand-amber">Sponsored</span>
            <span aria-hidden key={banners[current].id} className="mt-0.5 block truncate text-brand-charcoal-soft">{banners[current].advertiser}</span>
          </p>
          {count > 1 && (
            <>
              <div className="flex items-center" role="group" aria-label="Choose an ad">
                {banners.map((banner, i) => (
                  <button key={banner.id} type="button" onClick={() => go(i)} aria-label={`Show ad ${i + 1} of ${count}`} aria-current={i === current} className="group/dot grid h-9 min-w-6 place-items-center rounded-full px-1 focus-visible:outline-2 focus-visible:outline-brand-navy">
                    <span className={`block h-2 overflow-hidden rounded-full transition-all duration-300 ease-soft ${i === current ? 'w-8 bg-brand-amber/25' : 'w-2 bg-slate-400 group-hover/dot:scale-125 group-hover/dot:bg-brand-navy'}`}>
                      {i === current && <span key={`${index}-${running}`} className={`block h-full origin-left rounded-full bg-brand-amber ${running ? 'animate-fill' : ''}`} style={{ animationDuration: `${ROTATE_MS}ms` }} />}
                    </span>
                  </button>
                ))}
              </div>
              <button type="button" aria-label="Pause rotation" aria-pressed={!playing} onClick={() => setPlaying((p) => !p)} className={circle}>
                {playing ? <Pause size={15} aria-hidden /> : <Play size={15} aria-hidden />}
              </button>
              <button type="button" aria-label="Previous ad" onClick={() => go(current - 1)} className={`${circle} max-sm:hidden`}><ChevronLeft size={19} aria-hidden className="transition-transform duration-200 group-hover/btn:-translate-x-0.5" /></button>
              <button type="button" aria-label="Next ad" onClick={() => go(current + 1)} className={`${circle} max-sm:hidden`}><ChevronRight size={19} aria-hidden className="transition-transform duration-200 group-hover/btn:translate-x-0.5" /></button>
            </>
          )}
        </div>
      </div>
    </section>
  );
}
