import { createElement, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowRight, Briefcase, Building2, CalendarDays, Car, ChevronRight, CirclePlus, Clock, Dumbbell, GraduationCap, Handshake, House, Hospital, LayoutGrid, MapPin, MapPinned, MessageCircle, Megaphone, PawPrint, Scissors, Search, Shirt, ShoppingCart, Smartphone, Sofa, Sprout, Star, Tag, Utensils, Wrench, type LucideIcon,
} from 'lucide-react';
import { listingsApi } from '@/api/listings';
import { marketplaceApi } from '@/api/marketplace';
import { referenceApi } from '@/api/reference';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { categoryIcon } from '@/lib/categoryIcons';
import { catalogPhoto, factsLine, locationOf, priceOf, readSaved, writeSaved } from '@/lib/catalogDisplay';
import { formatRupees } from '@/lib/format';
import { SelectMenu } from '@/components/ui/SelectMenu';
import { ResultCard } from '@/components/listing/ResultCard';
import { HomeSponsorCarousel } from '@/components/ads/HomeSponsorCarousel';
import { LOCAL_UPDATES, type LocalUpdate } from '@/lib/localUpdates';
import type { CatalogCategory, CatalogListing } from '@/types/marketplace';

const UPDATE_BADGE: Record<LocalUpdate['tag'], string> = {
  Traffic: 'bg-red-700',
  Civic: 'bg-emerald-700',
  Opening: 'bg-blue-700',
  Metro: 'bg-purple-700',
  Event: 'bg-brand-navy',
};

// Each category's line icon and colour, like the OLX / RentHub360 category rows: a white card, a coloured outline icon,
// the name in bold and the number of listings underneath. A category staff add later falls back to its stored icon.
const CATEGORY_LOOK: Record<string, { icon: LucideIcon; color: string }> = {
  restaurants: { icon: Utensils, color: 'text-orange-500' },
  'pg-rentals': { icon: House, color: 'text-blue-800' },
  'real-estate': { icon: Building2, color: 'text-green-600' },
  'clinics-hospitals': { icon: CirclePlus, color: 'text-red-500' },
  'gyms-fitness': { icon: Dumbbell, color: 'text-purple-600' },
  'grocery-stores': { icon: ShoppingCart, color: 'text-amber-500' },
  'salons-spas': { icon: Scissors, color: 'text-teal-600' },
  'home-services': { icon: Wrench, color: 'text-blue-600' },
  'mobiles-electronics': { icon: Smartphone, color: 'text-indigo-600' },
  vehicles: { icon: Car, color: 'text-rose-600' },
  'home-furniture': { icon: Sofa, color: 'text-orange-700' },
  jobs: { icon: Briefcase, color: 'text-violet-600' },
  'fashion-beauty': { icon: Shirt, color: 'text-pink-600' },
  pets: { icon: PawPrint, color: 'text-amber-700' },
  'agriculture-farming': { icon: Sprout, color: 'text-lime-600' },
  'education-tutoring': { icon: GraduationCap, color: 'text-sky-600' },
};

/** One category: a white card with a coloured line icon, the name and its listing count. */
function CategoryTile({ slug, name, icon, count, to, onClick }: { slug: string; name: string; icon?: string | null; count?: number; to?: string; onClick?: () => void }) {
  const look = CATEGORY_LOOK[slug];
  const inner = (
    <>
      <span className="grid h-12 w-12 place-items-center sm:h-14 sm:w-14">
        {createElement(look?.icon ?? categoryIcon(icon), { className: `h-9 w-9 sm:h-11 sm:w-11 ${look?.color ?? 'text-brand-navy'}`, strokeWidth: 1.6, 'aria-hidden': true })}
      </span>
      <span className="mt-2 text-xs font-bold leading-snug text-brand-ink sm:text-sm">{name}</span>
      {count !== undefined && <span className="mt-1 text-[10px] text-brand-muted sm:text-xs">{count} {count === 1 ? 'Listing' : 'Listings'}</span>}
    </>
  );
  const cls = 'group flex h-full w-full flex-col items-center rounded-xl border border-brand-hairline bg-brand-surface px-1.5 py-4 text-center shadow-sm transition hover:-translate-y-0.5 hover:border-brand-navy/40 hover:shadow-md motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';
  return to ? <Link to={to} className={cls}>{inner}</Link> : <button type="button" onClick={onClick} className={cls}>{inner}</button>;
}

