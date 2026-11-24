import { useMemo, useState, useEffect, useRef, useCallback } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { listingsApi, EMPTY_FILTERS, activeFilterCount, type ListingFilters } from '@/api/listings';
import { referenceApi } from '@/api/reference';
import { ListingCard } from '@/components/ListingCard';
import { FilterRail } from '@/components/browse/FilterRail';
import { BrowseAdStrip } from '@/components/browse/BrowseAdStrip';
import type { Locality } from '@/types/models';
import {
  MapPin, Search, FilterX, List, Map as MapIcon,
  ChevronDown, SlidersHorizontal, LocateFixed, Loader2,
} from 'lucide-react';
import 'leaflet/dist/leaflet.css';
import type { Map as LeafletMap, Marker, Circle } from 'leaflet';


/* ── Dropdown wrapper ── */
  function DD({ id, activeDropdown, setActiveDropdown, trigger, children, width = 'w-64', align = 'left', triggerClassName }: {
    id: string; trigger: React.ReactNode; children: React.ReactNode; width?: string; align?: 'left' | 'right'; activeDropdown: string | null; setActiveDropdown: (val: string | null) => void; triggerClassName?: string;
  }) {
    const open = activeDropdown === id;
    return (
      <div className="relative dropdown-container">
        <button
          onClick={() => setActiveDropdown(open ? null : id)}
          className={triggerClassName || "flex h-11 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none shadow-sm"}
        >
          {trigger}
          <ChevronDown size={13} className={`shrink-0 text-gray-500 transition-transform ${open ? 'rotate-180' : ''}`} />
        </button>
        {open && (
          <>
            <div className="fixed inset-0 z-40" onClick={() => setActiveDropdown(null)} />
            <div
              className={`absolute top-full mt-2 rounded-xl border border-slate-200 bg-white p-5 shadow-lg z-50 ${width} ${align === 'right' ? 'right-0' : 'left-0'}`}
            >
              {children}
            </div>
          </>
        )}</div>
    );
  }

  function Cb({ label, checked, onChange }: { label: string; checked: boolean; onChange: () => void }) {
    return (
      <label className="flex cursor-pointer items-center gap-2 text-sm text-gray-700 hover:text-black">
        <input type="checkbox" checked={checked} onChange={onChange} className="h-4 w-4 rounded accent-brand-amber" />
        <span className="truncate">{label}</span>
      </label>
    );
  }

  
/* ─── Constants ─────────────────────────────────────────────────── */
type ViewMode = 'nearby' | 'map' | 'locality' | 'list';

