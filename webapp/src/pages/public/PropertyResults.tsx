import { useRef, useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, ChevronDown, ChevronRight, ChevronUp, Heart, House, LayoutGrid, List, MapPin, Search, SlidersHorizontal, X } from 'lucide-react';
import { listingsApi, EMPTY_FILTERS, type ListingFilters } from '@/api/listings';
import { referenceApi } from '@/api/reference';
import { favoritesApi } from '@/api/favorites';
import { useAuth } from '@/auth/AuthContext';
import { SponsoredStrip } from '@/components/ads/SponsoredStrip';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import { formatRupees, isVideoUrl } from '@/lib/format';
import type { Listing } from '@/types/models';

const field = 'min-h-10 min-w-0 rounded-lg border border-slate-300 bg-white px-3 text-sm focus-visible:outline-2 focus-visible:outline-brand-navy';
const primary = 'disabled:opacity-50 inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-brand-navy px-4 text-sm font-bold text-white hover:bg-brand-navy-dark';
const STEPS = [5000, 10000, 15000, 20000, 25000, 30000, 40000, 50000, 75000, 100000];
const TYPES = [['flat', 'Entire flat'], ['room', 'Private room'], ['flatmate', 'Flatmate'], ['pg', 'PG'], ['building', 'Building']] as const;
const HEADINGS: Record<string, string> = { flat: 'Flats for rent in Bengaluru', room: 'Rooms for rent in Bengaluru', flatmate: 'Flatmates in Bengaluru', pg: 'PGs in Bengaluru' };
const SORTS = [['relevance', 'Relevance'], ['recent', 'Newest'], ['rent_asc', 'Rent: low to high'], ['rent_desc', 'Rent: high to low']] as const;
const GENDER: Record<string, string> = { male: 'Men', female: 'Women', any: 'Anyone' };

