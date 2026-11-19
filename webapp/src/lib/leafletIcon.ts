import L from 'leaflet';
import marker2x from 'leaflet/dist/images/marker-icon-2x.png';
import marker from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

/**
 * Leaflet's default marker auto-detects its own asset folder from the
 * script tag on the page and prepends that to `Icon.Default`'s icon URLs —
 * under Vite this collides with mergeOptions() and produces a doubled,
 * broken URL (verified: .../images//node_modules/.../marker-icon-2x.png).
 * Replacing `Marker.prototype.options.icon` outright with a plain `L.icon`
 * sidesteps that auto-detection entirely, which is the fix Vite needs
 * (mergeOptions alone, the fix that works fine under Webpack, does not).
 */
let applied = false;

export function fixLeafletIcons() {
  if (applied) return;
  applied = true;

  const defaultIcon = L.icon({
    iconUrl: marker,
    iconRetinaUrl: marker2x,
    shadowUrl: markerShadow,
    iconSize: [25, 41],
    iconAnchor: [12, 41],
    popupAnchor: [1, -34],
    shadowSize: [41, 41],
  });

  L.Marker.prototype.options.icon = defaultIcon;
}