/* ─── Haversine distance (km) ───────────────────────────────────── */
function distKm(lat1: number, lng1: number, lat2: number, lng2: number) {
  const R = 6371;
  const dLat = ((lat2 - lat1) * Math.PI) / 180;
  const dLng = ((lng2 - lng1) * Math.PI) / 180;
  const a =
    Math.sin(dLat / 2) ** 2 +
    Math.cos((lat1 * Math.PI) / 180) *
      Math.cos((lat2 * Math.PI) / 180) *
      Math.sin(dLng / 2) ** 2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

/* ─── Map Component ─────────────────────────────────────────────── */
interface BrowseMapProps {
  localities: Locality[];
  userPos: [number, number] | null;
  viewMode: ViewMode;
  onLocalityClick: (loc: Locality) => void;
  selectedLocalityIds: number[];
}

function BrowseMap({ localities, userPos, viewMode, onLocalityClick, selectedLocalityIds }: BrowseMapProps) {
  const mapRef = useRef<LeafletMap | null>(null);
  const containerRef = useRef<HTMLDivElement>(null);
  const userMarkerRef = useRef<Marker | null>(null);
  const userCircleRef = useRef<Circle | null>(null);
  const localityMarkersRef = useRef<Marker[]>([]);
  const LRef = useRef<typeof import('leaflet') | null>(null);
  const [mapReady, setMapReady] = useState(false);

  // Init map once
  useEffect(() => {
    if (!containerRef.current || mapRef.current) return;

    import('leaflet').then((L) => {
      if (!containerRef.current || mapRef.current) return;
      LRef.current = L;

      delete (L.Icon.Default.prototype as any)._getIconUrl;

      const map = L.map(containerRef.current!, { zoomControl: false, scrollWheelZoom: false }).setView([12.9716, 77.5946], 11);
      L.control.zoom({ position: 'bottomright' }).addTo(map);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OpenStreetMap',
      }).addTo(map);

      mapRef.current = map;
      setMapReady(true);
    });

    return () => {
      if (mapRef.current) { mapRef.current.remove(); mapRef.current = null; LRef.current = null; }
    };
  }, []);

  // User location marker
  useEffect(() => {
    const L = LRef.current;
    const map = mapRef.current;
    if (!L || !map) return;

    userMarkerRef.current?.remove();
    userCircleRef.current?.remove();
    if (!userPos) return;

    const icon = L.divIcon({
      className: '',
      html: `<div style="width:14px;height:14px;background:#3b82f6;border:3px solid #fff;border-radius:50%;box-shadow:0 0 0 4px rgba(59,130,246,0.25)"></div>`,
      iconSize: [14, 14], iconAnchor: [7, 7],
    });
    userMarkerRef.current = L.marker(userPos, { icon }).addTo(map).bindPopup('<b>Your location</b>');

    if (viewMode === 'nearby') {
      userCircleRef.current = L.circle(userPos, { radius: 5000, color: '#3b82f6', fillColor: '#3b82f6', fillOpacity: 0.06, weight: 1.5, dashArray: '5,5' }).addTo(map);
      map.flyTo(userPos, 12, { duration: 1.2 });
    }
  }, [userPos, viewMode, mapReady]);

  // Locality markers — show only top localities, grouped sensibly
  useEffect(() => {
    const L = LRef.current;
    const map = mapRef.current;
    if (!L || !map) return;

    localityMarkersRef.current.forEach((m) => m.remove());
    localityMarkersRef.current = [];

    // Filter localities that have coordinates
    let withCoords = localities.filter((loc) => loc.lat && loc.lng);

    // In nearby mode: only within 10km of user
    if (viewMode === 'nearby' && userPos) {
      withCoords = withCoords.filter((loc) => distKm(userPos[0], userPos[1], loc.lat!, loc.lng!) <= 10);
    }

    // Sort by listing count desc, pick top 20 to avoid clutter
    const toPlot = withCoords
      .sort((a, b) => (b.listing_count || 0) - (a.listing_count || 0))
      .slice(0, 20);

    toPlot.forEach((loc) => {
      const isSelected = selectedLocalityIds.includes(loc.id);
      const icon = L.divIcon({
        className: '',
        html: `<div style="
          background:${isSelected ? 'var(--color-brand-amber)' : 'var(--color-brand-ink)'};
          color:${isSelected ? 'var(--color-brand-ink)' : '#fff'};
          font-size:12px; font-weight:700; font-family:system-ui,sans-serif;
          padding:5px 12px; border-radius:999px;
          border:2.5px solid ${isSelected ? 'var(--color-brand-amber-dark)' : 'var(--color-brand-amber)'};
          box-shadow:2px 2px 0 rgba(0,0,0,0.5);
          white-space:nowrap; cursor:pointer; user-select:none;
        ">${loc.name.replace('Bengaluru,', '').trim()} · ${loc.listing_count}</div>`,
        iconAnchor: [60, 16],
      });

      const m = L.marker([loc.lat!, loc.lng!], { icon, zIndexOffset: isSelected ? 1000 : 0 })
        .addTo(map)
        .on('click', () => onLocalityClick(loc));

      localityMarkersRef.current.push(m);
    });

    // Auto-fit bounds (map view only)
    if (toPlot.length > 0 && viewMode === 'map') {
      const bounds = L.latLngBounds(toPlot.map((l) => [l.lat!, l.lng!] as [number, number]));
      map.fitBounds(bounds, { padding: [60, 60], maxZoom: 12 });
    }
  }, [localities, viewMode, userPos, selectedLocalityIds, onLocalityClick, mapReady]);

  return <div ref={containerRef} className="w-full h-full z-0" />;
}

