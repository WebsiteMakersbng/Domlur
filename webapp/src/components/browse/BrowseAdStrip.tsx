import { useQuery } from '@tanstack/react-query';
import { marketplaceApi } from '@/api/marketplace';
import { apiUrl } from '@/api/client';

/**
 * The sponsored strip above the results, mirroring the marketplace directory and the reference sites: one wide
 * creative per approved vendor banner, labelled so it never reads as an organic listing. Renders nothing when the
 * marketplace is off or no banner is live, so it can never leave an empty slot behind.
 */
export function BrowseAdStrip() {
  const { data } = useQuery({
    queryKey: ['marketplace', 'banners', 'browse_top'],
    queryFn: () => marketplaceApi.banners('browse_top'),
    staleTime: 60_000,
  });
  const banner = data?.[0];
  if (!banner) return null;

  return (
    <section aria-label="Sponsored" className="mb-6">
      <div className="mb-2 flex items-center justify-between">
        <p className="text-[11px] font-bold uppercase tracking-widest text-brand-muted">Sponsored</p>
      </div>
      <a
        href={banner.target_url}
        rel="sponsored noopener noreferrer"
        target="_blank"
        className="group relative block overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface shadow-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
      >
        <img src={apiUrl(banner.image_url)} alt={banner.alt_text} className="h-20 w-full object-cover sm:h-24" />
        <span className="absolute right-2 top-2 rounded bg-black/60 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">
          Ad
        </span>
        <span className="sr-only"> — sponsored by {banner.advertiser}; opens in a new tab</span>
      </a>
    </section>
  );
}
