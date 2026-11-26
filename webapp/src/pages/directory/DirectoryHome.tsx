import { createElement, useState } from 'react';
import { ArrowRight, MapPin, Plus, Search, Store, X } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { marketplaceApi } from '@/api/marketplace';
import { categoryIcon } from '@/lib/categoryIcons';
import { MEGA_MENUS } from '@/lib/megaMenus';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { CatalogCategory } from '@/types/marketplace';

/** Cut-out picture (public/categories) and card colour per category. A category staff add later gets its icon instead. */
const ART: Record<string, string> = {
  restaurants: 'from-orange-100 to-orange-50',
  'pg-rentals': 'from-emerald-100 to-emerald-50',
  'real-estate': 'from-sky-100 to-sky-50',
  'clinics-hospitals': 'from-rose-100 to-rose-50',
  'gyms-fitness': 'from-violet-100 to-violet-50',
  'grocery-stores': 'from-lime-100 to-lime-50',
  'salons-spas': 'from-pink-100 to-pink-50',
  'home-services': 'from-amber-100 to-amber-50',
  'mobiles-electronics': 'from-cyan-100 to-cyan-50',
  vehicles: 'from-red-100 to-red-50',
  'home-furniture': 'from-yellow-100 to-yellow-50',
  jobs: 'from-indigo-100 to-indigo-50',
  'fashion-beauty': 'from-fuchsia-100 to-fuchsia-50',
  pets: 'from-teal-100 to-teal-50',
  'agriculture-farming': 'from-green-100 to-green-50',
};

const GROUPS: { label: string; slugs?: string[] }[] = [
  { label: 'All' },
  { label: 'Property & stays', slugs: ['pg-rentals', 'real-estate'] },
  { label: 'Food & shopping', slugs: ['restaurants', 'grocery-stores', 'fashion-beauty'] },
  { label: 'Health & wellness', slugs: ['clinics-hospitals', 'gyms-fitness', 'salons-spas'] },
  { label: 'Buy, sell & rent', slugs: ['real-estate', 'mobiles-electronics', 'vehicles', 'home-furniture', 'fashion-beauty', 'pets', 'agriculture-farming'] },
  { label: 'Services & jobs', slugs: ['home-services', 'salons-spas', 'pets', 'jobs'] },
];

/** Shortcuts under the search box; each shows only while its category still offers that choice. */
const POPULAR: [slug: string, value: string][] = [
  ['real-estate', 'Flat'], ['pg-rentals', 'Women'], ['home-services', 'Plumbing'], ['vehicles', 'Car'], ['home-furniture', 'Sofa'],
];

const CHIP_LIMIT = 4;
const PICTURES_IN_BANNER = ['real-estate', 'restaurants', 'vehicles', 'pets'];

/** The same friendlier names the header menus use ("Any" → "Co-living"). */
function typeName(slug: string, value: string) {
  return Object.values(MEGA_MENUS).find((m) => m.slug === slug && m.names?.[value])?.names?.[value] ?? value;
}

const typeHref = (c: CatalogCategory, value: string) => `/directory/${c.slug}?${new URLSearchParams({ [`a.${c.type_filter!.key}`]: value })}`;

const countLabel = (n: number) => (n === 0 ? 'No listings yet' : `${n} ${n === 1 ? 'listing' : 'listings'}`);

