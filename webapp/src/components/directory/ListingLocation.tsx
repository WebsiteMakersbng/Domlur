import { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Circle, MapContainer, Marker, TileLayer } from 'react-leaflet';
import 'leaflet/dist/leaflet.css';
import { ExternalLink, Lock, MapPin } from 'lucide-react';
import { billingApi } from '@/api/billing';
import { useAuth } from '@/auth/AuthContext';
import { BTN_ORANGE } from '@/components/marketplace/ui';
import { fixLeafletIcons } from '@/lib/leafletIcon';
import type { CatalogListing } from '@/types/marketplace';

fixLeafletIcons();

const card = 'rounded-2xl border border-brand-hairline bg-brand-surface p-5';
const TILES = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
const CIRCLE = { color: '#0b3d91', weight: 2, fillColor: '#0b3d91', fillOpacity: 0.15 };

/**
 * "Location" on a public listing. Everyone sees the area; the exact pin is a Premium detail that an active contact pass
 * sees without spending an unlock. Locked: a blurred, non-interactive map of the approximate circle with an unlock card.
 */
export function ListingLocation({ listing, listingPath, where, isJob = false }: { listing: CatalogListing; listingPath: string; where: string; isJob?: boolean }) {
  const { isAuthenticated } = useAuth();
  const qc = useQueryClient();
  const loc = listing.location ?? null;
  const pass = useQuery({ queryKey: ['pass'], queryFn: billingApi.customer, enabled: isAuthenticated, retry: false });
  const hasPass = pass.data?.access.state === 'active';
  // The page data is cached for a short while and is not keyed by viewer: never show a pin to a signed-out viewer,
  // and refetch once when the viewer's pass and the cached data disagree (just bought a pass, or it just ended).
  const exact = isAuthenticated && (!pass.data || hasPass) ? loc?.exact ?? null : null;
  const refetched = useRef(false);
  useEffect(() => {
    if (!loc || !pass.data || refetched.current) return;
    if ((hasPass && loc.locked) || (!hasPass && loc.exact)) {
      refetched.current = true;
      void qc.invalidateQueries({ queryKey: ['marketplace', 'listing', listing.slug] });
    }
  }, [loc, pass.data, hasPass, qc, listing.slug]);

  const passHref = `/pass?return=${encodeURIComponent(listingPath)}`;
  const locked = !exact && (loc?.locked ?? false);

  return (
    <section aria-labelledby="loc-h" className={card}>
      <h2 id="loc-h" className="text-xl font-extrabold text-brand-ink">{isJob ? 'Job location' : 'Location'}</h2>
      <p className="mt-3 flex items-center gap-2 font-semibold text-brand-ink"><MapPin size={18} aria-hidden /> {where}</p>

      {!loc ? (
        <p className="mt-1 text-sm text-brand-muted">
          {isJob
            ? 'Only the area is shown. The employer shares the exact workplace address when you apply or unlock HR contact.'
            : 'Only the area is shown. The business shares the exact address when you contact them.'}
        </p>
      ) : exact ? (
        <>
          <div className="mt-4 overflow-hidden rounded-2xl border border-brand-hairline" role="region" aria-label={`Map showing the exact location of ${listing.title}`}>
            <MapContainer center={[exact.lat, exact.lng]} zoom={16} scrollWheelZoom={false} className="h-64 w-full">
              <TileLayer attribution={ATTRIBUTION} url={TILES} />
              <Marker position={[exact.lat, exact.lng]} />
            </MapContainer>
          </div>
          <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
            <p className="text-sm text-brand-muted">Exact location, included with your contact pass.</p>
            <a target="_blank" rel="noopener noreferrer" href={`https://www.google.com/maps/search/?api=1&query=${exact.lat},${exact.lng}`}
              className="inline-flex items-center gap-1.5 text-sm font-bold text-brand-navy hover:underline">
              Open in Google Maps <ExternalLink size={15} aria-hidden /><span className="sr-only"> (opens in a new tab)</span>
            </a>
          </div>
        </>
      ) : (
        <>
          <div className="relative isolate mt-4 overflow-hidden rounded-2xl border border-brand-hairline">
            {/* A locked map is a picture, not a control: inert keeps its map-credit links out of the tab order, and the
                hidden sentence says what it shows. An unlocked area map stays usable. */}
            <p className="sr-only">{`Map of the approximate area around ${where}${locked ? '. The exact point is hidden' : ''}`}</p>
            <div inert={locked} aria-hidden={locked || undefined} role={locked ? undefined : 'region'} aria-label={locked ? undefined : `Map of the approximate area around ${where}`}>
              {/* Interaction options only apply when the map is created, so a lock change rebuilds it. */}
              <MapContainer key={`${loc.approx.lat},${loc.approx.lng},${locked}`} center={[loc.approx.lat, loc.approx.lng]} zoom={loc.approx.radius_m > 1000 ? 13 : 14}
                dragging={!locked} touchZoom={!locked} doubleClickZoom={!locked} scrollWheelZoom={false} boxZoom={!locked} keyboard={!locked} zoomControl={!locked}
                className={`h-64 w-full ${locked ? 'pointer-events-none' : ''}`}>
                <TileLayer attribution={ATTRIBUTION} url={TILES} className={locked ? 'blur-[3px]' : undefined} />
                <Circle center={[loc.approx.lat, loc.approx.lng]} radius={loc.approx.radius_m} pathOptions={CIRCLE} />
              </MapContainer>
            </div>
            {locked && (
              <div className="absolute inset-0 z-10 grid place-items-center p-4">
                <div role="region" aria-labelledby="loc-lock-h" className="max-w-xs rounded-2xl border border-brand-hairline bg-brand-surface/95 p-4 text-center shadow-lg">
                  <span className="mx-auto grid h-10 w-10 place-items-center rounded-full bg-brand-amber-soft text-brand-amber"><Lock size={20} aria-hidden /></span>
                  <h3 id="loc-lock-h" className="mt-2 font-extrabold text-brand-ink">Exact location is a Premium feature</h3>
                  <p className="mt-1 text-sm text-brand-muted">The circle shows the approximate area.</p>
                  {isAuthenticated
                    ? <Link to={passHref} className={`${BTN_ORANGE} mt-3 inline-block`}>Unlock with Premium</Link>
                    : <Link to="/login" state={{ from: listingPath }} className={`${BTN_ORANGE} mt-3 inline-block`}>Unlock with Premium</Link>}
                </div>
              </div>
            )}
          </div>
          <p className="mt-3 text-sm text-brand-muted">
            {locked ? 'A contact pass shows the exact place on the map, without using any of your contact unlocks.'
              : isJob
                ? 'The circle shows the approximate workplace area. The employer shares the exact address when you apply or unlock HR contact.'
                : 'The circle shows the approximate area. The business shares the exact address when you contact them.'}
          </p>
        </>
      )}
    </section>
  );
}
