import { useRef, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ArrowRight, ChevronDown, ChevronRight, ChevronUp, LayoutGrid, List, MapPin, Search, SlidersHorizontal, X } from 'lucide-react';
import { ApiException } from '@/api/client';
import { NotFound } from '@/pages/NotFound';
import { marketplaceApi } from '@/api/marketplace';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import { SponsoredStrip } from '@/components/ads/SponsoredStrip';
import { ResultCard } from '@/components/listing/ResultCard';
import { categoryIcon } from '@/lib/categoryIcons';
import { formatRupees } from '@/lib/format';
import { catalogPhoto, factsLine, locationOf, priceKeyFor, priceOf, readSaved, writeSaved } from '@/lib/catalogDisplay';
import type { CatalogFilter, CatalogListing } from '@/types/marketplace';

const field = 'min-h-10 min-w-0 rounded-lg border border-slate-300 bg-white px-3 text-sm focus-visible:outline-2 focus-visible:outline-brand-navy';
const primary = 'disabled:opacity-50 inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-brand-navy px-4 text-sm font-bold text-white hover:bg-brand-navy-dark';
const slider = 'pointer-events-none absolute inset-0 w-full appearance-none bg-transparent [&::-webkit-slider-thumb]:pointer-events-auto [&::-webkit-slider-thumb]:h-4 [&::-webkit-slider-thumb]:w-4 [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:border [&::-webkit-slider-thumb]:border-brand-navy [&::-webkit-slider-thumb]:bg-white [&::-moz-range-thumb]:pointer-events-auto [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-brand-navy [&::-moz-range-thumb]:bg-white';

// Budget steps per price attribute: monthly rents, salaries and fees sit in a narrow band; one-off prices span far more.
const STEPS: Record<string, number[]> = {
  monthly_rent: [5000, 8000, 10000, 12000, 15000, 20000, 25000, 30000, 40000, 50000],
  monthly_salary: [10000, 15000, 20000, 25000, 30000, 40000, 50000, 75000, 100000],
  default: [500, 1000, 2500, 5000, 10000, 25000, 50000, 100000, 250000, 500000],
};
// PG-specific wording kept from the original PG page; every other category uses the labels staff set on its fields.
const optionLabel = (slug: string, key: string, v: string) => {
  if (slug !== 'pg-rentals') return v;
  if (key === 'sharing') return ({ Single: 'Private', '2-sharing': 'Twin', '3-sharing': 'Triple' } as Record<string, string>)[v] ?? v;
  if (key === 'gender' && v === 'Any') return 'Co-living';
  return v;
};