// Shown only when the marketplace is switched off (no directory categories exist then).
const FALLBACK_CATEGORIES: { slug: string; label: string; q: string }[] = [
  { slug: 'restaurants', label: 'Restaurants', q: 'Restaurant' },
  { slug: 'pg-rentals', label: 'PG / Rentals', q: 'PG' },
  { slug: 'real-estate', label: 'Real Estate', q: 'Flat' },
  { slug: 'clinics-hospitals', label: 'Clinics & Hospitals', q: 'Clinic' },
  { slug: 'gyms-fitness', label: 'Gyms & Fitness', q: 'Gym' },
  { slug: 'grocery-stores', label: 'Grocery Stores', q: 'Grocery' },
  { slug: 'salons-spas', label: 'Salons & Spas', q: 'Salon' },
  { slug: 'home-services', label: 'Home Services', q: 'Services' },
];

// Quick links under the search bar. Directory shortcuts exist only when the marketplace is on.
const QUICK_LINKS: { label: string; to: string; icon: LucideIcon }[] = MARKETPLACE_ENABLED
  ? [
      { label: 'Rent / Buy', to: '/browse', icon: House },
      { label: 'Food', to: '/directory/restaurants', icon: Utensils },
      { label: 'Hospitals', to: '/directory/clinics-hospitals', icon: Hospital },
      { label: 'Services', to: '/directory/home-services', icon: Wrench },
      { label: 'More', to: '/directory', icon: LayoutGrid },
    ]
  : [
      { label: 'Rent / Buy', to: '/browse', icon: House },
      { label: 'PGs', to: '/browse?type=pg', icon: Building2 },
      { label: 'Rooms', to: '/browse?type=room', icon: MapPinned },
      { label: 'More', to: '/browse', icon: LayoutGrid },
    ];

const COMMUNITY: { label: string; sub: string; icon: LucideIcon; bg: string; fg: string; to: string }[] = [
  { label: 'Buy / Sell', sub: 'Post ads', icon: Handshake, bg: 'bg-orange-50', fg: 'text-orange-700', to: MARKETPLACE_ENABLED ? '/directory/mobiles-electronics' : '/become-pm' },
  { label: 'Jobs in Domlur', sub: 'Find local jobs', icon: Briefcase, bg: 'bg-pink-50', fg: 'text-brand-navy', to: MARKETPLACE_ENABLED ? '/directory/jobs' : '/browse' },
  { label: 'Lost & Found', sub: 'Find or report', icon: MapPinned, bg: 'bg-green-50', fg: 'text-green-700', to: '/#local-updates' },
  { label: 'Events', sub: 'Local events', icon: CalendarDays, bg: 'bg-blue-50', fg: 'text-brand-navy', to: '/#local-updates' },
  { label: 'Offers & Deals', sub: 'Exclusive offers', icon: Tag, bg: 'bg-amber-50', fg: 'text-orange-700', to: MARKETPLACE_ENABLED ? '/directory' : '/browse' },
  { label: 'Domlur Forum', sub: 'Join discussion', icon: MessageCircle, bg: 'bg-rose-50', fg: 'text-sky-700', to: '/messages' },
];

type FeaturedItem = {
  key: string; title: string; href: string; location: string; facts: string; kicker: string;
  price: { amount: string; unit: string } | null; photo: { src: string; alt: string } | null; icon: LucideIcon;
  /** Set for directory listings only: the heart uses the same saved list as the category pages. */
  slug?: string; saveNoun?: string;
};
const FEATURED_COUNT = 5;