/** Property search (flats, rooms, flatmates) in the same results layout every directory category uses. */
export function PropertyResults() {
  const [params, setParams] = useSearchParams();
  const { isAuthenticated } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const queryClient = useQueryClient();
  const comparison = useRef<HTMLDialogElement>(null);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [selected, setSelected] = useState<Listing[]>([]);
  const [view, setView] = useState<'grid' | 'list'>('grid');

  const get = (key: string) => params.get(key) ?? '';
  const q = get('q');
  const type = get('type');
  const sortParam = get('sort');
  const sort = (SORTS.some(([v]) => v === sortParam) ? sortParam : 'relevance') as ListingFilters['sort'];
  const page = Math.max(1, Number(get('page')) || 1);
  const filters: ListingFilters = {
    ...EMPTY_FILTERS,
    q: q || undefined,
    types: type ? [type] : [],
    bhks: get('bhk') ? [Number(get('bhk'))] : [],
    furnishing: get('furnishing') ? [get('furnishing')] : [],
    localityIds: get('locality') ? [Number(get('locality'))] : [],
    gender: get('gender') || undefined,
    rentMin: get('min') ? Number(get('min')) : undefined,
    rentMax: get('max') ? Number(get('max')) : undefined,
    sort,
  };

  const localities = useQuery({ queryKey: ['localities'], queryFn: () => referenceApi.localities() });
  const list = useQuery({
    queryKey: ['listings', 'results', filters, page],
    queryFn: () => listingsApi.list(filters, page, 12),
    placeholderData: (previous) => previous,
  });
  const favorite = useMutation({
    mutationFn: (listing: Listing) => (listing.is_favorite ? favoritesApi.remove(listing.id) : favoritesApi.add(listing.id)),
    onSettled: () => Promise.all([queryClient.invalidateQueries({ queryKey: ['listings', 'results'] }), queryClient.invalidateQueries({ queryKey: ['favorites'] })]),
  });

  const rows = list.data?.data ?? [];
  const total = list.data?.meta.total;
  const lastPage = list.data?.meta.total_pages ?? 1;
  const update = (key: string, value: string) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value); else next.delete(key);
    if (key !== 'page') next.delete('page');
    setParams(next);
  };
  const clear = () => setParams(new URLSearchParams());
  const onSearch = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    update('q', String(new FormData(e.currentTarget).get('q') ?? '').trim());
  };
  const toggleCompare = (listing: Listing) => setSelected((prev) => prev.some((i) => i.id === listing.id)
    ? prev.filter((i) => i.id !== listing.id) : prev.length < 3 ? [...prev, listing] : prev);
  const save = (listing: Listing) => {
    if (!isAuthenticated) { navigate('/login', { state: { from: location.pathname + location.search } }); return; }
    favorite.mutate(listing);
  };

  const localityName = (id: string) => localities.data?.find((l) => String(l.id) === id)?.name ?? id;
  const sections = [
    { name: 'Property type', key: 'type', options: TYPES.map(([value, label]) => ({ value, label })) },
    { name: 'Locality', key: 'locality', options: (localities.data ?? []).map((l) => ({ value: String(l.id), label: l.name })) },
    { name: 'Bedrooms', key: 'bhk', options: ['1', '2', '3', '4'].map((v) => ({ value: v, label: v === '4' ? '4+ BHK' : `${v} BHK` })) },
    { name: 'Furnishing', key: 'furnishing', options: [['furnished', 'Furnished'], ['semi_furnished', 'Semi-furnished'], ['unfurnished', 'Unfurnished']].map(([value, label]) => ({ value, label })) },
    { name: 'Suitable for', key: 'gender', options: [{ value: 'male', label: 'Men' }, { value: 'female', label: 'Women' }] },
  ];
  const chipLabel = (key: string, value: string) => {
    if (key === 'min') return `From ${formatRupees(Number(value))}`;
    if (key === 'max') return `Up to ${formatRupees(Number(value))}`;
    if (key === 'locality') return localityName(value);
    return sections.find((s) => s.key === key)?.options.find((o) => o.value === value)?.label ?? value;
  };
  const active = ['type', 'locality', 'bhk', 'furnishing', 'gender', 'min', 'max'].map((k) => [k, get(k)] as const).filter(([, v]) => v);
  const facts = (l: Listing) => [l.bhk ? `${l.bhk} BHK` : '', l.furnishing_label].filter(Boolean).join(' · ');
  const photo = (l: Listing) => l.photos.find((p) => !isVideoUrl(p));

  return (
    <div className="mx-auto max-w-7xl px-4 pb-24 pt-4 sm:px-6 lg:px-8">
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-xs text-slate-600">
        <Link to="/">Home</Link><ChevronRight size={12} aria-hidden /><span aria-current="page">Properties</span>
      </nav>
      <h1 className="mt-3 text-[clamp(1.4rem,5.7vw,2rem)] font-extrabold leading-tight tracking-tight text-brand-ink">{HEADINGS[type] ?? 'Properties for rent in Bengaluru'}</h1>
      <p aria-live="polite" className="mt-1 text-sm text-slate-700">{total === undefined ? 'Finding properties…' : `${total} ${total === 1 ? 'property' : 'properties'} found`}</p>

      <form onSubmit={onSearch} role="search" className="mt-4 grid gap-2.5 sm:max-w-5xl sm:grid-cols-[minmax(10rem,1fr)_minmax(0,2.3fr)_auto]">
        <label className={`flex items-center gap-2 ${field}`}>
          <MapPin size={18} aria-hidden />
          <select aria-label="Area" value={get('locality')} onChange={(e) => update('locality', e.target.value)} className="min-h-10 min-w-0 flex-1 bg-transparent font-semibold">
            <option value="">Bengaluru</option>
            {(localities.data ?? []).map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
          </select>
        </label>
        <label className={`flex items-center gap-2 ${field}`}>
          <Search size={18} aria-hidden />
          <input key={q} aria-label="Search listings" name="q" type="search" defaultValue={q} placeholder="Search flats, rooms, or landmarks" className="min-h-10 min-w-0 flex-1 bg-transparent" />
        </label>
        <button className={primary}><Search size={18} aria-hidden /> Search</button>
      </form>

      <div className="mt-5 grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)]">
        <aside id="property-filters" aria-label="Filters" className={`${filtersOpen ? 'block' : 'hidden'} rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:sticky lg:top-44 lg:block`}>
          <div className="flex items-center justify-between gap-2"><h2 className="text-lg font-extrabold">Filters</h2>
            <button onClick={clear} className="text-sm font-semibold text-brand-navy">Clear all</button>
          </div>
          <fieldset className="mt-3 border-t border-slate-200 pt-3">
            <h3 className="mb-2 text-sm font-bold">Monthly budget</h3>
            <div className="grid grid-cols-2 gap-2">
              {(['min', 'max'] as const).map((key, i) => (
                <label key={key} className="relative block">
                  <select value={get(key)} onChange={(e) => update(key, e.target.value)} aria-label={i === 0 ? 'Minimum monthly budget' : 'Maximum monthly budget'} className={`w-full appearance-none pr-8 ${field}`}>
                    <option value="">{i === 0 ? 'Min' : 'Max'}</option>
                    {STEPS.map((step) => <option key={step} value={step}>{formatRupees(step)}{i === 1 && step === STEPS[STEPS.length - 1] ? '+' : ''}</option>)}
                  </select>
                  <ChevronDown size={16} aria-hidden className="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-600" />
                </label>
              ))}
            </div>
          </fieldset>
          {sections.map((section) => section.options.length > 0 && (
            <details key={section.key} open className="group mt-3 border-t border-slate-200 pt-3">
              <summary className="flex cursor-pointer list-none items-center justify-between text-sm font-bold [&::-webkit-details-marker]:hidden">
                {section.name}<ChevronUp size={16} aria-hidden className="text-slate-600 transition-transform group-[:not([open])]:rotate-180" />
              </summary>
              <div className="mt-1">
                {section.options.map((option) => <label key={option.value} className="flex min-h-8 items-center gap-2 text-sm">
                  <input type="checkbox" checked={get(section.key) === option.value} onChange={(e) => update(section.key, e.target.checked ? option.value : '')} className="h-4 w-4 accent-brand-navy" />
                  {option.label}
                </label>)}
              </div>
            </details>
          ))}
          <button className={`${primary} mt-3 w-full lg:hidden`} onClick={() => setFiltersOpen(false)}>Show results</button>
        </aside>

        <section aria-label="Results" className="min-w-0">
          <div className="mb-4"><SponsoredStrip placement="browse_top" /></div>
          <div className="mb-4 flex flex-wrap items-center gap-2 sm:gap-3">
            <button aria-controls="property-filters" aria-expanded={filtersOpen} onClick={() => setFiltersOpen(!filtersOpen)}
              className={`inline-flex flex-1 items-center justify-center gap-2 border-brand-navy font-bold text-brand-navy lg:hidden ${field}`}>
              <SlidersHorizontal size={16} aria-hidden /> Filters{active.length ? ` (${active.length})` : ''}
            </button>
            <div className="order-last flex w-full flex-wrap gap-2 lg:order-first lg:w-auto lg:flex-1">
              {active.map(([key, value]) => <button key={key} onClick={() => update(key, '')} aria-label={`Remove ${chipLabel(key, value)} filter`}
                className="inline-flex min-h-8 items-center gap-2 rounded-full border border-slate-200 bg-blue-50 px-3 text-xs font-medium">
                {chipLabel(key, value)} <X size={13} aria-hidden />
              </button>)}
            </div>
            <select aria-label="Sort" value={sort} onChange={(e) => update('sort', e.target.value === 'relevance' ? '' : e.target.value)} className={`flex-1 sm:flex-none ${field}`}>
              {SORTS.map(([v, label]) => <option key={v} value={v}>{label}</option>)}
            </select>
            <div aria-label="Result view" role="group" className="mx-auto inline-flex overflow-hidden rounded-xl border border-slate-300 bg-white sm:mx-0">
              {([['grid', LayoutGrid, 'Grid'], ['list', List, 'List']] as const).map(([mode, Icon, label]) =>
                <button key={mode} onClick={() => setView(mode)} aria-label={`${label} view`} aria-pressed={view === mode}
                  className="grid h-10 w-12 place-items-center border-r border-slate-200 last:border-r-0 aria-pressed:bg-brand-navy aria-pressed:text-white"><Icon size={17} aria-hidden /></button>)}
            </div>
          </div>

          {list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} />
            : list.isLoading ? <SkeletonGrid />
            : rows.length === 0 ? (
              <EmptyState title={active.length || q ? 'No properties match these filters' : 'No properties listed yet'}
                action={active.length || q ? <button onClick={clear} className={primary}>Clear filters</button> : undefined} />
            ) : (
              <ul className={`grid gap-4 ${view === 'grid' ? 'sm:grid-cols-2 lg:grid-cols-3' : ''}`}>
                {rows.map((listing) => {
                  const img = photo(listing);
                  const checked = selected.some((i) => i.id === listing.id);
                  return (
                    <li key={listing.id} className={`relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm ${view === 'list' ? 'sm:grid sm:grid-cols-[14rem_minmax(0,1fr)]' : ''}`}>
                      <div className={`relative grid place-items-center bg-gradient-to-br from-brand-navy-soft to-brand-amber-soft text-brand-navy ${view === 'list' ? 'min-h-36' : 'aspect-[5/3]'}`}>
                        {img ? <img src={img} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover" /> : <House size={56} strokeWidth={1.4} aria-hidden className="opacity-70" />}
                        <span className="absolute left-3 top-3 rounded-full bg-white/95 px-2.5 py-1 text-xs font-bold text-brand-navy shadow-sm">{listing.type_label}</span>
                        <button aria-label={listing.is_favorite ? 'Remove saved property' : 'Save property'} aria-pressed={listing.is_favorite} onClick={() => save(listing)}
                          className="absolute right-3 top-3 grid h-10 w-10 place-items-center rounded-xl bg-white shadow"><Heart size={19} className={listing.is_favorite ? 'fill-brand-navy text-brand-navy' : ''} aria-hidden /></button>
                      </div>
                      <div className="min-w-0 px-4 pb-1 pt-2.5">
                        <Link to={`/listings/${listing.id}`} className="block focus-visible:outline-2 focus-visible:outline-brand-navy">
                          <span className="block text-lg font-extrabold leading-tight">{formatRupees(listing.rent)} <span className="text-xs font-normal">/ month</span></span>
                          <h2 className="mt-1 truncate text-base font-extrabold">{listing.title}</h2>
                          <span className="mt-1 flex items-center gap-1.5 text-sm text-slate-700"><MapPin size={15} aria-hidden /> {[listing.locality, listing.city].filter(Boolean).join(', ') || 'Bengaluru'}</span>
                          <span className="mt-1.5 block truncate text-sm text-slate-700">{facts(listing)}</span>
                          <span className="mt-0.5 block text-xs text-slate-500">{listing.recency_label}</span>
                        </Link>
                        <div className="mt-2 flex items-center justify-between gap-2 border-t border-slate-200">
                          <label className="flex min-h-9 items-center gap-2 text-sm">
                            <input type="checkbox" checked={checked} disabled={!checked && selected.length >= 3} onChange={() => toggleCompare(listing)} className="h-4 w-4 accent-brand-navy" /> Compare
                          </label>
                          <Link to={`/listings/${listing.id}`} className="flex min-h-9 items-center gap-1.5 text-sm font-bold text-brand-navy">View details <ArrowRight size={16} aria-hidden /></Link>
                        </div>
                      </div>
                    </li>
                  );
                })}
              </ul>
            )}
          {lastPage > 1 && <nav aria-label="Pagination" className="mt-4 flex items-center justify-between gap-2">
            <button disabled={page === 1} className={`${field} disabled:opacity-50`} onClick={() => update('page', String(page - 1))}>Previous</button>
            <span className="text-sm">Page {page} of {lastPage}</span>
            <button disabled={page >= lastPage} className={`${field} disabled:opacity-50`} onClick={() => update('page', String(page + 1))}>Next</button>
          </nav>}
        </section>
      </div>

      {selected.length > 0 && <div className="fixed inset-x-3 bottom-20 z-[90] mx-auto flex max-w-6xl items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-lg sm:px-5 lg:bottom-2">
        <span aria-live="polite" className="shrink-0 text-sm font-extrabold">{selected.length} selected</span>
        <div className="hidden min-w-0 flex-1 gap-2 sm:flex">{selected.map((item) => <button key={item.id} onClick={() => toggleCompare(item)} className="flex min-w-0 items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs"><span className="truncate">{item.title}</span><X size={14} className="shrink-0" aria-hidden /><span className="sr-only">Remove</span></button>)}</div>
        <button className="ml-auto text-sm font-semibold text-brand-navy" onClick={() => setSelected([])}>Clear</button>
        <button className={primary} disabled={selected.length < 2} onClick={() => comparison.current?.showModal()}>Compare<span className="hidden sm:inline"> properties</span><ChevronRight size={16} aria-hidden /></button>
      </div>}
      <dialog ref={comparison} aria-labelledby="property-comparison-title" className="m-auto w-[calc(100%-2rem)] max-w-3xl rounded-2xl border border-slate-200 p-5 shadow-xl backdrop:bg-slate-950/50">
        <div className="mb-4 flex items-center justify-between gap-3"><h2 id="property-comparison-title" className="text-xl font-extrabold">Compare properties</h2>
          <form method="dialog"><button aria-label="Close comparison" className={field}><X size={18} aria-hidden /></button></form>
        </div>
        <div className="grid gap-3 sm:grid-cols-3">{selected.map((item) => <article key={item.id} className="rounded-xl border border-slate-200 p-3 text-sm">
          <h3 className="font-bold">{item.title}</h3>
          <p className="mt-1">{item.locality}</p>
          <p className="mt-1">Rent: {formatRupees(item.rent)} / month</p>
          <p className="mt-1">Deposit: {formatRupees(item.typical_deposit)}</p>
          <p className="mt-1">Type: {item.type_label}{item.bhk ? ` · ${item.bhk} BHK` : ''}</p>
          <p className="mt-1">Furnishing: {item.furnishing_label}</p>
          <p className="mt-1">Suitable for: {GENDER[item.gender_preference]}</p>
          <Link className="mt-2 inline-block font-bold text-brand-navy" to={`/listings/${item.id}`}>View details</Link>
        </article>)}</div>
      </dialog>
    </div>
  );
}
