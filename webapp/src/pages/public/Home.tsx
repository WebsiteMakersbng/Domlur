import { createElement, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowRight, Briefcase, Building2, CalendarDays, Car, ChevronRight, CirclePlus, Clock, Dumbbell, GraduationCap, Handshake, House, Hospital, LayoutGrid, LocateFixed, MapPin, MapPinned, MessageCircle, Megaphone, PawPrint, Scissors, Search, Shirt, ShoppingCart, Smartphone, Sofa, Sprout, Star, Tag, Utensils, Wrench, type LucideIcon,
} from 'lucide-react';
import { listingsApi } from '@/api/listings';
import { marketplaceApi } from '@/api/marketplace';
import { referenceApi } from '@/api/reference';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { categoryIcon } from '@/lib/categoryIcons';
import { catalogPhoto, factsLine, locationOf, priceOf, readSaved, writeSaved } from '@/lib/catalogDisplay';
import { formatRupees } from '@/lib/format';
import { RollingHint } from '@/components/ui/RollingHint';
import { SelectMenu, type SelectOption } from '@/components/ui/SelectMenu';
import { ResultCard } from '@/components/listing/ResultCard';
import { HomeSponsorCarousel } from '@/components/ads/HomeSponsorCarousel';
import { PhotoCredit } from '@/components/PhotoCredit';
import { ABOUT_HERO, ROAD_PHOTO, SHOPPING_PHOTO, TTMC_PHOTO, type AboutPhoto } from '@/lib/aboutDomlur';
import { LOCAL_UPDATES, type LocalUpdate } from '@/lib/localUpdates';
import type { CatalogCategory, CatalogListing } from '@/types/marketplace';
import type { Locality } from '@/types/models';

const UPDATE_BADGE: Record<LocalUpdate['tag'], string> = {
  Traffic: 'bg-red-700',
  Civic: 'bg-emerald-700',
  Opening: 'bg-blue-700',
  Metro: 'bg-purple-700',
  Event: 'bg-brand-navy',
};

// Each category's line icon and colour. A category staff add later falls back to its stored icon.
const CATEGORY_LOOK: Record<string, { icon: LucideIcon; color: string }> = {
  restaurants: { icon: Utensils, color: 'bg-orange-50 text-orange-500 ring-orange-100' },
  'pg-rentals': { icon: House, color: 'bg-blue-50 text-blue-800 ring-blue-100' },
  'real-estate': { icon: Building2, color: 'bg-green-50 text-green-600 ring-green-100' },
  'clinics-hospitals': { icon: CirclePlus, color: 'bg-red-50 text-red-500 ring-red-100' },
  'gyms-fitness': { icon: Dumbbell, color: 'bg-purple-50 text-purple-600 ring-purple-100' },
  'grocery-stores': { icon: ShoppingCart, color: 'bg-amber-50 text-amber-500 ring-amber-100' },
  'salons-spas': { icon: Scissors, color: 'bg-teal-50 text-teal-600 ring-teal-100' },
  'home-services': { icon: Wrench, color: 'bg-blue-50 text-blue-600 ring-blue-100' },
  'mobiles-electronics': { icon: Smartphone, color: 'bg-indigo-50 text-indigo-600 ring-indigo-100' },
  vehicles: { icon: Car, color: 'bg-rose-50 text-rose-600 ring-rose-100' },
  'home-furniture': { icon: Sofa, color: 'bg-orange-50 text-orange-700 ring-orange-100' },
  jobs: { icon: Briefcase, color: 'bg-violet-50 text-violet-600 ring-violet-100' },
  'fashion-beauty': { icon: Shirt, color: 'bg-pink-50 text-pink-600 ring-pink-100' },
  pets: { icon: PawPrint, color: 'bg-amber-50 text-amber-700 ring-amber-100' },
  'agriculture-farming': { icon: Sprout, color: 'bg-lime-50 text-lime-600 ring-lime-100' },
  'education-tutoring': { icon: GraduationCap, color: 'bg-sky-50 text-sky-600 ring-sky-100' },
};

/**
 * One category: a white card with a coloured line icon, the name and its listing count. The circle, icon and underline all
 * take their colour from CATEGORY_LOOK (through `currentColor`), so a new category needs only one entry there.
 */