/* ─── Main Browse ────────────────────────────────────────────────── */
export function Browse() {
  const [searchParams] = useSearchParams();
  const [filters, setFilters] = useState<ListingFilters>({
    ...EMPTY_FILTERS,
    q: searchParams.get('q') ?? undefined,
  });
  const [page, setPage] = useState(1);
  const [activeDropdown, setActiveDropdown] = useState<string | null>(null);
  const [viewMode, setViewMode] = useState<ViewMode>(window.innerWidth < 768 ? 'list' : 'map');

  // Geolocation state
  const [userPos, setUserPos] = useState<[number, number] | null>(null);
  const [geoLoading, setGeoLoading] = useState(false);
  const [geoError, setGeoError] = useState<string | null>(null);
  const [showAdvanced, setShowAdvanced] = useState(false);

    const { data: localities } = useQuery({ queryKey: ['localities'], queryFn: () => referenceApi.localities() });

  const { data: page1, isLoading } = useQuery({
    queryKey: ['listings', filters, page],
    queryFn: () => listingsApi.list(filters, page),
  });

  const activeCount = useMemo(() => activeFilterCount(filters), [filters]);

  function toggle<K extends 'types' | 'bhks' | 'localityIds' | 'amenities' | 'furnishing'>(
    key: K, value: ListingFilters[K][number],
  ) {
    setPage(1);
    setFilters((prev) => {
      const list = prev[key] as unknown[];
      const exists = list.includes(value);
      return { ...prev, [key]: exists ? list.filter((v) => v !== value) : [...list, value] };
    });
  }

  // Close dropdowns on outside click
  useEffect(() => {
    function handler(e: MouseEvent) {
      if (!(e.target as Element).closest('.dropdown-container')) setActiveDropdown(null);
    }
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, []);

  // Get user location
  const requestLocation = useCallback(() => {
    if (!navigator.geolocation) {
      setGeoError('Geolocation not supported by your browser.');
      return;
    }
    setGeoLoading(true);
    setGeoError(null);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setUserPos([pos.coords.latitude, pos.coords.longitude]);
        setGeoLoading(false);
        setViewMode('nearby');
      },
      (err) => {
        setGeoError(err.message);
        setGeoLoading(false);
      },
      { timeout: 10000, enableHighAccuracy: true },
    );
  }, []);

  // When switching to nearby, auto-request location if not already obtained
  function switchToNearby() {
    setViewMode('nearby');
    if (!userPos) requestLocation();
  }

  // When a locality marker is clicked on the map, add it to localityIds filter
  const handleLocalityClick = useCallback((loc: Locality) => {
    setPage(1);
    setFilters((prev) => {
      const exists = prev.localityIds.includes(loc.id);
      return { ...prev, localityIds: exists ? prev.localityIds.filter((id) => id !== loc.id) : [...prev.localityIds, loc.id] };
    });
  }, []);

  // Nearby localities (within 10km of user) for auto-filtering
  const nearbyLocalityIds = useMemo(() => {
    if (!userPos || !localities) return [];
    return localities
      .filter((loc) => loc.lat && loc.lng && distKm(userPos[0], userPos[1], loc.lat, loc.lng) <= 10)
      .map((loc) => loc.id);
  }, [userPos, localities]);

  // Apply nearby filter when userPos changes in nearby mode
  useEffect(() => {
    if (viewMode === 'nearby' && nearbyLocalityIds.length > 0) {
      setPage(1);
      setFilters((prev) => ({ ...prev, localityIds: nearbyLocalityIds }));
    }
  }, [nearbyLocalityIds, viewMode]);

  /* Budget label */
    /* Type label */