function toFeatured(r: CatalogListing, categories: CatalogCategory[]): FeaturedItem {
  const isPg = r.category.slug === 'pg-rentals';
  return {
    key: `c${r.id}`,
    title: r.title,
    href: `/directory/${r.category.slug}/${r.slug}`,
    location: locationOf(r),
    facts: factsLine(r, 2),
    kicker: isPg ? 'PG & Hostels' : r.category.name,
    price: priceOf(r),
    photo: catalogPhoto(r),
    icon: categoryIcon(categories.find((c) => c.slug === r.category.slug)?.icon),
    slug: r.slug,
    saveNoun: isPg ? 'property' : 'listing',
  };
}

function SectionHeader({ title, sub, link, icon }: { title: string; sub?: string; link?: { to: string; label: string }; icon?: React.ReactNode }) {
  return (
    <div className="mb-4 flex flex-wrap items-end justify-between gap-x-4 gap-y-1">
      <div>
        <h2 className="flex items-center gap-2 text-xl font-extrabold text-brand-ink sm:text-2xl">{icon}{title}</h2>
        {sub && <p className="mt-0.5 text-xs text-brand-muted sm:text-sm">{sub}</p>}
      </div>
      {link && (
        <Link to={link.to} className="inline-flex shrink-0 items-center gap-0.5 text-sm font-bold text-brand-navy hover:underline">
          {link.label} <ChevronRight className="h-4 w-4" aria-hidden />
        </Link>
      )}
    </div>
  );
}