export function CategoryResults({ slug }: { slug: string }) {
  const isPg = slug === 'pg-rentals';
  const [params, setParams] = useSearchParams();
  const comparison = useRef<HTMLDialogElement>(null);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [selected, setSelected] = useState<CatalogListing[]>([]);
  const [saved, setSaved] = useState(readSaved);
  const [view, setView] = useState<'grid' | 'list' | 'map'>('grid');
  const q = params.get('q') ?? '';
  const locality = params.get('locality') ?? '';
  const sort = params.get('sort') === 'title' ? 'title' : 'recent';
  const page = Math.max(1, Number(params.get('page')) || 1);

  const detail = useQuery({
    queryKey: ['marketplace', 'category', slug],
    queryFn: () => marketplaceApi.category(slug),
    retry: (count, error) => !(error instanceof ApiException && error.status === 404) && count < 2,
  });
  const filters: CatalogFilter[] = detail.data?.filters ?? [];
  const priceKey = priceKeyFor(filters.filter((f) => f.type === 'number').map((f) => f.key));
  const steps = STEPS[priceKey ?? ''] ?? STEPS.default;
  const [floor, ceiling] = [steps[0], steps[steps.length - 1]];
  const budget = priceKey ? (['min', 'max'] as const).map((bound) => [`a.${priceKey}.${bound}`, params.get(`a.${priceKey}.${bound}`) ?? ''] as const) : [];
  const choiceFilters = filters.filter((f) => f.type === 'select' || f.type === 'multiselect' || f.type === 'boolean');
  const choiceParams = choiceFilters.map((f) => [`a.${f.key}`, params.get(`a.${f.key}`) ?? ''] as const);
  const attr = Object.fromEntries([
    ...budget.map(([key, v]) => [`attr[${priceKey}][${key.endsWith('.min') ? 'min' : 'max'}]`, v]),
    ...choiceParams.map(([key, v]) => [`attr[${key.slice(2)}]`, v]),
  ].filter(([, v]) => v));

  const list = useQuery({
    queryKey: ['marketplace', 'results', slug, { locality, q, sort, page, attr }],
    queryFn: () => marketplaceApi.listings({ category: slug, locality, q, sort, page, attr }),
    placeholderData: (previous) => previous,
    enabled: detail.isSuccess,
  });
  const active = [['locality', locality] as const, ...budget, ...choiceParams].filter(([, entry]) => entry);
  const rows = list.data?.data ?? [];
  const total = list.data?.meta.total;
  const name = detail.data?.category.name ?? '';
  const Icon = categoryIcon(detail.data?.category.icon);
  const noun = isPg ? ['property', 'properties'] : slug === 'jobs' ? ['job', 'jobs'] : ['result', 'results'];

  const update = (key: string, nextValue: string) => {
    const next = new URLSearchParams(params);
    if (nextValue) next.set(key, nextValue); else next.delete(key);
    if (key !== 'page') next.delete('page');
    setParams(next);
  };
  const clear = () => setParams(new URLSearchParams());
  const onSearch = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    update('q', String(new FormData(event.currentTarget).get('q') ?? '').trim());
  };
  const toggleSaved = (listingSlug: string) => {
    const next = saved.includes(listingSlug) ? saved.filter((item) => item !== listingSlug) : [...saved, listingSlug];
    setSaved(next);
    writeSaved(next);
  };
  const toggleCompare = (listing: CatalogListing) => {
    setSelected((previous) => previous.some((item) => item.id === listing.id)
      ? previous.filter((item) => item.id !== listing.id)
      : previous.length < 3 ? [...previous, listing] : previous);
  };
  const localities = detail.data?.localities ?? [];
  const chipLabel = (key: string, entry: string) => {
    if (key === 'locality') return localities.find((item) => item.slug === entry)?.name ?? entry;
    if (priceKey && key.startsWith(`a.${priceKey}.`)) return `${key.endsWith('.min') ? 'From' : 'Up to'} ${formatRupees(Number(entry))}`;
    const f = choiceFilters.find((item) => `a.${item.key}` === key);
    if (f?.type === 'boolean') return `${f.label}: ${entry === 'true' ? 'Yes' : 'No'}`;
    if (isPg && key === 'a.sharing') return ({ Single: 'Private', '2-sharing': 'Twin sharing', '3-sharing': 'Triple sharing' } as Record<string, string>)[entry] ?? entry;
    return f ? optionLabel(slug, f.key, entry) : entry;
  };
  const filterSections = [
    { name: 'Locality', key: 'locality', options: localities.map((item) => ({ value: item.slug, label: item.name })) },
    ...choiceFilters.map((f) => ({
      name: isPg && f.key === 'sharing' ? 'Sharing type' : f.label,
      key: `a.${f.key}`,
      options: f.type === 'boolean'
        ? [{ value: 'true', label: 'Yes' }, { value: 'false', label: 'No' }]
        : (f.options ?? []).map((o) => ({ value: o, label: optionLabel(slug, f.key, o) })),
    })),
  ];
  const href = (listing: CatalogListing) => `/directory/${slug}/${listing.slug}`;

  if (detail.error instanceof ApiException && detail.error.status === 404) return <NotFound />;

  return (
    <div className="mx-auto max-w-7xl px-4 pb-24 pt-4 sm:px-6 lg:px-8">
      <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-xs text-slate-600">
        <Link to="/">Home</Link><ChevronRight size={12} aria-hidden />
        {isPg ? <Link to="/browse">Listings</Link> : <Link to="/directory">All categories</Link>}
        <ChevronRight size={12} aria-hidden /><span aria-current="page">{isPg ? 'PGs & Hostels' : name}</span>
      </nav>
      <h1 className="mt-3 text-[clamp(1.4rem,5.7vw,2rem)] font-extrabold leading-tight tracking-tight text-brand-ink">
        {isPg ? 'PGs & Hostels in Bengaluru' : name ? `${name} in Bengaluru` : ' '}
      </h1>
      <p aria-live="polite" className="mt-1 text-sm text-slate-700">{total === undefined ? 'Finding listings…' : `${total} ${total === 1 ? noun[0] : noun[1]} found`}</p>

      <form onSubmit={onSearch} role="search" className="mt-4 grid gap-2.5 sm:max-w-5xl sm:grid-cols-[minmax(10rem,1fr)_minmax(0,2.3fr)_auto]">
        <label className={`flex items-center gap-2 ${field}`}>
          <MapPin size={18} aria-hidden />
          <select aria-label="Area" value={locality} onChange={(e) => update('locality', e.target.value)} className="min-h-10 min-w-0 flex-1 bg-transparent font-semibold">
            <option value="">Bengaluru</option>
            {localities.map((item) => <option value={item.slug} key={item.slug}>{item.name}</option>)}
          </select>
        </label>
        <label className={`flex items-center gap-2 ${field}`}>
          <Search size={18} aria-hidden />
          <input key={q} aria-label="Search" name="q" type="search" defaultValue={q} placeholder={isPg ? 'Search PGs, hostels, or landmarks' : `Search ${name.toLowerCase() || 'listings'}`} className="min-h-10 min-w-0 flex-1 bg-transparent" />
        </label>
        <button className={primary}><Search size={18} aria-hidden /> Search</button>
      </form>

      <div className="mt-5 grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)]">
        <aside id="results-filters" aria-label="Filters" className={`${filtersOpen ? 'block' : 'hidden'} rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:sticky lg:top-44 lg:block`}>
          <div className="flex items-center justify-between gap-2"><h2 className="text-lg font-extrabold">Filters</h2>
            <button onClick={clear} className="text-sm font-semibold text-brand-navy">Clear all</button>
          </div>
          {priceKey && (
            <fieldset className="mt-3 border-t border-slate-200 pt-3">
              <h3 className="mb-2 text-sm font-bold">{isPg ? 'Monthly budget' : filters.find((f) => f.key === priceKey)?.label.replace(' (₹)', '') ?? 'Price'}</h3>
              <div className="grid grid-cols-2 gap-2">
                {budget.map(([key, entry], index) => (
                  <label key={key} className="relative block">
                    <select value={entry} onChange={(e) => update(key, e.target.value)}
                      aria-label={`${index === 0 ? 'Minimum' : 'Maximum'} ${isPg ? 'monthly budget' : 'price'}`} className={`w-full appearance-none pr-8 ${field}`}>
                      <option value="">{index === 0 ? 'Min' : 'Max'}</option>
                      {[...new Set([...steps, ...(entry ? [Number(entry)] : [])])].sort((a, b) => a - b)
                        .map((step) => <option key={step} value={step}>{formatRupees(step)}{index === 1 && step === ceiling ? '+' : ''}</option>)}
                    </select>
                    <ChevronDown size={16} aria-hidden className="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-600" />
                  </label>
                ))}
              </div>
              <div className="relative mt-3 h-5">
                <div className="absolute inset-x-2 top-1/2 h-0.5 bg-brand-navy" aria-hidden />
                {budget.map(([key, entry], index) => {
                  const start = Math.min(ceiling, Math.max(floor, Number(entry) || (index === 0 ? floor : ceiling)));
                  const commit = (input: HTMLInputElement) => {
                    const proposed = Number(input.value);
                    const other = Number(budget[index === 0 ? 1 : 0][1]) || (index === 0 ? ceiling : floor);
                    const next = index === 0 ? Math.min(proposed, other) : Math.max(proposed, other);
                    if (next !== start) update(key, String(next));
                    input.value = String(next);
                  };
                  return <input key={`slider:${key}:${entry}`} type="range" min={floor} max={ceiling} step={(ceiling - floor) / 100}
                    defaultValue={start} aria-label={index === 0 ? 'Adjust minimum budget' : 'Adjust maximum budget'}
                    onPointerUp={(event) => commit(event.currentTarget)} onKeyUp={(event) => commit(event.currentTarget)} className={slider} />;
                })}
              </div>
              <div className="flex justify-between text-xs text-slate-600"><span>{formatRupees(floor)}</span><span>{formatRupees(ceiling)}+</span></div>
            </fieldset>
          )}
          {filterSections.map((section) => section.options.length > 0 && (
            <details key={section.key} open className="group mt-3 border-t border-slate-200 pt-3">
              <summary className="flex cursor-pointer list-none items-center justify-between text-sm font-bold [&::-webkit-details-marker]:hidden">
                {section.name}<ChevronUp size={16} aria-hidden className="text-slate-600 transition-transform group-[:not([open])]:rotate-180" />
              </summary>
              <div className="mt-1">
                {section.options.map((option) => <label key={option.value} className="flex min-h-8 items-center gap-2 text-sm">
                  <input type="checkbox" checked={params.get(section.key) === option.value}
                    onChange={(e) => update(section.key, e.target.checked ? option.value : '')} className="h-4 w-4 accent-brand-navy" />
                  {option.label}
                </label>)}
              </div>
            </details>
          ))}
          <button className={`${primary} mt-3 w-full lg:hidden`} onClick={() => setFiltersOpen(false)}>Show results</button>
        </aside>

        <section aria-label="Results" className="min-w-0">
          <SponsoredStrip placement={`cat:${slug}`} />
          <div className="mb-4 flex flex-wrap items-center gap-2 sm:gap-3">
            <button aria-controls="results-filters" aria-expanded={filtersOpen} onClick={() => setFiltersOpen(!filtersOpen)}
              className={`inline-flex flex-1 items-center justify-center gap-2 border-brand-navy font-bold text-brand-navy lg:hidden ${field}`}>
              <SlidersHorizontal size={16} aria-hidden /> Filters{active.length ? ` (${active.length})` : ''}
            </button>
            <div className="order-last flex w-full flex-wrap gap-2 lg:order-first lg:w-auto lg:flex-1">
              {active.map(([key, entry]) => <button key={key} onClick={() => update(key, '')} aria-label={`Remove ${chipLabel(key, entry)} filter`}
                className="inline-flex min-h-8 items-center gap-2 rounded-full border border-slate-200 bg-blue-50 px-3 text-xs font-medium">
                {chipLabel(key, entry)} <X size={13} aria-hidden />
              </button>)}
            </div>
            <select aria-label="Sort" value={sort} onChange={(e) => update('sort', e.target.value === 'recent' ? '' : e.target.value)} className={`flex-1 sm:flex-none ${field}`}>
              <option value="recent">Newest</option><option value="title">Name (A–Z)</option>
            </select>
            <div className="flex w-full justify-center sm:w-auto">
              <div aria-label="Result view" role="group" className="inline-flex overflow-hidden rounded-xl border border-slate-300 bg-white">
                {([['grid', LayoutGrid, 'Grid'], ['list', List, 'List'], ['map', MapPin, 'Map']] as const).map(([mode, ViewIcon, label]) =>
                  <button key={mode} onClick={() => setView(mode)} aria-label={`${label} view`} aria-pressed={view === mode}
                    className="grid h-10 w-12 place-items-center border-r border-slate-200 last:border-r-0 aria-pressed:bg-brand-navy aria-pressed:text-white"><ViewIcon size={17} aria-hidden /></button>)}
              </div>
            </div>
          </div>

          {list.error || detail.error ? <ErrorState error={list.error ?? detail.error!} onRetry={() => { void list.refetch(); void detail.refetch(); }} />
            : list.isLoading || detail.isLoading ? <SkeletonGrid />
            : view === 'map' ? (
              <div className="rounded-xl border border-slate-200 bg-white p-4">
                <h2 className="font-bold">Explore {locality ? chipLabel('locality', locality) : 'Bengaluru'} on the map</h2>
                <p className="mt-1 text-sm text-slate-600">Listings provide locality information. Exact locations are unavailable.</p>
                <a className={`${primary} mt-3`} target="_blank" rel="noopener noreferrer" href={`https://www.openstreetmap.org/search?query=${encodeURIComponent((locality ? chipLabel('locality', locality) + ', ' : '') + 'Bengaluru')}`}>Open area map <ArrowRight size={16} aria-hidden /></a>
              </div>
            ) : rows.length === 0 ? (
              <EmptyState title={active.length || q ? 'No listings match these filters' : 'No listings here yet'}
                action={active.length || q ? <button onClick={clear} className={primary}>Clear filters</button> : undefined} />
            ) : (
              <ul className={`grid gap-4 ${view === 'grid' ? 'sm:grid-cols-2 lg:grid-cols-3' : ''}`}>
                {rows.map((listing) => {
                  const checked = selected.some((item) => item.id === listing.id);
                  return (
                    <ResultCard key={listing.id} href={href(listing)} title={listing.title} list={view === 'list'} icon={Icon}
                      location={locationOf(listing)} facts={factsLine(listing, isPg ? 2 : 3)} price={priceOf(listing)} photo={catalogPhoto(listing)}
                      saved={{ on: saved.includes(listing.slug), toggle: () => toggleSaved(listing.slug), noun: isPg ? 'property' : 'listing' }}
                      compare={<label className="flex min-h-9 items-center gap-2 text-sm">
                        <input type="checkbox" checked={checked} disabled={!checked && selected.length >= 3} onChange={() => toggleCompare(listing)} className="h-4 w-4 accent-brand-navy" /> Compare
                      </label>} />
                  );
                })}
              </ul>
            )}
          {list.data && list.data.meta.last_page > 1 && <nav aria-label="Pagination" className="mt-4 flex items-center justify-between gap-2">
            <button disabled={page === 1} className={`${field} disabled:opacity-50`} onClick={() => update('page', String(page - 1))}>Previous</button>
            <span className="text-sm">Page {page} of {list.data.meta.last_page}</span>
            <button disabled={page >= list.data.meta.last_page} className={`${field} disabled:opacity-50`} onClick={() => update('page', String(page + 1))}>Next</button>
          </nav>}
        </section>
      </div>

      {selected.length > 0 && <div className="fixed inset-x-3 bottom-20 z-[90] mx-auto flex max-w-6xl items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-lg sm:px-5 lg:bottom-2">
        <span aria-live="polite" className="shrink-0 text-sm font-extrabold">{selected.length} selected</span>
        <div className="hidden min-w-0 flex-1 gap-2 sm:flex">{selected.map((item) => {
          const photo = catalogPhoto(item);
          return <button key={item.id} onClick={() => toggleCompare(item)} className="flex min-w-0 items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs">{photo && <img className="h-7 w-10 shrink-0 rounded object-cover" alt="" src={photo.src} />}<span className="truncate">{item.title}</span><X size={14} className="shrink-0" aria-hidden /><span className="sr-only">Remove</span></button>;
        })}</div>
        <button className="ml-auto text-sm font-semibold text-brand-navy" onClick={() => setSelected([])}>Clear</button>
        <button className={primary} disabled={selected.length < 2} onClick={() => comparison.current?.showModal()}>
          Compare<span className="hidden sm:inline"> {isPg ? 'properties' : slug === 'jobs' ? 'jobs' : 'listings'}</span><ChevronRight size={16} aria-hidden />
        </button>
      </div>}
      <dialog ref={comparison} aria-labelledby="results-comparison-title" className="m-auto w-[calc(100%-2rem)] max-w-3xl rounded-2xl border border-slate-200 p-5 shadow-xl backdrop:bg-slate-950/50">
        <div className="mb-4 flex items-center justify-between gap-3"><h2 id="results-comparison-title" className="text-xl font-extrabold">{isPg ? 'Compare properties' : slug === 'jobs' ? 'Compare jobs' : 'Compare listings'}</h2>
          <form method="dialog"><button aria-label="Close comparison" className={field}><X size={18} aria-hidden /></button></form>
        </div>
        <div className="grid gap-3 sm:grid-cols-3">{selected.map((item) => <article key={item.id} className="rounded-xl border border-slate-200 p-3">
          <h3 className="font-bold">{item.title}</h3>
          <p className="mt-1 text-sm">{item.locality?.name}</p>
          {item.attributes.map((attribute) => <p key={attribute.key} className="mt-1 text-sm">{attribute.label}: {typeof attribute.value === 'boolean' ? (attribute.value ? 'Yes' : 'No') : Array.isArray(attribute.value) ? attribute.value.join(', ') : String(attribute.value)}</p>)}
          <Link className="mt-2 inline-block text-sm font-bold text-brand-navy" to={href(item)}>View details</Link>
        </article>)}</div>
      </dialog>
    </div>
  );
}
