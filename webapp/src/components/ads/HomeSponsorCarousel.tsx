import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { marketplaceApi } from '@/api/marketplace';
import { apiUrl } from '@/api/client';
import { MARKETPLACE_ENABLED } from '@/lib/flags';

const ROTATE_MS = 6000;

/**
 * The sponsor card under the home search: up to three approved banners ("home_hero", 5:1 cards), then the single wide
 * strip ("home_top") if one is live. One slide shows at a time; a card of any shape fits because the slides share one grid
 * cell, so the carousel is as tall as its tallest slide and nothing is cropped or jumps when it rotates.
 *
 * It rotates by itself unless the visitor prefers reduced motion; there is an explicit pause button, and it also stops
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

  useEffect(() => {
    if (count < 2 || !playing || hovering) return;
    const timer = window.setInterval(() => setIndex((i) => i + 1), ROTATE_MS);
    return () => window.clearInterval(timer);
  }, [count, playing, hovering]);

  if (count === 0) return null;
  const go = (next: number) => setIndex((next + count) % count);
  const circle = 'grid h-9 w-9 place-items-center rounded-full bg-white/95 text-brand-ink shadow hover:bg-white focus-visible:outline-2 focus-visible:outline-brand-navy';

  return (
    <section
      aria-label="Sponsored"
      aria-roledescription={count > 1 ? 'carousel' : undefined}
      className="mx-auto max-w-6xl px-4 pt-6"
      onMouseEnter={() => setHovering(true)}
      onMouseLeave={() => setHovering(false)}
      onFocus={() => setHovering(true)}
      onBlur={() => setHovering(false)}
    >
      <div className="relative overflow-hidden rounded-2xl border border-brand-hairline bg-brand-amber-soft shadow-sm">
        <div className="grid">
          {banners.map((banner, i) => (
            <a
              key={banner.id}
              href={banner.target_url}
              rel="sponsored noopener noreferrer"
              target="_blank"
              aria-roledescription={count > 1 ? 'slide' : undefined}
              aria-label={count > 1 ? `${i + 1} of ${count}` : undefined}
              className={`col-start-1 row-start-1 grid place-items-center transition-opacity duration-300 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-brand-navy ${i === current ? 'opacity-100' : 'invisible opacity-0'}`}
            >
              <img src={apiUrl(banner.image_url)} alt={banner.alt_text} className="block h-auto w-full" />
              <span className="sr-only"> — sponsored by {banner.advertiser}; opens in a new tab</span>
            </a>
          ))}
        </div>
        <span className="pointer-events-none absolute left-[10%] top-[9%] rounded bg-brand-amber-soft px-2 py-0.5 text-[11px] font-bold text-brand-amber ring-1 ring-brand-amber/30 max-sm:left-3 max-sm:top-2">Sponsored</span>
        {count > 1 && (
          <>
            <button type="button" aria-label="Pause rotation" aria-pressed={!playing} onClick={() => setPlaying((p) => !p)} className={`${circle} absolute right-3 top-3`}>
              {playing ? <Pause size={16} aria-hidden /> : <Play size={16} aria-hidden />}
            </button>
            <button type="button" aria-label="Previous ad" onClick={() => go(current - 1)} className={`${circle} absolute left-3 top-1/2 -translate-y-1/2 max-sm:hidden`}><ChevronLeft size={20} aria-hidden /></button>
            <button type="button" aria-label="Next ad" onClick={() => go(current + 1)} className={`${circle} absolute right-3 top-1/2 -translate-y-1/2 max-sm:hidden`}><ChevronRight size={20} aria-hidden /></button>
            <div className="absolute inset-x-0 bottom-2 flex justify-center gap-1" role="group" aria-label="Choose an ad">
              {banners.map((banner, i) => (
                <button key={banner.id} type="button" onClick={() => go(i)} aria-label={`Show ad ${i + 1} of ${count}`} aria-current={i === current} className="grid h-5 w-5 place-items-center rounded-full">
                  <span className={`h-2 rounded-full transition-all ${i === current ? 'w-5 bg-brand-amber' : 'w-2 bg-slate-400'}`} />
                </button>
              ))}
            </div>
          </>
        )}
      </div>
    </section>
  );
}
