import { Link } from 'react-router-dom';
import { House } from 'lucide-react';
import type { Listing } from '@/types/models';
import { formatRupees, isVideoUrl } from '@/lib/format';

const TYPE_COLORS: Record<string, string> = {
  flat: 'bg-brand-type-flat/10 text-blue-800',
  flatmate: 'bg-brand-type-flatmate/10 text-amber-900',
  room: 'bg-brand-type-room/10 text-violet-800',
  pg: 'bg-brand-type-pg/10 text-emerald-800',
  building: 'bg-brand-type-building/10 text-orange-900',
};

export function ListingCard({ listing }: { listing: Listing }) {
  const photo = listing.photos[0];
  const isPg = listing.type === 'pg' && listing.pg_sharing_options.length > 0;
  // A Building's canonical rent tracks its cheapest room — same "starts from" framing as PG.
  const showsFromPricing = isPg || listing.type === 'building';

  return (
    <Link
      to={`/listings/${listing.id}`}
      className="group flex flex-col overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface transition-shadow hover:shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
    >
      <div className="relative aspect-[4/3] w-full overflow-hidden bg-brand-canvas">
        {photo ? (
          isVideoUrl(photo) ? (
            <video
              src={photo}
              muted
              playsInline
              preload="metadata"
              className="h-full w-full object-cover transition-transform group-hover:scale-105"
            />
          ) : (
            <img
              src={photo}
              alt={listing.title}
              loading="lazy"
              className="h-full w-full object-cover transition-transform group-hover:scale-105"
            />
          )
        ) : (
          <div className="grid h-full w-full place-items-center bg-gradient-to-br from-brand-navy-soft to-brand-amber-soft text-brand-navy"><House size={44} strokeWidth={1.4} aria-hidden className="opacity-70" /><span className="sr-only">No photo</span></div>
        )}
        {photo && isVideoUrl(photo) && (
          <span className="absolute bottom-2 right-2 flex h-7 w-7 items-center justify-center rounded-full bg-brand-charcoal/70 text-white">
            <svg viewBox="0 0 24 24" fill="currentColor" className="h-3.5 w-3.5">
              <path d="M8 5v14l11-7Z" />
            </svg>
          </span>
        )}
      </div>
      <div className="flex flex-1 flex-col gap-2 p-4">
        <div className="flex items-center justify-between gap-2">
          <span className={`shrink-0 whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-bold ${TYPE_COLORS[listing.type] ?? ''}`}>
            {listing.type_label}
          </span>
          <span className="truncate text-xs text-brand-muted">{listing.recency_label}</span>
        </div>
        <h3 className="line-clamp-1 font-bold text-brand-ink">{listing.title}</h3>
        <p className="text-sm text-brand-muted">{listing.locality}</p>
        <div className="mt-auto grid grid-cols-2 gap-2 border-t border-brand-hairline pt-2">
          <div>
            <p className="text-xs text-brand-muted">{showsFromPricing ? 'Starts from' : 'Rent'}</p>
            <p className="text-base font-extrabold text-brand-ink">{formatRupees(listing.rent)}</p>
          </div>
          <div className="border-l border-brand-hairline pl-2">
            <p className="text-xs text-brand-muted">{showsFromPricing ? 'Deposit (from)' : 'Deposit'}</p>
            <p className="text-base font-extrabold text-brand-ink">
              {listing.deposit_is_estimated && '~'}
              {formatRupees(listing.typical_deposit)}
            </p>
          </div>
        </div>
        {isPg && (
          <div className="flex flex-wrap gap-1.5">
            {listing.pg_sharing_options.map((opt) => (
              <span
                key={opt.sharing}
                className="rounded-md border border-brand-hairline bg-brand-surface px-2 py-0.5 text-[11px] font-semibold text-brand-charcoal-soft"
              >
                {opt.sharing === 1 ? 'Private' : `${opt.sharing} Sharing`}: {formatRupees(opt.rent)}
                {opt.deposit ? ` (Dep: ${formatRupees(opt.deposit)})` : ''}
              </span>
            ))}
          </div>
        )}
        {listing.tags.length > 0 && (
          <div className="flex flex-wrap gap-1.5">
            {listing.tags.slice(0, 3).map((tag) => (
              <span key={tag} className="rounded-md bg-brand-canvas px-2 py-0.5 text-xs font-medium text-brand-charcoal-soft">
                {tag}
              </span>
            ))}
          </div>
        )}
      </div>
    </Link>
  );
}
