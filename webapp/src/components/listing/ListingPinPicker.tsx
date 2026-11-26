import { useEffect, useRef } from 'react';
import { MapContainer, Marker, TileLayer, useMap, useMapEvents } from 'react-leaflet';
import type { Map as LeafletMap } from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { fixLeafletIcons } from '@/lib/leafletIcon';

fixLeafletIcons();

export type Pin = { lat: number; lng: number };

/** Used only when neither a pin nor the chosen area has coordinates. */
const FALLBACK: Pin = { lat: 12.9716, lng: 77.5946 };

function ClickToSet({ onPick }: { onPick: (pin: Pin) => void }) {
  useMapEvents({ click: (e) => onPick({ lat: e.latlng.lat, lng: e.latlng.lng }) });
  return null;
}

/** Moves the map to the chosen area when it changes (MapContainer's `center` only applies on first render). */
function FollowArea({ area, hasPin }: { area: Pin | null; hasPin: boolean }) {
  const map = useMap();
  const first = useRef(true);
  const lat = area?.lat;
  const lng = area?.lng;
  useEffect(() => {
    if (first.current) { first.current = false; return; }
    if (lat !== undefined && lng !== undefined && !hasPin) map.setView([lat, lng], 14);
  }, [map, lat, lng, hasPin]);
  return null;
}

/**
 * An optional exact pin for a service. The map opens on the chosen area; clicking (or tapping) drops the pin, and a
 * keyboard user can pan with the arrow keys and use "Pin the map centre". Customers only see the area unless they
 * hold a contact pass.
 */
export function ListingPinPicker({ value, area, onChange, id = 'listing-pin' }: {
  value: Pin | null;
  area: Pin | null;
  onChange: (pin: Pin | null) => void;
  id?: string;
}) {
  const mapRef = useRef<LeafletMap | null>(null);
  const start = value ?? area ?? FALLBACK;
  const round = (p: Pin): Pin => ({ lat: Number(p.lat.toFixed(7)), lng: Number(p.lng.toFixed(7)) });
  const btn = 'inline-flex min-h-9 items-center rounded-lg border border-brand-hairline bg-brand-surface px-3 text-xs font-bold text-brand-ink hover:bg-brand-canvas focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-navy';

  return (
    <fieldset className="space-y-2" aria-describedby={`${id}-hint`}>
      <legend className="text-sm font-bold text-brand-ink">Exact location <span className="font-normal text-brand-muted">(optional)</span></legend>
      <p id={`${id}-hint`} className="text-xs text-brand-muted">Drop a pin on the exact place. Customers see only the area until they unlock with Premium.</p>
      <div className="overflow-hidden rounded-2xl border border-brand-hairline">
        <div role="application" aria-label="Map for choosing the exact location. Use the arrow keys to move the map, then Pin the map centre.">
          <MapContainer ref={mapRef} center={[start.lat, start.lng]} zoom={value ? 16 : 14} scrollWheelZoom={false} className="h-56 w-full">
            <TileLayer
              attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
              url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
            />
            {value && <Marker position={[value.lat, value.lng]} />}
            <ClickToSet onPick={(p) => onChange(round(p))} />
            <FollowArea area={area} hasPin={!!value} />
          </MapContainer>
        </div>
        <div className="flex flex-wrap items-center gap-2 bg-brand-canvas px-3 py-2">
          <p className="mr-auto text-xs text-brand-muted" aria-live="polite">
            {value ? `Pinned at ${value.lat.toFixed(5)}, ${value.lng.toFixed(5)}` : 'No pin yet. Click the map to set one.'}
          </p>
          <button type="button" className={btn} onClick={() => { const c = mapRef.current?.getCenter(); if (c) onChange(round({ lat: c.lat, lng: c.lng })); }}>Pin the map centre</button>
          {value && <button type="button" className={btn} onClick={() => onChange(null)}>Remove pin</button>}
        </div>
      </div>
    </fieldset>
  );
}