/* Locality label */
  const localityLabel = useMemo(() => {
    if (filters.localityIds.length === 0) return 'Locality';
    if (filters.localityIds.length === 1) {
      return localities?.find((l) => l.id === filters.localityIds[0])?.name ?? 'Locality';
    }
    return `${filters.localityIds.length} areas`;
  }, [filters.localityIds, localities]);

  const showMap = viewMode === 'map' || viewMode === 'nearby';

  return (
    <div className="mx-auto max-w-7xl px-4 py-8">

      <h1 className="mb-6 text-2xl font-bold text-gray-900">Find Your Next Place</h1>
      {/* ═══ FILTER BAR ═══════════════════════════════════════════════ */}
      <div className="relative z-50 mb-7 rounded-[20px] border-[1.5px] border-slate-200 bg-white px-[26px] py-[22px] shadow-[0_4px_24px_rgba(0,0,0,0.06)]">

        {/* Row 1: Search + Sort */}
        <div className="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="relative flex-1">
            <MapPin size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500" />
            <input
              value={filters.q ?? ''}
              onChange={(e) => { setPage(1); setFilters((p) => ({ ...p, q: e.target.value || undefined })); }}
              aria-label="Search listings"
              placeholder='Search "your office address" or locality'
              className="w-full rounded-full border border-slate-300 py-3 pl-10 pr-4 text-sm outline-none focus:ring-2 focus:ring-brand-amber shadow-sm"
            />
          </div>
          <div className="flex shrink-0 items-center gap-2">
            <span className="text-sm font-semibold text-gray-600">Sort By:</span>
            <div className="relative">
              <select
                aria-label="Sort by"
                value={filters.sort}
                onChange={(e) => setFilters((p) => ({ ...p, sort: e.target.value as ListingFilters['sort'] }))}
                className="h-11 appearance-none rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-sm font-semibold text-gray-700 outline-none focus:ring-2 focus:ring-brand-amber shadow-sm"
              >
                <option value="relevance">Relevance</option>
                <option value="recent">Newest</option>
                <option value="rent_asc">Rent: Low to High</option>
                <option value="rent_desc">Rent: High to Low</option>
              </select>
              <ChevronDown size={13} className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-500" />
            </div>
          </div>
        </div>

        {/* Row 2: Filters */}
        <div className="flex flex-col sm:flex-row flex-wrap items-start sm:items-center gap-3">
          
          <div className="flex flex-wrap items-center gap-2">
            
            <div className="relative">
              <select
                aria-label="Budget"
                value={
                  !filters.rentMin && !filters.rentMax ? 'all' :
                  filters.rentMax === 10000 ? '10000' :
                  filters.rentMin === 10000 && filters.rentMax === 20000 ? '20000' :
                  filters.rentMin === 20000 && filters.rentMax === 40000 ? '40000' : 'custom'
                }
                onChange={(e) => {
                  setPage(1);
                  const val = e.target.value;
                  if (val === 'all') setFilters(p => ({ ...p, rentMin: undefined, rentMax: undefined }));
                  else if (val === '10000') setFilters(p => ({ ...p, rentMin: undefined, rentMax: 10000 }));
                  else if (val === '20000') setFilters(p => ({ ...p, rentMin: 10000, rentMax: 20000 }));
                  else if (val === '40000') setFilters(p => ({ ...p, rentMin: 20000, rentMax: 40000 }));
                }}
                className="h-11 appearance-none rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-sm font-semibold text-gray-700 outline-none focus:ring-2 focus:ring-brand-amber shadow-sm"
              >
                <option value="all">Budget: ₹10 - ₹1,150,000+</option>
                <option value="10000">Under ₹10,000</option>
                <option value="20000">₹10,000 - ₹20,000</option>
                <option value="40000">₹20,000 - ₹40,000</option>
                {(filters.rentMin || filters.rentMax) && ![10000, 20000, 40000].includes(filters.rentMax || 0) && (
                  <option value="custom">Custom Range</option>
                )}
              </select>
              <ChevronDown size={13} className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-500" />
            </div>

            <div className="relative">
              <select
                aria-label="Listing type"
                value={filters.types.length === 0 ? 'all' : filters.types[0]}
                onChange={(e) => {
                  setPage(1);
                  const val = e.target.value;
                  if (val === 'all') setFilters(p => ({ ...p, types: [] }));
                  else if (val === 'room') setFilters(p => ({ ...p, types: ['room', 'flatmate'] }));
                  else setFilters(p => ({ ...p, types: [val] }));
                }}
                className="h-11 appearance-none rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-sm font-semibold text-gray-700 outline-none focus:ring-2 focus:ring-brand-amber shadow-sm"
              >
                <option value="all">All Listing Types</option>
                <option value="flat">Entire Flat / Apartment</option>
                <option value="room">Flatmate & Private Room</option>
                <option value="pg">PG & Co-Living Hostel</option>
                <option value="building">Real Estate & Villa / House</option>
              </select>
              <ChevronDown size={13} className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-500" />
            </div>

            {/* The rail carries these on desktop; this stays as the small-screen equivalent. */}
            <button 
              onClick={() => setShowAdvanced(!showAdvanced)}
              className="flex h-11 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition-colors shadow-sm lg:hidden"
            >
              <SlidersHorizontal size={14} className="text-gray-600" />
              More Filters{activeCount > 0 ? ` (${activeCount})` : ''}
            </button>
            
            <div className="flex items-center gap-2">
              <button onClick={() => setPage(1)} className="flex h-11 shrink-0 items-center justify-center rounded-lg bg-brand-amber px-6 text-sm font-bold text-white hover:bg-brand-amber-dark transition-colors shadow-sm gap-2" title="Search">
                <Search size={16} /> <span className="hidden sm:inline">Search</span>
              </button>

              <button
                onClick={() => { setFilters(EMPTY_FILTERS); setPage(1); setGeoError(null); }}
                className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-transparent text-gray-500 hover:bg-black/10 transition-all ${activeCount > 0 ? 'opacity-100' : 'opacity-40 pointer-events-none'}`}
                title="Clear filters"
              >
                <FilterX size={18} />
              </button>
            </div>
          </div>


          {/* Advanced Filters */}
          {showAdvanced && (
            <div className="w-full mt-2 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 p-4 bg-white rounded-lg border border-brand-ink shadow-[2px_2px_0px_var(--color-brand-ink)]">
              
              <div className="flex flex-col gap-1.5">
                <label className="text-xs font-bold uppercase tracking-widest text-gray-500" htmlFor="browse-bhks">Bedrooms (BHK)</label>
                <div className="relative">
                  <select
                    id="browse-bhks"
                    value={filters.bhks.length === 0 ? 'all' : filters.bhks[0]}
                    onChange={(e) => {
                      setPage(1);
                      const val = e.target.value;
                      if (val === 'all') setFilters(p => ({ ...p, bhks: [] }));
                      else setFilters(p => ({ ...p, bhks: [Number(val)] }));
                    }}
                    className="w-full h-10 appearance-none rounded-lg border border-gray-300 bg-white pl-3 pr-8 text-sm outline-none focus:border-brand-amber"
                  >
                    <option value="all">Any Bedroom</option>
                    <option value="1">1 BHK</option>
                    <option value="2">2 BHK</option>
                    <option value="3">3 BHK</option>
                    <option value="4">4+ BHK</option>
                  </select>
                  <ChevronDown size={13} className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-500" />
                </div>
              </div>

              <div className="flex flex-col gap-1.5">
                <label className="text-xs font-bold uppercase tracking-widest text-gray-500" htmlFor="browse-furnishing">Furnishing</label>
                <div className="relative">
                  <select
                    id="browse-furnishing"
                    value={filters.furnishing.length === 0 ? 'all' : filters.furnishing[0]}
                    onChange={(e) => {
                      setPage(1);
                      const val = e.target.value;
                      if (val === 'all') setFilters(p => ({ ...p, furnishing: [] }));
                      else setFilters(p => ({ ...p, furnishing: [val] }));
                    }}
                    className="w-full h-10 appearance-none rounded-lg border border-gray-300 bg-white pl-3 pr-8 text-sm outline-none focus:border-brand-amber"
                  >
                    <option value="all">Any Furnishing</option>
                    <option value="furnished">Fully Furnished</option>
                    <option value="semi_furnished">Semi Furnished</option>
                    <option value="unfurnished">Unfurnished</option>
                  </select>
                  <ChevronDown size={13} className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-500" />
                </div>
              </div>
              
              <div className="flex flex-col gap-1.5">
                <label className="text-xs font-bold uppercase tracking-widest text-gray-500" htmlFor="browse-gender">Gender Preference</label>
                <div className="relative">
                  <select
                    id="browse-gender"
                    value={filters.gender || 'any'}
                    onChange={(e) => {
                      setPage(1);
                      const val = e.target.value;
                      if (val === 'any') setFilters(p => ({ ...p, gender: undefined }));
                      else setFilters(p => ({ ...p, gender: val }));
                    }}
                    className="w-full h-10 appearance-none rounded-lg border border-gray-300 bg-white pl-3 pr-8 text-sm outline-none focus:border-brand-amber"
                  >
                    <option value="any">Any</option>
                    <option value="male">Male only</option>
                    <option value="female">Female only</option>
                  </select>
                  <ChevronDown size={13} className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-500" />
                </div>
              </div>

            </div>
          )}

          {/* ── View mode toggle ── */}
          <div className="flex w-full sm:w-auto sm:ml-auto h-11 shrink-0 overflow-hidden rounded-full border border-slate-200 bg-white shadow-sm p-1 gap-1">
            
            {/* List (mobile only) */}
            <button
              onClick={() => setViewMode('list')}
              className={`md:hidden flex flex-1 justify-center items-center gap-1.5 px-4 text-sm font-semibold rounded-full transition-colors ${!showMap ? 'bg-slate-100 text-gray-900' : 'text-gray-500 hover:bg-slate-50'}`}
            >
              <List size={14} /> List
            </button>

            {/* Map */}
            <button
              onClick={() => { setViewMode('map'); }}
              className={`flex flex-1 md:flex-none justify-center items-center gap-1.5 px-4 text-sm font-semibold rounded-full transition-colors ${viewMode === 'map' ? 'bg-slate-100 text-gray-900' : 'text-gray-500 hover:bg-slate-50'}`}
            >
              <MapIcon size={14} /> Map
            </button>

            {/* Nearby */}
            <button
              onClick={switchToNearby}
              className={`flex flex-1 md:flex-none justify-center items-center gap-1.5 px-4 text-sm font-semibold rounded-full transition-colors ${viewMode === 'nearby' ? 'bg-slate-100 text-gray-900' : 'text-gray-500 hover:bg-slate-50'}`}
              title="Show listings near your current location"
            >
              {geoLoading
                ? <Loader2 size={14} className="animate-spin" />
                : <LocateFixed size={14} />
              }
              <span className="hidden sm:inline">Nearby</span>
            </button>

            {/* Locality filter */}
            <DD activeDropdown={activeDropdown} setActiveDropdown={setActiveDropdown} id="locality"
              trigger={<><List size={14} className="text-gray-500 hidden sm:block" /><span className={`text-gray-700 max-w-[90px] truncate ${viewMode === 'locality' ? 'font-bold text-gray-900' : ''}`}>{localityLabel}</span></>}
              width="w-72"
              align="right"
              triggerClassName="flex flex-1 md:flex-none justify-center items-center gap-1.5 px-4 text-sm font-semibold rounded-full transition-colors text-gray-500 hover:bg-slate-50"
            >
              <h4 className="mb-3 text-[10px] font-bold uppercase tracking-widest text-gray-400">Filter by Locality</h4>
              {filters.localityIds.length > 0 && (
                <button
                  onClick={() => { setFilters((p) => ({ ...p, localityIds: [] })); setViewMode('list'); }}
                  className="mb-2 text-xs font-semibold text-brand-amber hover:underline"
                >
                  Clear locality filter
                </button>
              )}
              <div className="max-h-64 space-y-2 overflow-y-auto pr-1">
                {localities
                  ? [...localities].sort((a, b) => b.listing_count - a.listing_count).map((loc) => (
                    <Cb
                      key={loc.id}
                      label={`${loc.name} (${loc.listing_count})`}
                      checked={filters.localityIds.includes(loc.id)}
                      onChange={() => { toggle('localityIds', loc.id); setViewMode('locality'); }}
                    />
                  ))
                  : <p className="text-sm text-gray-400">Loading localities…</p>}
              </div>
            </DD>
          </div>
        </div>

        {/* Geo error pill */}
        {geoError && (
          <span className="text-xs text-red-500 bg-red-50 border border-red-200 px-2 py-1 rounded-lg">{geoError}</span>
        )}
      </div>

      {/* ═══ CONTENT ══════════════════════════════════════════════════ */}
      <div className="flex flex-col lg:flex-row items-start gap-6 relative">

        {/* Category filter rail: sticky left column, the reference layout. Hidden once the map is open on small screens. */}
        <div className={`w-full lg:w-[264px] ${showMap ? 'hidden lg:block' : 'block'}`}>
          <FilterRail
            filters={filters}
            setFilters={setFilters}
            localities={localities}
            onPageReset={() => setPage(1)}
            toggle={(key, value) => toggle(key as 'types' | 'bhks' | 'localityIds' | 'amenities' | 'furnishing', value as never)}
          />
        </div>

        {/* Listings */}
        <div className={`flex-col w-full min-w-0 ${showMap ? 'hidden md:flex md:w-[50%]' : 'flex'}`}>
          <BrowseAdStrip />

          <div className="mb-4 flex items-center justify-between">
            <p className="text-sm font-semibold text-gray-500" aria-live="polite">
              {isLoading ? 'Loading…' : page1 ? `${page1.meta.total ?? page1.data.length} results` : ''}
            </p>
            {viewMode === 'nearby' && userPos && (
              <span className="text-xs text-blue-600 bg-blue-50 border border-blue-200 px-2 py-1 rounded-full flex items-center gap-1">
                <LocateFixed size={11} /> Showing listings within 10km of you
              </span>
            )}
          </div>

          <div className={`grid gap-5 ${showMap ? 'grid-cols-1 xl:grid-cols-2' : 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-3'}`}>
            {page1?.data.map((listing) => (
              <ListingCard key={listing.id} listing={listing} />
            ))}
          </div>

          {page1?.data.length === 0 && !isLoading && (
            <div className="py-24 text-center border-2 border-dashed border-gray-200 rounded-[14px]">
              <h3 className="text-lg font-bold text-gray-800">No listings found</h3>
              <p className="mt-2 text-sm text-gray-500">
                {viewMode === 'nearby'
                  ? 'No listings found within 10km of your location. Try expanding to Map view.'
                  : 'Try adjusting your filters.'}
              </p>
            </div>
          )}

          {page1 && page1.meta.total_pages > 1 && (
            <div className="mt-10 mb-8 flex items-center justify-center gap-3">
              <button disabled={page <= 1} onClick={() => setPage((p) => p - 1)} className="rounded-lg border border-brand-ink bg-white px-4 py-2 text-sm font-semibold disabled:opacity-40 hover:bg-gray-50">Previous</button>
              <span className="text-sm font-medium text-gray-500">Page {page} of {page1.meta.total_pages}</span>
              <button disabled={page >= page1.meta.total_pages} onClick={() => setPage((p) => p + 1)} className="rounded-lg border border-brand-ink bg-white px-4 py-2 text-sm font-semibold disabled:opacity-40 hover:bg-gray-50">Next</button>
            </div>
          )}
        </div>

        {/* Map */}
        {showMap && (
          <div className={`sticky top-[88px] -mx-4 md:mx-0 w-[calc(100%+2rem)] md:w-[50%] h-[75vh] md:h-[calc(100vh-120px)] overflow-hidden md:rounded-[14px] md:border md:border-brand-ink md:shadow-[4px_4px_0px_var(--color-brand-ink)] ${showMap ? 'block' : 'hidden md:block'}`}>
            <BrowseMap
              localities={localities ?? []}
              userPos={userPos}
              viewMode={viewMode}
              onLocalityClick={handleLocalityClick}
              selectedLocalityIds={filters.localityIds}
            />
            {/* Re-locate button */}
            <button
              onClick={requestLocation}
              className="absolute bottom-6 right-6 z-[400] flex items-center gap-1.5 rounded-lg border border-brand-ink bg-white px-3 py-2 text-xs font-bold shadow-[2px_2px_0px_var(--color-brand-ink)] hover:bg-brand-amber-soft transition-colors"
              title="Use my current location"
            >
              {geoLoading ? <Loader2 size={12} className="animate-spin" /> : <LocateFixed size={12} />}
              {userPos ? 'Re-locate' : 'My location'}
            </button>
          </div>
        )}
      </div>

      {/* Floating Mobile Map/List Toggle */}
      <div className="fixed bottom-8 left-1/2 -translate-x-1/2 z-[500] md:hidden">
        <button
          onClick={() => setViewMode(showMap ? 'list' : 'map')}
          className="flex items-center gap-2 rounded-full bg-[#2A624B] px-6 py-3 text-sm font-bold text-white shadow-lg transition-transform active:scale-95"
        >
          {showMap ? (
            <><List size={16} /> List</>
          ) : (
            <><MapIcon size={16} /> Map</>
          )}
        </button>
      </div>
    </div>
  );
}


