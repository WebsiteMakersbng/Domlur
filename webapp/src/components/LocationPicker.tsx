import { MapContainer, Marker, TileLayer, useMapEvents } from 'react-leaflet';
import 'leaflet/dist/leaflet.css';
import { fixLeafletIcons } from '@/lib/leafletIcon';

fixLeafletIcons();

function ClickToSet({ onPick }: { onPick: (lat: number, lng: number) => void }) {
  useMapEvents({
    click(e) {
      onPick(e.latlng.lat, e.latlng.lng);
    },
  });
  return null;
}

/** Defaults to the locality's own coordinates (set server-side) — this just lets a PM fine-tune the pin. */
export function LocationPicker({
  lat,
  lng,
  onChange,
}: {
  lat: number;
  lng: number;
  onChange: (lat: number, lng: number) => void;
}) {
  return (
    <div className="overflow-hidden rounded-lg border border-brand-hairline">
      <MapContainer center={[lat, lng]} zoom={14} scrollWheelZoom={false} className="h-48 w-full">
        <TileLayer
          attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
          url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
        />
        <Marker position={[lat, lng]} />
        <ClickToSet onPick={onChange} />
      </MapContainer>
      <p className="bg-brand-canvas px-2 py-1 text-xs text-brand-muted">Click the map to set the exact pin.</p>
    </div>
  );
}