export function Home() {
  const [query, setQuery] = useState('');
  const [category, setCategory] = useState('');
  const [locality, setLocality] = useState('');
  const navigate = useNavigate();
  const [saved, setSaved] = useState(readSaved);

  const { data: propertyPage } = useQuery({ queryKey: ['listings', 'home'], queryFn: () => listingsApi.list({ sort: 'recent' }, 1, 8), enabled: !MARKETPLACE_ENABLED });
  const { data: propertyCount } = useQuery({ queryKey: ['listings', 'home', 'count'], queryFn: () => listingsApi.list({ sort: 'recent' }, 1, 1) });
  const { data: catalogCategories } = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories, enabled: MARKETPLACE_ENABLED });
  // One listing from each of the main categories (the newest), so the row is a varied mix of local businesses rather than
  // whichever category happened to post last.
  const { data: featuredRows, isLoading: featuredLoading } = useQuery({
    queryKey: ['marketplace', 'featured'],
    queryFn: marketplaceApi.featured,
    enabled: MARKETPLACE_ENABLED,
    staleTime: 60_000,
  });
  const { data: localities } = useQuery({ queryKey: ['localities', 'home'], queryFn: () => referenceApi.localities() });

  const go = (q: string) => navigate(q ? `/browse?q=${encodeURIComponent(q)}` : '/browse');

  function onSearch(e: React.FormEvent) {
    e.preventDefault();
    const area = (localities ?? []).find((l) => l.slug === locality);
    const term = query.trim();
    if (MARKETPLACE_ENABLED && category && category !== 'properties') {
      const params = new URLSearchParams();
      if (term) params.set('q', term);
      if (locality) params.set('locality', locality);
      navigate(`/directory/${category}${params.toString() ? `?${params}` : ''}`);
      return;
    }
    // Everything else is a property search, with the area folded into the keywords like the header search does.
    go([term, !MARKETPLACE_ENABLED ? category : '', area?.name].filter(Boolean).join(' '));
  }

  const featured: FeaturedItem[] = MARKETPLACE_ENABLED
    ? (featuredRows ?? []).slice(0, FEATURED_COUNT).map((r) => toFeatured(r, catalogCategories ?? []))
    : (propertyPage?.data ?? []).slice(0, FEATURED_COUNT).map((l) => {
        const src = l.photos.find((p) => !/\.(mp4|webm|mov)$/i.test(p));
        return {
          key: `p${l.id}`, title: l.title, href: `/listings/${l.id}`, location: [l.locality, l.city].filter(Boolean).join(', ') || 'Bengaluru',
          facts: l.type_label, kicker: l.type_label, price: { amount: formatRupees(l.rent), unit: '/ month' },
          photo: src ? { src, alt: l.title } : null, icon: House,
        };
      });
  const toggleSaved = (slug: string) => {
    const next = saved.includes(slug) ? saved.filter((item) => item !== slug) : [...saved, slug];
    setSaved(next);
    writeSaved(next);
  };

  const realEstate = catalogCategories?.find((c) => c.slug === 'real-estate');
  const searchField = 'min-h-12 px-4 text-sm font-medium text-brand-ink hover:bg-brand-canvas focus-visible:bg-brand-navy-soft';
  const icon16 = (key?: string | null) => createElement(categoryIcon(key), { size: 16 });
  const categoryOptions = [
    { value: '', label: 'All Categories', icon: <LayoutGrid size={16} /> },
    ...(MARKETPLACE_ENABLED
      ? [{ value: 'properties', label: 'Properties', icon: <House size={16} /> },
        ...(catalogCategories ?? []).map((c) => ({ value: c.slug, label: c.slug === 'pg-rentals' ? 'PG & Hostels' : c.name, icon: icon16(c.icon) }))]
      : [{ value: 'Flat', label: 'Flats' }, { value: 'PG', label: 'PG' }, { value: 'Room', label: 'Rooms' }, { value: 'Flatmate', label: 'Flatmates' }]),
  ];

  return (
    <div>
      {/* Hero: full-bleed photo, big headline, one search bar and a row of quick links */}
      <section className="relative isolate overflow-hidden bg-brand-navy-dark text-white">
        <img src="/hero/vidhana-soudha.jpg" alt="" className="absolute inset-0 -z-20 h-full w-full object-cover object-[50%_38%]" />
        <div className="absolute inset-0 -z-10 bg-gradient-to-b from-slate-950/70 via-slate-950/55 to-slate-950/75" />
        <div className="mx-auto max-w-5xl px-4 py-12 text-center sm:py-16 lg:py-20">
          <h1 className="text-3xl font-extrabold tracking-tight drop-shadow sm:text-5xl">
            Everything you need in <span className="text-orange-400">Domlur</span>
          </h1>

          <form onSubmit={onSearch} role="search" className="mx-auto mt-7 grid max-w-4xl overflow-hidden rounded-xl bg-white text-left text-brand-ink shadow-xl sm:grid-cols-[minmax(0,1fr)_11rem_9rem_auto]">
            <label className="flex min-w-0 items-center gap-2 px-4 focus-within:bg-brand-navy-soft">
              <input value={query} onChange={(e) => setQuery(e.target.value)} aria-label="Search" placeholder="Search for restaurants, flats, services…"
                className="min-h-12 min-w-0 flex-1 bg-transparent text-sm placeholder:text-brand-muted focus-visible:outline-none" />
              <Search className="h-5 w-5 shrink-0 text-brand-muted" aria-hidden />
            </label>
            <SelectMenu label="Category" value={category} onChange={setCategory} menuWidth={260} options={categoryOptions}
              className="border-t border-brand-hairline sm:border-l sm:border-t-0" buttonClassName={searchField} />
            <SelectMenu label="Area" value={locality} onChange={setLocality} menuWidth={200}
              options={[{ value: '', label: 'Near Me', icon: <MapPin size={16} /> }, ...(localities ?? []).map((l) => ({ value: l.slug, label: l.name }))]}
              className="border-t border-brand-hairline sm:border-l sm:border-t-0" buttonClassName={searchField} />
            <button type="submit" className="min-h-12 bg-brand-amber px-8 text-sm font-bold text-white hover:bg-brand-amber-dark focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white">
              Search
            </button>
          </form>

          <ul className="mx-auto mt-5 flex max-w-4xl flex-wrap justify-center gap-3">
            {QUICK_LINKS.map(({ label, to, icon: Icon }) => (
              <li key={label}>
                <Link to={to} className="inline-flex min-h-12 items-center gap-2.5 rounded-xl border border-white/40 bg-slate-950/45 px-5 text-sm font-bold text-white backdrop-blur-sm hover:bg-slate-950/65 focus-visible:outline-2 focus-visible:outline-white sm:px-7">
                  <Icon className="h-5 w-5" aria-hidden /> {label}
                </Link>
              </li>
            ))}
          </ul>
          <p className="mt-6 hidden text-right text-[11px] sm:block">
            <span className="rounded bg-slate-950/80 px-2 py-1 text-white">Photo: DeepanjanGhosh, CC BY-SA 4.0</span>
          </p>
        </div>
      </section>

      <HomeSponsorCarousel />

      {/* Popular categories */}
      <section className="mt-8 bg-brand-surface py-8 sm:mt-10 sm:py-10">
        <div className="mx-auto max-w-6xl px-4">
          <SectionHeader title="Popular Categories" link={{ to: MARKETPLACE_ENABLED ? '/directory' : '/browse', label: 'View All Categories' }} />
          {/* 16 categories, so the column count must divide evenly: 4 on phones and tablets, 8 from lg. A 5-column
              step in between would leave a single orphaned tile on its own row. */}
          <div className="grid grid-cols-4 items-stretch gap-2 sm:gap-4 lg:grid-cols-8">
            {MARKETPLACE_ENABLED && catalogCategories
              ? catalogCategories.map((c) => <CategoryTile key={c.slug} slug={c.slug} name={c.name} icon={c.icon} count={c.listing_count} to={`/directory/${c.slug}`} />)
              : FALLBACK_CATEGORIES.map(({ slug, label, q }) => MARKETPLACE_ENABLED
                  // Still loading the live list: these eight slugs are fixed, so the tiles can already link to their pages.
                  ? <CategoryTile key={slug} slug={slug} name={label} to={`/directory/${slug}`} />
                  : <CategoryTile key={slug} slug={slug} name={label} onClick={() => go(q)} />)}
          </div>
        </div>
      </section>

      {/* Featured: the same cards as a category's results page */}
      <section className="mx-auto max-w-6xl px-4 pt-10 sm:pt-12">
        <SectionHeader title="Featured Listings" sub={MARKETPLACE_ENABLED ? 'Handpicked top businesses in Domlur' : 'Handpicked homes in and around Domlur'}
          icon={<Star className="h-6 w-6 fill-amber-400 text-amber-400" aria-hidden />} />
        {featured.length === 0 ? (
          <p className="rounded-xl border border-dashed border-brand-hairline bg-brand-surface p-8 text-center text-brand-muted">
            {featuredLoading ? 'Loading listings…' : 'No listings yet. Check back soon.'}
          </p>
        ) : (
          <ul className="-mx-4 flex snap-x scroll-px-4 gap-4 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:scroll-px-0 sm:px-0 lg:grid lg:grid-cols-5 lg:overflow-visible lg:pb-0 [&::-webkit-scrollbar]:hidden">
            {featured.map(({ key, slug, saveNoun = 'listing', ...item }) => (
              <ResultCard key={key} {...item} heading="h3" className="w-[78%] shrink-0 snap-start sm:w-[45%] lg:w-auto"
                saved={slug ? { on: saved.includes(slug), toggle: () => toggleSaved(slug), noun: saveNoun } : undefined} />
            ))}
          </ul>
        )}
      </section>

      {/* Real estate */}
      <section className="mx-auto max-w-6xl px-4 pt-10 sm:pt-12">
        <SectionHeader title="Real Estate in Domlur" />
        <div className="grid gap-4 md:grid-cols-3">
          <Link to="/browse?type=flat" className="group flex overflow-hidden rounded-xl border border-brand-amber/20 bg-brand-amber-soft transition hover:shadow-md">
            <div className="flex flex-1 flex-col justify-center gap-1 p-5">
              <span className="mb-2 grid h-10 w-10 place-items-center rounded-lg border border-brand-amber/40 text-brand-amber"><House className="h-5 w-5" aria-hidden /></span>
              <h3 className="font-extrabold text-brand-ink">Flats for Rent</h3>
              <p className="text-xs text-brand-charcoal-soft">{propertyCount ? `${propertyCount.meta.total} Properties` : 'Verified homes'}</p>
              <span className="mt-3 inline-flex w-fit items-center gap-1 rounded-md border border-brand-amber bg-white px-3 py-1.5 text-xs font-bold text-brand-amber group-hover:bg-brand-amber group-hover:text-white">View Listings <ArrowRight className="h-3.5 w-3.5" aria-hidden /></span>
            </div>
            <img src="/demo/pg-room-ochre.webp" alt="" loading="lazy" className="w-2/5 shrink-0 object-cover" />
          </Link>
          <Link to={MARKETPLACE_ENABLED ? '/directory/real-estate' : '/browse?type=pg'} className="group flex overflow-hidden rounded-xl border border-brand-navy/20 bg-brand-navy-soft transition hover:shadow-md">
            <div className="flex flex-1 flex-col justify-center gap-1 p-5">
              <span className="mb-2 grid h-10 w-10 place-items-center rounded-lg border border-brand-navy/40 text-brand-navy"><Building2 className="h-5 w-5" aria-hidden /></span>
              <h3 className="font-extrabold text-brand-ink">{MARKETPLACE_ENABLED ? 'New Projects' : 'PGs & Rooms'}</h3>
              <p className="text-xs text-brand-charcoal-soft">{MARKETPLACE_ENABLED ? (realEstate ? `${realEstate.listing_count} Listings` : 'Homes, plots and offices') : 'Near your office'}</p>
              <span className="mt-3 inline-flex w-fit items-center gap-1 rounded-md border border-brand-navy bg-white px-3 py-1.5 text-xs font-bold text-brand-navy group-hover:bg-brand-navy group-hover:text-white">View Projects <ArrowRight className="h-3.5 w-3.5" aria-hidden /></span>
            </div>
            <div className="grid w-2/5 shrink-0 place-items-center bg-gradient-to-br from-sky-200 to-brand-navy/70 text-white"><Building2 className="h-20 w-20 opacity-80" strokeWidth={1.1} aria-hidden /></div>
          </Link>
          <div className="flex flex-col items-center justify-center gap-2 rounded-xl border border-brand-navy/20 bg-brand-navy-soft p-6 text-center">
            <span className="grid h-12 w-12 place-items-center rounded-lg border border-brand-navy/40 bg-white text-brand-navy"><House className="h-6 w-6" aria-hidden /></span>
            <h3 className="text-lg font-extrabold text-brand-ink">Post Your Property</h3>
            <p className="max-w-[16rem] text-xs text-brand-charcoal-soft">Reach thousands of potential buyers and tenants in Domlur.</p>
            <Link to="/become-pm" className="mt-1 rounded-md bg-brand-navy px-5 py-2 text-sm font-bold text-white hover:bg-brand-navy-dark">Post Now</Link>
          </div>
        </div>
      </section>

      {/* Local updates */}
      <section id="local-updates" className="mx-auto max-w-6xl scroll-mt-40 px-4 pt-10 sm:pt-12">
        <SectionHeader title="Local Updates" link={{ to: '/#local-updates', label: 'View All Updates' }} />
        <div className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-5">
          {LOCAL_UPDATES.map((u) => (
            <article key={u.id} className="overflow-hidden rounded-xl border border-brand-hairline bg-brand-surface shadow-sm transition hover:shadow-md">
              <div className="relative aspect-[4/3] overflow-hidden bg-brand-canvas">
                <img src={u.image} alt={u.imageAlt} loading="lazy" className="h-full w-full object-cover" />
                <span className={`absolute left-2 top-2 rounded px-1.5 py-0.5 text-[10px] font-extrabold uppercase text-white ${UPDATE_BADGE[u.tag]}`}>{u.tag}</span>
              </div>
              <div className="p-3">
                <h3 className="line-clamp-3 text-sm font-extrabold text-brand-ink">{u.title}</h3>
                <p className="mt-2 flex items-center gap-1 text-xs text-brand-muted"><Clock className="h-3.5 w-3.5" aria-hidden /> {u.timeAgo}</p>
              </div>
            </article>
          ))}
          <article className="flex flex-col overflow-hidden rounded-xl border border-brand-amber/20 bg-brand-amber-soft shadow-sm max-md:col-span-2">
            <div className="relative grid aspect-[4/3] place-items-center bg-gradient-to-br from-brand-navy-soft to-white text-brand-navy">
              <Megaphone className="h-12 w-12 opacity-70" strokeWidth={1.4} aria-hidden />
              <span className="absolute left-2 top-2 rounded bg-white px-1.5 py-0.5 text-[10px] font-extrabold text-brand-amber ring-1 ring-brand-amber/30">Advertise</span>
            </div>
            <div className="flex flex-1 flex-col p-3">
              <h3 className="text-sm font-extrabold text-brand-ink">Your business here</h3>
              <p className="mt-1 text-xs text-brand-charcoal-soft">Reach thousands of Domlur residents with a sponsored card.</p>
              <a href="mailto:hello@domlur.com" className="mt-auto inline-flex w-fit items-center gap-1 pt-3 text-xs font-bold text-brand-amber hover:underline">
                <span className="rounded-md bg-brand-amber px-3 py-1.5 text-white">Advertise With Us <ArrowRight className="inline h-3.5 w-3.5" aria-hidden /></span>
              </a>
            </div>
          </article>
        </div>
        <p className="mt-3 text-[11px] text-brand-muted">Photos: {LOCAL_UPDATES.map((u) => u.credit).join(' · ')}, via Wikimedia Commons.</p>
      </section>

      {/* Community */}
      <section id="community" className="mx-auto max-w-6xl scroll-mt-40 px-4 pt-10 sm:pt-12">
        <SectionHeader title="Community" />
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          {COMMUNITY.map(({ label, sub, icon: Icon, bg, fg, to }) => (
            <Link key={label} to={to} className={`group flex flex-col items-center rounded-xl ${bg} px-3 py-5 text-center transition hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-2 focus-visible:outline-brand-navy`}>
              <Icon className={`h-9 w-9 ${fg}`} strokeWidth={1.6} aria-hidden />
              <span className="mt-2.5 text-sm font-extrabold leading-tight text-brand-ink">{label}</span>
              <span className="mt-0.5 text-xs text-brand-charcoal-soft">{sub}</span>
            </Link>
          ))}
        </div>
      </section>

      {/* Business CTA */}
      <section className="relative mt-12 overflow-hidden bg-brand-navy text-white md:-mb-16">
        <svg viewBox="0 0 600 160" preserveAspectRatio="xMaxYMax meet" className="absolute bottom-0 right-0 hidden h-full w-1/2 opacity-25 sm:block" aria-hidden>
          <g fill="none" stroke="#fff" strokeWidth="2">
            <path d="M330 160V70h40v90M370 160V30h50v130M420 160V80h35v80M455 160V50h45v110M500 160V95h40v65" />
            <path d="M385 48h20M385 70h20M385 92h20M470 70h15M470 92h15M470 114h15M300 160h300" />
          </g>
        </svg>
        <div className="relative mx-auto flex max-w-6xl flex-col items-start justify-between gap-5 px-4 py-9 md:flex-row md:items-center">
          <div>
            <h2 className="text-2xl font-extrabold">Own a business in Domlur?</h2>
            <p className="mt-1 text-sm text-white/85">Get discovered by thousands of local customers.</p>
          </div>
          <div className="flex flex-wrap gap-3">
            <Link to={MARKETPLACE_ENABLED ? '/vendor' : '/become-pm'} className="rounded-lg bg-white px-6 py-3 text-sm font-bold text-brand-navy hover:bg-brand-navy-soft">Add Your Business</Link>
            <a href="mailto:hello@domlur.com" className="rounded-lg bg-brand-amber px-6 py-3 text-sm font-bold text-white hover:bg-brand-amber-dark">Advertise With Us</a>
          </div>
        </div>
      </section>
    </div>
  );
}