export function DirectoryHome() {
  const [query, setQuery] = useState('');
  const [group, setGroup] = useState('All');
  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['marketplace', 'categories'],
    queryFn: marketplaceApi.categories,
  });

  const term = query.trim().toLowerCase();
  const slugs = GROUPS.find((g) => g.label === group)?.slugs;
  const matches = (value: string | null | undefined) => !!value?.toLowerCase().includes(term);
  const categories = (data ?? []).filter((c) =>
    (!slugs || slugs.includes(c.slug))
    && (!term || [c.name, c.description].some(matches)
      || (c.type_filter?.options ?? []).some((v) => matches(v) || matches(typeName(c.slug, v)))),
  );
  const popular = POPULAR.flatMap(([slug, value]) => {
    const c = data?.find((x) => x.slug === slug);
    return c?.type_filter?.options?.includes(value) ? [{ c, value }] : [];
  });
  const total = (data ?? []).reduce((sum, c) => sum + c.listing_count, 0);
  const reset = () => { setQuery(''); setGroup('All'); };

  return (
    <div className="mx-auto max-w-6xl px-4 py-5 sm:py-8">
      <div className="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-brand-navy to-brand-navy-dark px-5 py-7 text-white sm:px-10 sm:py-10">
        <div aria-hidden className="absolute -right-20 -top-28 -z-10 h-80 w-80 rounded-full bg-white/10" />
        <div aria-hidden className="absolute -bottom-32 right-48 -z-10 h-64 w-64 rounded-full bg-brand-amber-bright/20" />
        <div className="grid items-center gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
          <div className="min-w-0">
            <p className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-bold">
              <MapPin className="h-3.5 w-3.5" aria-hidden /> Domlur, Bengaluru
            </p>
            <h1 className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">All categories</h1>
            <p className="mt-2 text-sm text-white/85 sm:text-base">
              Homes, shops, services and jobs around you{total > 0 ? `, with ${total} listings to explore` : ''}.
            </p>
            <div className="mt-5 flex min-h-14 max-w-xl items-center gap-3 rounded-2xl bg-white px-4 shadow-lg focus-within:ring-4 focus-within:ring-brand-amber-bright/60">
              <Search className="h-5 w-5 shrink-0 text-brand-navy" aria-hidden />
              <label htmlFor="category-search" className="sr-only">Find a category</label>
              <input
                id="category-search"
                type="search"
                value={query}
                onChange={(event) => { setQuery(event.target.value); setGroup('All'); }}
                placeholder="Try restaurants, gyms or plumbing"
                className="min-w-0 flex-1 bg-transparent py-3 text-base text-brand-ink placeholder:text-brand-muted focus:outline-none [&::-webkit-search-cancel-button]:hidden"
              />
              {query && (
                <button type="button" onClick={() => setQuery('')} aria-label="Clear search" className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-brand-muted hover:bg-brand-canvas hover:text-brand-ink">
                  <X className="h-4 w-4" aria-hidden />
                </button>
              )}
            </div>
            {popular.length > 0 && (
              <div className="mt-4 flex flex-wrap items-center gap-2 text-xs">
                <span className="font-bold text-white/80">Popular:</span>
                {popular.map(({ c, value }) => (
                  <Link key={c.slug + value} to={typeHref(c, value)}
                    className="rounded-full border border-white/30 px-3 py-1.5 font-semibold transition hover:bg-white hover:text-brand-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-white">
                    {typeName(c.slug, value)}
                  </Link>
                ))}
              </div>
            )}
          </div>
          <div aria-hidden className="hidden grid-cols-2 gap-4 lg:grid">
            {PICTURES_IN_BANNER.map((slug, i) => (
              <span key={slug} className={`relative block h-28 rounded-2xl bg-white shadow-xl ${i % 2 ? 'translate-y-3' : '-translate-y-1'}`}>
                <img src={`/categories/${slug}.webp`} alt="" className="absolute inset-0 h-full w-full object-contain p-3" />
              </span>
            ))}
          </div>
        </div>
      </div>

      {isLoading ? (
        <div className="mt-6"><SkeletonGrid count={9} /></div>
      ) : error ? (
        <div className="mt-6"><ErrorState error={error} onRetry={() => refetch()} /></div>
      ) : !data || data.length === 0 ? (
        <div className="mt-6"><EmptyState title="No categories yet" hint="Check back soon." /></div>
      ) : (
        <>
          <div role="group" aria-label="Filter categories" className="-mx-4 mt-5 flex gap-2 overflow-x-auto px-4 py-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0">
            {GROUPS.map((g) => (
              <button key={g.label} type="button" aria-pressed={group === g.label} onClick={() => { setGroup(g.label); setQuery(''); }}
                className={`min-h-10 shrink-0 rounded-full border px-4 text-sm font-bold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy ${group === g.label ? 'border-brand-navy bg-brand-navy text-white' : 'border-brand-hairline bg-brand-surface text-brand-charcoal hover:border-brand-navy hover:text-brand-navy'}`}>
                {g.label}
              </button>
            ))}
          </div>
          <p role="status" className="sr-only">{categories.length} categories shown</p>

          {categories.length === 0 ? (
            <div className="mt-4">
              <EmptyState title="No matching categories" hint="Try another category or clear the search." />
              <button type="button" onClick={reset} className="mx-auto mt-3 block rounded-lg px-4 py-2 text-sm font-bold text-brand-navy hover:underline">Show all categories</button>
            </div>
          ) : (
            <ul className="mt-4 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-3">
              {categories.map((c) => <CategoryCard key={c.slug} category={c} term={term} />)}
            </ul>
          )}

          <div className="mt-8 flex flex-col items-start justify-between gap-4 rounded-3xl border border-brand-amber/25 bg-brand-amber-soft px-5 py-6 sm:flex-row sm:items-center sm:px-8">
            <div>
              <h2 className="text-xl font-extrabold text-brand-ink">Own a business in Domlur?</h2>
              <p className="mt-1 text-sm text-brand-charcoal-soft">List it in the right category and let local customers find you.</p>
            </div>
            <div className="flex flex-wrap gap-3">
              <Link to="/vendor" className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-brand-amber px-5 text-sm font-bold text-white hover:bg-brand-amber-dark">
                <Store className="h-4 w-4" aria-hidden /> Add your business
              </Link>
              <Link to="/post" className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-brand-hairline bg-brand-surface px-5 text-sm font-bold text-brand-ink hover:border-brand-navy">
                <Plus className="h-4 w-4" aria-hidden /> Post a free ad
              </Link>
            </div>
          </div>
        </>
      )}
    </div>
  );
}

