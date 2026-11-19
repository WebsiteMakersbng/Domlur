import { MapContainer, Marker, Popup, TileLayer } from 'react-leaflet';
import 'leaflet/dist/leaflet.css';
import { fixLeafletIcons } from '@/lib/leafletIcon';

fixLeafletIcons();

export function ListingMap({ lat, lng, title }: { lat: number; lng: number; title: string }) {
  return (
    <div className="mt-6 overflow-hidden rounded-2xl border border-brand-hairline">
      <MapContainer center={[lat, lng]} zoom={15} scrollWheelZoom={false} className="h-64 w-full">
        <TileLayer
          attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
          url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
        />
        <Marker position={[lat, lng]}>
          <Popup>{title}</Popup>
        </Marker>
      </MapContainer>
    </div>
  );
}
