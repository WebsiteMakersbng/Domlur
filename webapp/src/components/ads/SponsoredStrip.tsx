import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { marketplaceApi } from '@/api/marketplace';
import { apiUrl } from '@/api/client';

const ROTATE_MS = 6000;

/**
 * The sponsored strip above a results page: up to three approved vendor banners for that placement, shown one at a
 * time and labelled so they never read as organic listings. It rotates by itself unless the visitor prefers reduced
 * motion, and stops while the pointer or keyboard focus is on it, or after they pick a banner. Renders nothing when
 * the marketplace is off or no banner is live, so it can never leave an empty slot behind.
 *
 * placement: "browse_top" (property results) or "cat:<category slug>" (a category's results page).
 */
export function SponsoredStrip({ placement }: { placement: string }) {
  const { data } = useQuery({
    queryKey: ['marketplace', 'banners', placement],
    queryFn: () => marketplaceApi.banners(placement),
    staleTime: 60_000,
  });
  const banners = data ?? [];
  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);
  const [picked, setPicked] = useState(false);
  const count = banners.length;
  const current = count ? index % count : 0;

  useEffect(() => {
    if (count < 2 || paused || picked) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const timer = window.setInterval(() => setIndex((i) => i + 1), ROTATE_MS);
    return () => window.clearInterval(timer);
  }, [count, paused, picked]);

  if (count === 0) return null;
  const show = (next: number) => { setPicked(true); setIndex((next + count) % count); };

  return (
    <section
      aria-label="Sponsored"
      aria-roledescription={count > 1 ? 'carousel' : undefined}
      className="mb-6"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      <p className="mb-2 text-[11px] font-bold uppercase tracking-widest text-brand-muted">Sponsored</p>
      <div className="relative">
        {banners.map((banner, i) => (
          <a
            key={banner.id}
            href={banner.target_url}
            rel="sponsored noopener noreferrer"
            target="_blank"
            hidden={i !== current}
            aria-roledescription={count > 1 ? 'slide' : undefined}
            aria-label={count > 1 ? `${i + 1} of ${count}` : undefined}
            className="group relative block overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface shadow-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
          >
            {/* The same 5:1 frame as the home page carousel. A 5:1 creative fills it exactly; an older, thinner strip
                (up to 12:1) is shown whole in the middle over a soft blurred copy of itself, never cropped. */}
            <div className="relative grid aspect-[5/1] w-full place-items-center overflow-hidden bg-brand-canvas">
              <img src={apiUrl(banner.image_url)} alt="" aria-hidden className="absolute inset-0 h-full w-full scale-110 object-cover opacity-60 blur-xl" />
              <img src={apiUrl(banner.image_url)} alt={banner.alt_text} className="relative h-full w-full object-contain" />
            </div>
            <span className="absolute right-2 top-2 rounded bg-black/60 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Ad</span>
            <span className="sr-only"> — sponsored by {banner.advertiser}; opens in a new tab</span>
          </a>
        ))}
      </div>
      {count > 1 && (
        <div className="mt-2 flex justify-center gap-1.5" role="group" aria-label="Choose an ad">
          {banners.map((banner, i) => (
            <button key={banner.id} type="button" onClick={() => show(i)} aria-label={`Show ad ${i + 1} of ${count}`} aria-current={i === current}
              className="grid h-6 w-6 place-items-center rounded-full">
              <span className={`h-2 rounded-full transition-all ${i === current ? 'w-6 bg-brand-amber' : 'w-2 bg-slate-300'}`} />
            </button>
          ))}
        </div>
      )}
    </section>
  );
}