function CategoryCard({ category: c, term }: { category: CatalogCategory; term: string }) {
  const tint = ART[c.slug];
  // While searching, the choices that match come first, so the reason a card is shown is visible.
  const values = [...(c.type_filter?.options ?? [])];
  if (term) values.sort((a, b) => Number(typeName(c.slug, b).toLowerCase().includes(term)) - Number(typeName(c.slug, a).toLowerCase().includes(term)));
  const more = values.length - CHIP_LIMIT;

  return (
    // The name's link covers the whole card; the type shortcuts sit above it.
    <li className="group relative flex flex-col overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface shadow-sm transition hover:-translate-y-1 hover:border-brand-navy/30 hover:shadow-lg motion-reduce:transform-none">
      <div className={`flex flex-1 flex-col-reverse items-center gap-2 bg-gradient-to-br p-3 sm:h-36 sm:flex-none sm:flex-row sm:justify-between sm:p-4 ${tint ?? 'from-brand-navy-soft to-brand-canvas'}`}>
        <div className="min-w-0 text-center sm:text-left">
          <h2 className="text-[15px] font-extrabold leading-snug text-brand-ink sm:text-lg">
            <Link to={`/directory/${c.slug}`}
              className="after:absolute after:inset-0 after:rounded-2xl focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-2 focus-visible:after:outline-offset-[-3px] focus-visible:after:outline-brand-navy">
              {c.name}
            </Link>
          </h2>
          <p className="mt-2 inline-block rounded-full bg-white/90 px-2.5 py-1 text-xs font-bold text-brand-navy">{countLabel(c.listing_count)}</p>
        </div>
        <span aria-hidden className="relative grid h-20 w-full shrink-0 place-items-center sm:h-28 sm:w-32">
          {tint ? (
            <img src={`/categories/${c.slug}.webp`} alt="" loading="lazy" decoding="async"
              className="absolute inset-0 h-full w-full object-contain drop-shadow-[0_8px_8px_rgba(15,23,42,0.18)] transition-transform duration-300 group-hover:scale-110 motion-reduce:transition-none" />
          ) : (
            <span className="grid h-16 w-16 place-items-center rounded-full bg-white text-brand-navy shadow-sm">
              {createElement(categoryIcon(c.icon), { size: 30, strokeWidth: 1.6 })}
            </span>
          )}
        </span>
      </div>
      <div className="hidden flex-1 flex-col p-4 sm:flex">
        {c.description && <p className="text-sm text-brand-charcoal-soft">{c.description}</p>}
        {values.length > 0 && (
          <ul aria-label={`${c.name} types`} className="relative z-10 mt-3 flex flex-wrap gap-1.5">
            {values.slice(0, CHIP_LIMIT).map((value) => (
              <li key={value}>
                <Link to={typeHref(c, value)}
                  className="block rounded-full border border-brand-hairline bg-brand-surface px-3 py-1 text-xs font-semibold text-brand-charcoal transition-colors hover:border-brand-navy hover:bg-brand-navy hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand-navy">
                  {typeName(c.slug, value)}
                </Link>
              </li>
            ))}
            {more > 0 && <li className="px-1 py-1 text-xs font-semibold text-brand-muted">+{more} more</li>}
          </ul>
        )}
        <p aria-hidden className="mt-auto flex items-center gap-1 pt-4 text-sm font-bold text-brand-amber">
          Explore <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1 motion-reduce:transition-none" />
        </p>
      </div>
    </li>
  );
}