function CategoryTile({ slug, name, icon, count, to, onClick }: { slug: string; name: string; icon?: string | null; count?: number; to?: string; onClick?: () => void }) {
  const look = CATEGORY_LOOK[slug];
  const color = look?.color ?? 'bg-brand-navy-soft text-brand-navy ring-brand-navy/10';
  const inner = (
    <>
      <span className={`relative isolate grid h-12 w-12 place-items-center overflow-hidden rounded-full ring-1 transition duration-300 ease-soft group-hover:-translate-y-1 group-hover:scale-110 group-hover:shadow-lg sm:h-16 sm:w-16 ${color}`}>
        {/* On hover the category's colour fills the circle from the middle and the icon turns white. */}
        <span aria-hidden className="absolute inset-0 -z-10 scale-0 rounded-full bg-current transition-transform duration-500 ease-soft group-hover:scale-100 group-focus-visible:scale-100" />
        {createElement(look?.icon ?? categoryIcon(icon), { className: 'h-6 w-6 transition duration-300 ease-soft group-hover:-rotate-6 group-hover:text-white group-focus-visible:text-white sm:h-8 sm:w-8', strokeWidth: 1.7, 'aria-hidden': true })}
      </span>
      <span className="mt-2.5 text-pretty text-[11px] font-bold leading-tight text-brand-ink transition-colors group-hover:text-brand-navy sm:mt-3.5 sm:text-sm">{name}</span>
      {count !== undefined && <span className="mt-auto pt-1 text-[11px] text-brand-charcoal-soft sm:text-xs">{count} {count === 1 ? 'Listing' : 'Listings'}</span>}
      <span aria-hidden className={`absolute inset-x-0 bottom-0 h-1 bg-transparent! ${color}`}>
        <span className="block h-full origin-left scale-x-0 bg-current transition-transform duration-500 ease-soft group-hover:scale-x-100 group-focus-visible:scale-x-100" />
      </span>
    </>
  );
  const cls = 'group relative flex h-full w-full flex-col items-center overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface px-1 pb-3.5 pt-3.5 text-center shadow-sm transition duration-300 ease-soft hover:-translate-y-1.5 hover:border-transparent hover:shadow-xl active:scale-95 sm:px-1.5 sm:py-5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';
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

// What the hero search suggests while it is empty.
const HERO_HINTS = MARKETPLACE_ENABLED
  ? ['Search restaurants, flats, services…', 'Try “2 BHK”', 'Try “PG”', 'Try “Koramangala”']
  : ['Search flats, rooms, PGs…', 'Try “2 BHK”'];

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

const NEAR_GROUP = 'In and around Domlur';
/** Domlur and its closest well-known neighbours first; every other area after them, busiest first as the API sends them. */
function splitAreas(all: Locality[]) {
  // The city itself is in the list twice as an "area". The first option already covers the whole city.
  const areas = all.filter((l) => l.slug !== 'bangalore' && l.slug !== 'bengaluru');
  const home = areas.find((l) => l.slug === 'domlur');
  if (home?.lat == null || home.lng == null) return { near: home ? [home] : [], rest: areas.filter((l) => l !== home) };
  const { lat, lng } = home;
  const away = (l: Locality) => (l.lat == null || l.lng == null ? Infinity : Math.hypot(l.lat - lat, (l.lng - lng) * 0.975));
  const near = [home, ...areas.filter((l) => l !== home && l.listing_count >= 8 && away(l) < 0.03).sort((a, b) => away(a) - away(b)).slice(0, 6)];
  return { near, rest: areas.filter((l) => !near.includes(l)) };
}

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

// Real photos of the neighbourhood, each opening the matching tab of the About Domlur guide.
const DISCOVER: { title: string; text: string; to: string; photo: AboutPhoto }[] = [
  { title: 'Domlur today', text: 'Homes, offices and everyday life', to: '/about/domlur-today', photo: ABOUT_HERO },
  { title: 'Places to visit', text: 'Temples, parks, shopping and food', to: '/about/places-to-visit', photo: SHOPPING_PHOTO },
  { title: 'Roads', text: 'How Domlur connects to the city', to: '/about/road-connectivity', photo: ROAD_PHOTO },
  { title: 'Public transport', text: 'Buses and metro nearby', to: '/about/public-transport', photo: TTMC_PHOTO },
];

function SectionHeader({ title, sub, link, icon }: { title: string; sub?: string; link?: { to: string; label: string }; icon?: React.ReactNode }) {
  return (
    <div className="mb-4 flex items-end justify-between gap-x-4 sm:mb-6">
      <div className="min-w-0">
        <h2 className="flex items-center gap-2 text-xl font-extrabold tracking-tight text-brand-ink sm:text-[1.75rem] sm:leading-9">{icon}{title}</h2>
        {sub && <p className="mt-0.5 text-xs text-brand-muted sm:text-sm">{sub}</p>}
      </div>
      {link && (
        <Link to={link.to} className="group inline-flex min-h-9 shrink-0 items-center gap-1 rounded-full border border-brand-navy/20 bg-brand-surface text-xs font-bold max-sm:w-9 max-sm:justify-center sm:pl-4 sm:pr-3 text-brand-navy transition duration-300 ease-soft hover:border-brand-navy hover:bg-brand-navy hover:text-white hover:shadow-md active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy sm:text-sm">
          {/* Phones show just the arrow, so the link stays beside the title. */}
          <span className="max-sm:sr-only">{link.label}</span> <ChevronRight className="h-4 w-4 transition-transform duration-300 ease-soft group-hover:translate-x-1" aria-hidden />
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
  const stats: { value: number; label: string; icon: LucideIcon }[] = [
    { value: propertyCount?.meta.total ?? 0, label: 'homes to rent', icon: House },
    { value: (catalogCategories ?? []).reduce((sum, c) => sum + c.listing_count, 0), label: 'local listings', icon: Handshake },
    { value: catalogCategories?.length ?? 0, label: 'categories', icon: LayoutGrid },
  ];
  const searchField = 'min-h-12 px-2.5 text-sm sm:px-4 font-medium text-brand-ink transition-colors hover:text-brand-navy focus-visible:bg-brand-navy-soft sm:rounded-full';
  const count = (n: number | undefined) => (n ? n.toLocaleString('en-IN') : undefined);
  const catalogOption = (c: CatalogCategory, group: string): SelectOption => {
    const look = CATEGORY_LOOK[c.slug];
    return {
      value: c.slug, label: c.slug === 'pg-rentals' ? 'PG & Hostels' : c.name, group, meta: count(c.listing_count),
      icon: createElement(look?.icon ?? categoryIcon(c.icon), { size: 18 }), tone: look?.color ?? 'bg-brand-navy-soft text-brand-navy',
    };
  };
  const isHome = (c: CatalogCategory) => c.slug === 'pg-rentals' || c.slug === 'real-estate';
  const categoryOptions: SelectOption[] = [
    { value: '', label: 'All Categories', icon: <LayoutGrid size={18} />, tone: 'bg-brand-navy-soft text-brand-navy' },
    ...(MARKETPLACE_ENABLED
      ? [{ value: 'properties', label: 'Properties', group: 'Homes', meta: count(propertyCount?.meta.total), icon: <House size={18} />, tone: 'bg-sky-50 text-sky-700' },
        ...(catalogCategories ?? []).filter(isHome).map((c) => catalogOption(c, 'Homes')),
        ...(catalogCategories ?? []).filter((c) => !isHome(c)).map((c) => catalogOption(c, 'Local businesses and more'))]
      : [{ value: 'Flat', label: 'Flats' }, { value: 'PG', label: 'PG' }, { value: 'Room', label: 'Rooms' }, { value: 'Flatmate', label: 'Flatmates' }]),
  ];
  // The API's counts are homes, so they are shown only while the search is for homes.
  const showHomes = !MARKETPLACE_ENABLED || !category || category === 'properties';
  const { near, rest } = splitAreas(localities ?? []);
  const areaOption = (l: Locality, group: string): SelectOption => ({
    value: l.slug, label: l.name, group, icon: <MapPin size={18} />, tone: group === NEAR_GROUP ? 'bg-orange-50 text-orange-700' : undefined,
    meta: showHomes && l.listing_count ? `${count(l.listing_count)} ${l.listing_count === 1 ? 'home' : 'homes'}` : undefined,
  });
  const areaOptions: SelectOption[] = [
    { value: '', label: 'Near Me', hint: 'Every area in Bengaluru', icon: <LocateFixed size={18} />, tone: 'bg-brand-navy-soft text-brand-navy' },
    ...near.map((l) => areaOption(l, NEAR_GROUP)),
    ...rest.map((l) => areaOption(l, 'More areas')),
  ];

  return (
    <div>
      {/* Hero: full-bleed photo, big headline, one search bar and a row of quick links */}
      <section className="relative isolate overflow-hidden bg-brand-navy-dark text-white">
        <img src="/hero/vidhana-soudha.jpg" alt="" fetchPriority="high" className="absolute inset-0 -z-30 h-full w-full animate-drift object-cover object-[62%_42%] brightness-150 saturate-125" />
        {/* The photo stays warm and visible at the sides; the darker centre is what keeps the text readable. */}
        <div className="absolute inset-0 -z-20 bg-gradient-to-b from-brand-navy-dark/75 via-brand-navy-dark/20 to-brand-navy-dark/75" />
        <div className="absolute inset-0 -z-20 bg-[radial-gradient(ellipse_60%_75%_at_50%_45%,rgb(8_43_102/0.72),rgb(8_43_102/0.5)_50%,transparent)]" />
        <span aria-hidden className="absolute -bottom-24 -left-16 -z-10 h-72 w-72 animate-float rounded-full bg-brand-amber-bright/25 blur-3xl" />
        <span aria-hidden className="absolute -right-10 -top-24 -z-10 h-72 w-72 animate-float rounded-full bg-sky-400/20 blur-3xl [animation-delay:-6s]" />
        <div className="mx-auto max-w-5xl px-4 pb-5 pt-8 text-center sm:pb-6 sm:pt-14 lg:pt-16">
          <p className="mx-auto inline-flex animate-rise items-center gap-2 rounded-full border border-white/25 bg-white/10 py-1 pl-1.5 pr-3.5 text-xs font-semibold shadow-lg backdrop-blur-md sm:text-sm">
            <span aria-hidden className="grid h-6 w-6 place-items-center rounded-full bg-brand-amber"><MapPin className="h-3.5 w-3.5" /></span> Your neighbourhood guide
          </p>
          <h1 className="mt-4 animate-rise text-balance text-[2.1rem] font-extrabold leading-[1.1] tracking-tight drop-shadow-[0_3px_12px_rgba(4,20,50,0.7)] [animation-delay:70ms] sm:mt-5 sm:text-5xl lg:text-[4rem]">
            Everything you need in{' '}
            <span className="relative inline-block text-orange-400">
              Domlur
              {/* A pen stroke that draws itself under the name. */}
              <svg aria-hidden viewBox="0 0 200 14" preserveAspectRatio="none" className="absolute inset-x-0 -bottom-2 h-2.5 w-full text-brand-amber-bright sm:-bottom-3 sm:h-3.5">
                <path d="M4 10 C 50 2, 120 2, 196 7" pathLength={1} fill="none" stroke="currentColor" strokeWidth={5} strokeLinecap="round" className="animate-draw [stroke-dasharray:1]" />
              </svg>
            </span>
          </h1>
          <p className="mx-auto mt-5 max-w-2xl animate-rise text-balance text-sm text-white/95 drop-shadow-[0_1px_6px_rgba(4,20,50,0.9)] [animation-delay:140ms] sm:mt-6 sm:text-lg">
            Homes, food, health, jobs and trusted local services, all in one place.
          </p>

          {/* Phones: keyword on top, category and area side by side, then the button. From sm: one row. */}
          <form onSubmit={onSearch} role="search" className="mx-auto mt-6 grid max-w-4xl animate-rise grid-cols-2 overflow-hidden rounded-3xl bg-white p-1.5 text-left text-brand-ink shadow-[0_24px_60px_-12px_rgba(3,16,42,0.7)] ring-4 ring-white/20 transition-shadow duration-300 [animation-delay:210ms] focus-within:ring-8 focus-within:ring-brand-amber-bright/40 sm:mt-8 sm:grid-cols-[minmax(0,1fr)_11rem_9.5rem_auto] sm:rounded-full sm:p-2">
            <label className="col-span-2 flex min-w-0 cursor-text items-center gap-1 rounded-2xl pl-3 sm:col-span-1 sm:rounded-full">
              <Search className="h-5 w-5 shrink-0 text-brand-amber" aria-hidden />
              <span className="relative min-w-0 flex-1">
                <input value={query} onChange={(e) => setQuery(e.target.value)} aria-label="Search" placeholder=" " autoComplete="off"
                  className="peer min-h-12 w-full bg-transparent px-2 text-sm font-medium focus-visible:outline-none sm:text-base" />
                <RollingHint hints={HERO_HINTS} className="px-2 sm:text-base" />
              </span>
            </label>
            <SelectMenu label="Category" value={category} onChange={setCategory} heading="What are you looking for?" menuWidth={310} options={categoryOptions}
              className="min-w-0 border-brand-hairline max-sm:border-t sm:before:absolute sm:before:inset-y-3 sm:before:left-0 sm:before:w-px sm:before:bg-slate-300" buttonClassName={searchField} />
            <SelectMenu label="Area" value={locality} onChange={setLocality} heading="Choose an area" menuWidth={340} searchPlaceholder="Find an area" options={areaOptions}
              className="min-w-0 border-brand-hairline max-sm:border-l max-sm:border-t sm:before:absolute sm:before:inset-y-3 sm:before:left-0 sm:before:w-px sm:before:bg-slate-300" buttonClassName={searchField} />
            <button type="submit" className="group/go relative isolate col-span-2 flex min-h-12 items-center justify-center gap-2 overflow-hidden rounded-2xl bg-gradient-to-br from-[#c9530f] to-brand-amber-dark px-7 text-sm font-bold text-white shadow-md transition duration-300 ease-soft hover:shadow-lg hover:shadow-brand-amber/40 active:scale-[0.97] focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white sm:col-span-1 sm:rounded-full sm:text-base">
              <span aria-hidden className="absolute inset-y-0 left-0 -z-10 w-1/2 -translate-x-full skew-x-[-20deg] bg-white/25 transition-transform duration-700 ease-soft group-hover/go:translate-x-[250%]" />
              Search <ArrowRight className="h-4 w-4 transition-transform duration-300 ease-soft group-hover/go:translate-x-1" aria-hidden />
            </button>
          </form>

          <ul className={`mx-auto mt-5 grid max-w-4xl gap-2 sm:mt-6 sm:flex sm:flex-wrap sm:justify-center sm:gap-3 ${QUICK_LINKS.length === 5 ? 'grid-cols-5' : 'grid-cols-4'}`}>
            {QUICK_LINKS.map(({ label, to, icon: Icon }, i) => (
              <li key={label} className="min-w-0 animate-rise" style={{ animationDelay: `${280 + i * 60}ms` }}>
                <Link to={to} className="group flex h-full flex-col items-center justify-center gap-1.5 rounded-2xl border border-white/25 bg-brand-navy-dark/55 px-1 py-2 text-[11px] font-bold text-white shadow-lg backdrop-blur-md transition duration-300 ease-soft hover:-translate-y-1 hover:border-white hover:bg-white hover:text-brand-navy hover:shadow-xl active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:flex-row sm:gap-2.5 sm:rounded-full sm:py-1.5 sm:pl-1.5 sm:pr-5 sm:text-sm">
                  <span aria-hidden className="grid h-9 w-9 place-items-center rounded-full bg-white/15 text-orange-300 transition duration-300 ease-soft group-hover:-rotate-6 group-hover:bg-brand-amber group-hover:text-white"><Icon className="h-[18px] w-[18px]" /></span> {label}
                </Link>
              </li>
            ))}
          </ul>

          {/* Real numbers from the site itself; each one appears only once it is known and not zero. */}
          <ul className="mt-6 flex min-h-6 flex-wrap items-center justify-center gap-x-5 gap-y-1.5 text-xs text-white/90 sm:mt-8 sm:gap-x-8 sm:text-sm">
            {stats.filter((s) => s.value > 0).map(({ value, label, icon: Icon }) => (
              <li key={label} className="inline-flex animate-rise items-center gap-1.5 max-sm:last:not-first:hidden">
                <Icon className="h-4 w-4 text-orange-300" aria-hidden /> <span><strong className="font-extrabold text-white">{value.toLocaleString('en-IN')}</strong> {label}</span>
              </li>
            ))}
          </ul>
          <p className="mt-4 text-right text-[10px] sm:text-[11px]">
            <span className="rounded bg-brand-navy-dark/80 px-2 py-1 text-white">Photo: DeepanjanGhosh, CC BY-SA 4.0</span>
          </p>
        </div>
      </section>

      <HomeSponsorCarousel />

      {/* Popular categories */}
      <section className="mt-8 bg-brand-surface py-8 sm:mt-10 sm:py-10">
        <div className="reveal mx-auto max-w-6xl px-4">
          <SectionHeader title="Popular Categories" sub="Local businesses, homes and services around Domlur" link={{ to: MARKETPLACE_ENABLED ? '/directory' : '/browse', label: 'View All Categories' }} />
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
      <section className="reveal mx-auto max-w-6xl px-4 pt-10 sm:pt-14">
        <SectionHeader title="Featured Listings" sub={MARKETPLACE_ENABLED ? 'The newest from local businesses in and around Domlur' : 'The newest homes in and around Domlur'}
          link={{ to: MARKETPLACE_ENABLED ? '/directory' : '/browse', label: 'Explore More' }}
          icon={<Star className="h-6 w-6 fill-amber-400 text-amber-400" aria-hidden />} />
        {featuredLoading ? (
          <div role="status" className="flex gap-4 overflow-hidden lg:grid lg:grid-cols-5">
            <span className="sr-only">Loading listings…</span>
            {Array.from({ length: FEATURED_COUNT }, (_, i) => (
              <span key={i} aria-hidden className="block w-[78%] shrink-0 overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface sm:w-[45%] lg:w-auto">
                <span className="block aspect-[5/3] animate-pulse bg-slate-200" />
                <span className="block space-y-3 p-4 pb-16"><span className="block h-4 w-4/5 animate-pulse rounded bg-slate-200" /><span className="block h-3 w-3/5 animate-pulse rounded bg-slate-200" /></span>
              </span>
            ))}
          </div>
        ) : featured.length === 0 ? (
          <p className="rounded-xl border border-dashed border-brand-hairline bg-brand-surface p-8 text-center text-brand-muted">No listings yet. Check back soon.</p>
        ) : (
          <ul className="-mx-4 flex snap-x scroll-px-4 gap-4 overflow-x-auto px-4 pb-6 pt-1 [scrollbar-width:none] sm:mx-0 sm:scroll-px-0 sm:px-0 lg:grid lg:grid-cols-5 lg:overflow-visible lg:pb-0 lg:pt-0 [&::-webkit-scrollbar]:hidden">
            {featured.map(({ key, slug, saveNoun = 'listing', ...item }) => (
              <ResultCard key={key} {...item} heading="h3" className="w-[78%] shrink-0 snap-start sm:w-[45%] lg:w-auto"
                saved={slug ? { on: saved.includes(slug), toggle: () => toggleSaved(slug), noun: saveNoun } : undefined} />
            ))}
          </ul>
        )}
      </section>

      {/* Real estate */}
      <section className="reveal mx-auto max-w-6xl px-4 pt-10 sm:pt-14">
        <SectionHeader title="Real Estate in Domlur" />
        <div className="grid gap-4 md:grid-cols-3">
          <Link to="/browse?type=flat" className="group flex overflow-hidden rounded-2xl border border-brand-amber/20 bg-brand-amber-soft transition duration-300 ease-soft hover:-translate-y-1 hover:shadow-xl">
            <div className="flex flex-1 flex-col justify-center gap-1 p-5 md:max-lg:p-4">
              <span className="mb-2 grid h-10 w-10 place-items-center rounded-lg border border-brand-amber/40 text-brand-amber"><House className="h-5 w-5" aria-hidden /></span>
              <h3 className="font-extrabold text-brand-ink">Flats for Rent</h3>
              <p className="text-xs text-brand-charcoal-soft">{propertyCount ? `${propertyCount.meta.total} Properties` : 'Verified homes'}</p>
              <span className="mt-3 inline-flex w-fit items-center gap-1 whitespace-nowrap rounded-md border border-brand-amber bg-white px-2.5 py-1.5 text-xs font-bold text-brand-amber transition-colors duration-200 group-hover:bg-brand-amber group-hover:text-white">View Listings <ArrowRight className="h-3.5 w-3.5" aria-hidden /></span>
            </div>
            <div className="w-2/5 shrink-0 overflow-hidden"><img src="/demo/pg-room-ochre.webp" alt="" loading="lazy" className="h-full w-full object-cover transition-transform duration-500 ease-soft group-hover:scale-105" /></div>
          </Link>
          <Link to={MARKETPLACE_ENABLED ? '/directory/real-estate' : '/browse?type=pg'} className="group flex overflow-hidden rounded-2xl border border-brand-navy/20 bg-brand-navy-soft transition duration-300 ease-soft hover:-translate-y-1 hover:shadow-xl">
            <div className="flex flex-1 flex-col justify-center gap-1 p-5 md:max-lg:p-4">
              <span className="mb-2 grid h-10 w-10 place-items-center rounded-lg border border-brand-navy/40 text-brand-navy"><Building2 className="h-5 w-5" aria-hidden /></span>
              <h3 className="font-extrabold text-brand-ink">{MARKETPLACE_ENABLED ? 'New Projects' : 'PGs & Rooms'}</h3>
              <p className="text-xs text-brand-charcoal-soft">{MARKETPLACE_ENABLED ? (realEstate ? `${realEstate.listing_count} Listings` : 'Homes, plots and offices') : 'Near your office'}</p>
              <span className="mt-3 inline-flex w-fit items-center gap-1 whitespace-nowrap rounded-md border border-brand-navy bg-white px-2.5 py-1.5 text-xs font-bold text-brand-navy transition-colors duration-200 group-hover:bg-brand-navy group-hover:text-white">View Projects <ArrowRight className="h-3.5 w-3.5" aria-hidden /></span>
            </div>
            <div className="grid w-2/5 shrink-0 place-items-center overflow-hidden bg-gradient-to-br from-sky-100 to-sky-300/70 p-3"><img src="/categories/real-estate.webp" alt="" loading="lazy" className="max-h-40 w-full object-contain drop-shadow-lg transition-transform duration-500 ease-soft group-hover:scale-110" /></div>
          </Link>
          <div className="flex flex-col items-center justify-center gap-2 rounded-2xl bg-gradient-to-br from-brand-navy to-brand-navy-dark p-6 text-center text-white shadow-md">
            <span className="grid h-12 w-12 place-items-center rounded-full bg-white/15 ring-1 ring-white/30"><House className="h-6 w-6" aria-hidden /></span>
            <h3 className="text-lg font-extrabold">Post Your Property</h3>
            <p className="max-w-[17rem] text-sm text-white/85">Reach thousands of potential buyers and tenants in Domlur.</p>
            <Link to="/become-pm" className="mt-2 rounded-lg bg-white px-6 py-2.5 text-sm font-bold text-brand-navy transition duration-200 hover:bg-brand-amber hover:text-white active:scale-95">Post Now</Link>
          </div>
        </div>
      </section>

      {/* Discover Domlur: photo cards into the About guide */}
      <section className="mt-12 bg-brand-surface py-10 sm:mt-14 sm:py-14">
        <div className="reveal mx-auto max-w-6xl px-4">
          <SectionHeader title="Discover Domlur" sub="Get to know the neighbourhood" link={{ to: '/about', label: 'About Domlur' }} />
          <ul className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            {DISCOVER.map(({ title, text, to, photo }) => (
              <li key={title}>
                <Link to={to} className="group relative isolate flex aspect-[4/5] flex-col sm:aspect-[16/10] lg:aspect-[4/5] justify-end overflow-hidden rounded-2xl bg-brand-navy-dark p-4 text-white shadow-md transition duration-300 ease-soft hover:-translate-y-1 hover:shadow-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy sm:p-5">
                  <img src={photo.src} alt="" loading="lazy" className="absolute inset-0 -z-20 h-full w-full object-cover transition-transform duration-700 ease-soft group-hover:scale-110" />
                  <span aria-hidden className="absolute inset-0 -z-10 bg-gradient-to-t from-brand-navy-dark from-5% via-brand-navy-dark/75 via-35% to-transparent to-75%" />
                  <h3 className="flex items-center gap-1.5 text-base font-extrabold sm:text-xl">
                    {title} <ArrowRight className="h-4 w-4 shrink-0 transition-transform duration-300 ease-soft group-hover:translate-x-1.5 sm:h-5 sm:w-5" aria-hidden />
                  </h3>
                  <p className="mt-1 text-xs leading-snug text-white/90 sm:text-sm">{text}</p>
                </Link>
              </li>
            ))}
          </ul>
          <p className="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-brand-muted">
            {DISCOVER.map(({ title, photo }) => <PhotoCredit key={title} credit={photo.credit} />)}
          </p>
        </div>
      </section>

      {/* Local updates: one lead story, the rest as a list beside it */}
      <section id="local-updates" className="reveal mx-auto max-w-6xl scroll-mt-40 px-4 pt-10 sm:pt-14">
        <SectionHeader title="Local Updates" />
        <div className="grid gap-4 lg:grid-cols-2">
          {LOCAL_UPDATES.map((u, i) => i === 0 ? (
            <article key={u.id} className="group relative isolate flex min-h-64 flex-col items-start justify-end overflow-hidden rounded-2xl bg-brand-navy-dark p-5 text-white shadow-md sm:min-h-80 sm:p-7 lg:row-span-3">
              <img src={u.image} alt={u.imageAlt} loading="lazy" className="absolute inset-0 -z-20 h-full w-full object-cover transition-transform duration-700 ease-soft group-hover:scale-105" />
              <span aria-hidden className="absolute inset-0 -z-10 bg-gradient-to-t from-brand-navy-dark via-brand-navy-dark/60 via-45% to-transparent" />
              <span className={`rounded-full px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wide ${UPDATE_BADGE[u.tag]}`}>{u.tag}</span>
              <h3 className="mt-3 text-balance text-xl font-extrabold leading-tight sm:text-2xl">{u.title}</h3>
              <p className="mt-2 flex items-center gap-1.5 text-sm text-white/90"><Clock className="h-4 w-4" aria-hidden /> {u.timeAgo}</p>
            </article>
          ) : (
            <article key={u.id} className="group flex overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface shadow-sm transition duration-300 ease-soft hover:border-brand-navy/30 hover:shadow-lg">
              <div className="relative w-32 shrink-0 overflow-hidden bg-brand-canvas sm:w-44">
                <img src={u.image} alt={u.imageAlt} loading="lazy" className="absolute inset-0 h-full w-full object-cover transition-transform duration-500 ease-soft group-hover:scale-105" />
              </div>
              <div className="flex min-h-28 min-w-0 flex-1 flex-col items-start justify-center p-4">
                <span className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-white ${UPDATE_BADGE[u.tag]}`}>{u.tag}</span>
                <h3 className="mt-2 text-sm font-extrabold leading-snug text-brand-ink sm:text-base">{u.title}</h3>
                <p className="mt-1.5 flex items-center gap-1 text-xs text-brand-muted"><Clock className="h-3.5 w-3.5" aria-hidden /> {u.timeAgo}</p>
              </div>
            </article>
          ))}
          <article className="flex flex-wrap items-center gap-4 rounded-2xl border border-brand-amber/20 bg-brand-amber-soft p-5 lg:col-span-2">
            <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-white text-brand-amber shadow-sm"><Megaphone className="h-6 w-6" strokeWidth={1.7} aria-hidden /></span>
            <div className="min-w-0 flex-1 basis-48">
              <h3 className="font-extrabold text-brand-ink">Your business here</h3>
              <p className="mt-0.5 text-sm text-brand-charcoal-soft">Reach thousands of Domlur residents with a sponsored card.</p>
            </div>
            <a href="mailto:hello@domlur.com" className="group inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg bg-brand-amber px-5 text-sm font-bold text-white transition duration-200 hover:bg-brand-amber-dark active:scale-95 max-sm:w-full">
              Advertise With Us <ArrowRight className="h-4 w-4 transition-transform duration-300 ease-soft group-hover:translate-x-1" aria-hidden />
            </a>
          </article>
        </div>
        <p className="mt-3 text-[11px] text-brand-muted">Photos: {LOCAL_UPDATES.map((u) => u.credit).join(' · ')}, via Wikimedia Commons.</p>
      </section>

      {/* Community */}
      <section id="community" className="reveal mx-auto max-w-6xl scroll-mt-40 px-4 pt-10 sm:pt-14">
        <SectionHeader title="Community" />
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          {COMMUNITY.map(({ label, sub, icon: Icon, bg, fg, to }) => (
            <Link key={label} to={to} className={`group flex flex-col items-center rounded-2xl ${bg} px-3 py-6 text-center transition duration-300 ease-soft hover:-translate-y-1 hover:shadow-lg active:scale-95 focus-visible:outline-2 focus-visible:outline-brand-navy`}>
              <span className={`grid h-14 w-14 place-items-center rounded-full bg-white shadow-sm transition-transform duration-300 ease-soft group-hover:-rotate-6 group-hover:scale-110 ${fg}`}><Icon className="h-7 w-7" strokeWidth={1.7} aria-hidden /></span>
              <span className="mt-2.5 text-sm font-extrabold leading-tight text-brand-ink">{label}</span>
              <span className="mt-0.5 text-xs text-brand-charcoal-soft">{sub}</span>
            </Link>
          ))}
        </div>
      </section>

      {/* Business CTA */}
      <section className="relative mt-12 overflow-hidden bg-gradient-to-r from-brand-navy to-[#1450b8] text-white sm:mt-16 md:-mb-16">
        <svg viewBox="0 0 600 160" preserveAspectRatio="xMaxYMax meet" className="absolute bottom-0 right-0 hidden h-full w-1/2 opacity-25 sm:block" aria-hidden>
          <g fill="none" stroke="#fff" strokeWidth="2">
            <path d="M330 160V70h40v90M370 160V30h50v130M420 160V80h35v80M455 160V50h45v110M500 160V95h40v65" />
            <path d="M385 48h20M385 70h20M385 92h20M470 70h15M470 92h15M470 114h15M300 160h300" />
          </g>
        </svg>
        <div className="relative mx-auto flex max-w-6xl flex-col items-start justify-between gap-5 px-4 py-10 sm:py-14 md:flex-row md:items-center">
          <div>
            <h2 className="text-2xl font-extrabold tracking-tight sm:text-3xl">Own a business in Domlur?</h2>
            <p className="mt-1.5 text-sm text-white/90 sm:text-base">Get discovered by thousands of local customers.</p>
          </div>
          <div className="grid gap-3 max-sm:w-full max-sm:text-center sm:flex">
            <Link to={MARKETPLACE_ENABLED ? '/vendor' : '/become-pm'} className="rounded-lg bg-white px-6 py-3 text-sm font-bold text-brand-navy shadow-md transition duration-200 hover:-translate-y-0.5 hover:shadow-xl active:scale-95">Add Your Business</Link>
            <a href="mailto:hello@domlur.com" className="rounded-lg bg-brand-amber px-6 py-3 text-sm font-bold text-white shadow-md transition duration-200 hover:-translate-y-0.5 hover:bg-brand-amber-dark hover:shadow-xl active:scale-95">Advertise With Us</a>
          </div>
        </div>
      </section>
    </div>
  );
}
