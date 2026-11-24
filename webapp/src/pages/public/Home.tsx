import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  Building2,
  ChevronDown,
  ChevronRight,
  Dumbbell,
  House,
  LayoutGrid,
  Scissors,
  Search,
  ShoppingCart,
  Star,
  Stethoscope,
  Utensils,
  Wrench,
  Hospital,
  Briefcase,
  CalendarDays,
  KeyRound,
  MessageCircle,
  ShoppingBag,
  Tag,
  type LucideIcon,
} from 'lucide-react';
import { listingsApi } from '@/api/listings';
import { marketplaceApi } from '@/api/marketplace';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { apiUrl } from '@/api/client';
import { categoryIcon } from '@/lib/categoryIcons';
import { reviewsApi } from '@/api/reviews';
import { referenceApi } from '@/api/reference';
import { ListingCard } from '@/components/ListingCard';
import { LOCAL_UPDATES, type LocalUpdate } from '@/lib/localUpdates';

const UPDATE_BADGE: Record<LocalUpdate['tag'], string> = {
  Traffic: 'bg-brand-navy',
  Civic: 'bg-brand-navy',
  Opening: 'bg-brand-amber',
  Metro: 'bg-brand-navy',
  Event: 'bg-brand-navy',
};

// Placeholder box for ad inventory — swap the inner content for a real ad tag.
function AdSpace({ label, size, className = '' }: { label: string; size: string; className?: string }) {
  return (
    <div
      className={`flex flex-col items-center justify-center rounded-lg border border-dashed border-brand-muted/40 bg-brand-hairline/40 text-center text-brand-charcoal-soft ${className}`}
    >
      <span className="text-sm font-semibold uppercase tracking-wide">{label}</span>
      <span className="text-xs">({size})</span>
    </div>
  );
}

const QUICK_LINKS: { label: string; icon: LucideIcon; q: string }[] = [
  { label: 'Rent / Buy', icon: House, q: '' },
  { label: 'Food', icon: Utensils, q: 'Food' },
  { label: 'Hospitals', icon: Hospital, q: 'Hospital' },
  { label: 'Services', icon: Wrench, q: 'Services' },
  { label: 'More', icon: LayoutGrid, q: '' },
];

const CATEGORIES: { label: string; icon: LucideIcon; color: string; q: string }[] = [
  { label: 'Restaurants', icon: Utensils, color: 'text-brand-navy', q: 'Restaurant' },
  { label: 'PG / Rentals', icon: House, color: 'text-brand-navy', q: 'PG' },
  { label: 'Real Estate', icon: Building2, color: 'text-brand-navy', q: 'Flat' },
  { label: 'Clinics & Hospitals', icon: Stethoscope, color: 'text-brand-navy', q: 'Clinic' },
  { label: 'Gyms & Fitness', icon: Dumbbell, color: 'text-brand-navy', q: 'Gym' },
  { label: 'Grocery Stores', icon: ShoppingCart, color: 'text-brand-navy', q: 'Grocery' },
  { label: 'Salons & Spas', icon: Scissors, color: 'text-brand-navy', q: 'Salon' },
  { label: 'Home Services', icon: Wrench, color: 'text-brand-navy', q: 'Services' },
];

// OLX-style category icons: strong icon colour on a soft round tint.
const COMMUNITY: { label: string; sub: string; icon: LucideIcon; bg: string; fg: string; to: string }[] = [
  { label: 'Buy / Sell', sub: 'Post free ads', icon: ShoppingBag, bg: 'bg-brand-navy-soft', fg: 'text-brand-navy', to: '/become-pm' },
  { label: 'Jobs in Domlur', sub: 'Find local jobs', icon: Briefcase, bg: 'bg-brand-navy-soft', fg: 'text-brand-navy', to: '/browse' },
  { label: 'Rooms & Flatmates', sub: 'Find your match', icon: KeyRound, bg: 'bg-brand-navy-soft', fg: 'text-brand-navy', to: '/browse?q=flatmate' },
  { label: 'Events', sub: 'Local events', icon: CalendarDays, bg: 'bg-brand-navy-soft', fg: 'text-brand-navy', to: '/browse' },
  { label: 'Offers & Deals', sub: 'Exclusive offers', icon: Tag, bg: 'bg-brand-navy-soft', fg: 'text-brand-navy', to: '/browse' },
  { label: 'Domlur Forum', sub: 'Join discussion', icon: MessageCircle, bg: 'bg-brand-navy-soft', fg: 'text-brand-navy', to: '/messages' },
];

// Simple city-skyline silhouette for the hero background — no image asset needed.
function Skyline() {
  return (
    <svg viewBox="0 0 1200 200" preserveAspectRatio="none" className="absolute inset-x-0 bottom-0 h-32 w-full opacity-10" aria-hidden>
      <path
        fill="#ffffff"
        d="M0 200V140h40v-30h30v50h25V90h45v70h20v-40h35v-60h50v100h20V70h40v90h30v-50h25v70h35V60h55v100h20v-70h40v90h25V100h45v60h30V40h60v120h25v-60h40v80h30V80h50v80h20v-50h35v70h30V90h45v70h25v-40h40v80h30V70h55v130Z"
      />
    </svg>
  );
}

function SectionHeader({ title, sub, link }: { title: string; sub?: string; link?: { to: string; label: string } }) {
  return (
    <div className="mb-5 flex items-end justify-between gap-4">
      <div>
        <h2 className="text-xl font-bold text-brand-ink sm:text-2xl">{title}</h2>
        {sub && <p className="mt-0.5 text-xs text-brand-muted">{sub}</p>}
      </div>
      {link && (
        <Link to={link.to} className="inline-flex shrink-0 items-center gap-0.5 text-sm font-semibold text-brand-navy hover:underline">
          {link.label} <ChevronRight className="h-4 w-4" />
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

  const { data: listingsPage, isLoading } = useQuery({
    queryKey: ['listings', 'home'],
    queryFn: () => listingsApi.list({ sort: 'recent' }, 1, 8),
  });

  const { data: reviews } = useQuery({
    queryKey: ['reviews', 'home'],
    queryFn: () => reviewsApi.list({ review_type: 'listing' }),
  });

  // Catalog-backed category cards (flag on). Same eight cards, now driven by the database:
  // stable slugs, real counts, and any category staff add later appears with no code change.
  const { data: catalogCategories } = useQuery({
    queryKey: ['marketplace', 'categories'],
    queryFn: marketplaceApi.categories,
    enabled: MARKETPLACE_ENABLED,
  });

  // One sponsored placement (slice 2): an approved, in-schedule banner from a verified vendor with an active plan.
  const { data: sponsored } = useQuery({
    queryKey: ['marketplace', 'banners', 'home_top'],
    queryFn: () => marketplaceApi.banners('home_top'),
    enabled: MARKETPLACE_ENABLED,
  });
  const sponsoredBanner = sponsored?.[0];

  const { data: localities } = useQuery({
    queryKey: ['localities', 'home'],
    queryFn: () => referenceApi.localities(),
  });

  function go(q: string) {
    navigate(q ? `/browse?q=${encodeURIComponent(q)}` : '/browse');
  }

  function onSearch(e: React.FormEvent) {
    e.preventDefault();
    go([query, category, locality].filter(Boolean).join(' '));
  }

  const listings = listingsPage?.data ?? [];
  const total = listingsPage?.meta.total;

  const topLocalities = [...(localities ?? [])].sort((a, b) => b.listing_count - a.listing_count).slice(0, 8);

  return (
    <div>
      {/* Hero */}
      <section className="relative overflow-hidden bg-gradient-to-b from-brand-navy-dark via-[#123a7a] to-brand-navy text-white">
        {/* Photo: Vidhana Soudha, Bengaluru — see public/hero/credits.json */}
        <img
          src="/hero/vidhana-soudha.jpg"
          alt="Vidhana Soudha, Bengaluru, lit up at night"
          className="absolute inset-0 h-full w-full object-cover object-[60%_40%]"
          style={{ filter: 'grayscale(0.85) contrast(1.05)' }}
        />
        <div className="absolute inset-0 bg-gradient-to-b from-slate-950/65 via-slate-900/45 to-slate-950/75" />
        <p className="absolute bottom-1.5 right-3 z-10 text-[10px] text-white/40">
          Photo: DeepanjanGhosh, CC BY-SA 4.0 — Wikimedia Commons
        </p>
        <div className="relative mx-auto max-w-4xl px-4 py-16 text-center sm:py-20">
          <h1 className="text-3xl font-extrabold leading-tight sm:text-5xl">
            Everything You Need in Domlur,
            <br />
            <span className="text-brand-amber">One Place.</span>
          </h1>
          <p className="mx-auto mt-4 max-w-md text-sm text-white/85 sm:text-base">
            Discover the best places, homes, services and updates in and around Domlur.
          </p>

          <form
            onSubmit={onSearch}
            className="mx-auto mt-8 flex max-w-3xl flex-col overflow-hidden rounded-xl bg-white text-brand-ink shadow-2xl sm:flex-row"
          >
            <label className="flex flex-1 items-center gap-2 px-4">
              <input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                aria-label="Search"
                placeholder="Search for flats, PGs, restaurants, services…"
                className="min-w-0 flex-1 bg-transparent py-3.5 text-sm placeholder:text-brand-muted focus:outline-none"
              />
              <Search className="h-4 w-4 text-brand-muted" />
            </label>
            <div className="relative border-t border-brand-hairline sm:w-44 sm:border-l sm:border-t-0">
              <select
                aria-label="Category"
                value={category}
                onChange={(e) => setCategory(e.target.value)}
                className="h-full w-full appearance-none bg-transparent px-4 py-3.5 text-sm focus:outline-none"
              >
                <option value="">All Categories</option>
                <option value="Flat">Flats</option>
                <option value="PG">PG</option>
                <option value="Room">Rooms</option>
                <option value="Flatmate">Flatmates</option>
              </select>
              <ChevronDown className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-brand-muted" />
            </div>
            <div className="relative border-t border-brand-hairline sm:w-36 sm:border-l sm:border-t-0">
              <select
                aria-label="Area"
                value={locality}
                onChange={(e) => setLocality(e.target.value)}
                className="h-full w-full appearance-none bg-transparent px-4 py-3.5 text-sm focus:outline-none"
              >
                <option value="">Any area</option>
                {(localities ?? []).map((l) => (
                  <option key={l.id} value={l.name}>{l.name}</option>
                ))}
              </select>
              <ChevronDown className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-brand-muted" />
            </div>
            <button type="submit" className="bg-brand-amber px-8 py-3.5 text-sm font-bold text-white hover:bg-brand-amber-dark">
              Search
            </button>
          </form>

          <div className="mt-6 flex flex-wrap justify-center gap-3">
            {QUICK_LINKS.map(({ label, icon: Icon, q }) => (
              <button
                key={label}
                onClick={() => go(q)}
                className="inline-flex items-center gap-2 rounded-lg border border-white/25 bg-white/10 px-4 py-2.5 text-sm font-semibold backdrop-blur transition hover:bg-white/20"
              >
                <Icon className="h-4 w-4" />
                {label}
              </button>
            ))}
          </div>
        </div>
      </section>

      {/* Top banner ad */}
      <div className="mx-auto max-w-6xl px-4 pt-8">
        {sponsoredBanner ? (
          <a
            href={sponsoredBanner.target_url}
            target="_blank"
            rel="sponsored noopener noreferrer"
            className="relative block overflow-hidden rounded-lg border border-brand-hairline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
          >
            <img src={apiUrl(sponsoredBanner.image_url)} alt={sponsoredBanner.alt_text} className="h-20 w-full object-cover sm:h-24" />
            <span className="absolute right-2 top-2 rounded bg-black/60 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Sponsored</span>
            <span className="sr-only"> — sponsored by {sponsoredBanner.advertiser}; opens in a new tab</span>
          </a>
        ) : (
          <AdSpace label="Top Banner Ad Space" size="970 × 90" className="h-20 sm:h-24" />
        )}
      </div>

      {/* Popular categories */}
      <section className="mx-auto max-w-6xl px-4 pt-12">
        <SectionHeader
          title="Popular Categories"
          link={{ to: MARKETPLACE_ENABLED ? '/directory' : '/browse', label: 'View All Categories' }}
        />
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
          {MARKETPLACE_ENABLED && catalogCategories
            ? catalogCategories.map((c) => {
                const Icon = categoryIcon(c.icon);
                return (
                  <Link
                    key={c.slug}
                    to={`/directory/${c.slug}`}
                    className="group flex flex-col items-center gap-2 rounded-xl border border-brand-hairline bg-brand-surface px-2 py-5 text-center transition hover:-translate-y-0.5 hover:border-brand-amber hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
                  >
                    <Icon className="h-8 w-8 text-brand-navy transition-colors group-hover:text-brand-amber" strokeWidth={1.5} aria-hidden />
                    <span className="text-xs font-semibold text-brand-ink">{c.name}</span>
                    <span className="text-[11px] text-brand-muted">
                      {c.listing_count === 0 ? 'No listings yet' : `${c.listing_count} ${c.listing_count === 1 ? 'listing' : 'listings'}`}
                    </span>
                  </Link>
                );
              })
            : CATEGORIES.map(({ label, icon: Icon, color, q }) => (
                <button
                  key={label}
                  onClick={() => go(q)}
                  className="group flex flex-col items-center gap-2 rounded-xl border border-brand-hairline bg-brand-surface px-2 py-5 text-center transition hover:-translate-y-0.5 hover:border-brand-amber hover:shadow-md"
                >
                  <Icon className={`h-8 w-8 ${color} transition-colors group-hover:text-brand-amber`} strokeWidth={1.5} />
                  <span className="text-xs font-semibold text-brand-ink">{label}</span>
                </button>
              ))}
        </div>
      </section>

      {/* Featured listings (real data) */}
      <section className="mx-auto max-w-6xl px-4 pt-12">
        <SectionHeader
          title="★ Featured Listings"
          sub="Handpicked homes in and around Domlur"
          link={{ to: '/browse', label: 'View All' }}
        />
        {isLoading ? (
          <p className="text-brand-muted">Loading listings…</p>
        ) : listings.length === 0 ? (
          <p className="rounded-xl border border-dashed border-brand-hairline bg-brand-surface p-8 text-center text-brand-muted">
            No listings yet — check back soon.
          </p>
        ) : (
          <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
            {listings.map((listing) => (
              <ListingCard key={listing.id} listing={listing} />
            ))}
          </div>
        )}
      </section>

      {/* Real estate */}
      <section className="mx-auto max-w-6xl px-4 pt-12">
        <SectionHeader title="Real Estate in Domlur" link={{ to: '/browse', label: 'View All Properties' }} />
        <div className="grid gap-5 md:grid-cols-3">
          <Link to="/browse?q=flat" className="group flex overflow-hidden rounded-xl border border-brand-hairline bg-brand-surface transition hover:shadow-md">
            <div className="flex flex-1 flex-col justify-center gap-1 p-5">
              <h3 className="font-bold text-brand-ink">Flats for Rent</h3>
              <p className="text-xs text-brand-muted">{total != null ? `${total}+ Properties` : 'Verified homes'}</p>
              <span className="mt-3 w-fit rounded-md border border-brand-navy px-3 py-1 text-xs font-semibold text-brand-navy group-hover:bg-brand-navy group-hover:text-white">
                View Listings
              </span>
            </div>
            <div className="flex w-2/5 shrink-0 items-center justify-center pr-4">
              <span className="flex h-20 w-20 items-center justify-center rounded-full bg-brand-navy-soft transition group-hover:scale-105 sm:h-24 sm:w-24">
                <House className="h-9 w-9 text-brand-navy sm:h-11 sm:w-11" strokeWidth={1.75} />
              </span>
            </div>
          </Link>
          <Link to="/browse?q=pg" className="group flex overflow-hidden rounded-xl border border-brand-hairline bg-brand-surface transition hover:shadow-md">
            <div className="flex flex-1 flex-col justify-center gap-1 p-5">
              <h3 className="font-bold text-brand-ink">PGs &amp; Rooms</h3>
              <p className="text-xs text-brand-muted">{localities ? `${localities.length}+ Localities` : 'Near your office'}</p>
              <span className="mt-3 w-fit rounded-md border border-brand-navy px-3 py-1 text-xs font-semibold text-brand-navy group-hover:bg-brand-navy group-hover:text-white">
                View Projects
              </span>
            </div>
            <div className="flex w-2/5 shrink-0 items-center justify-center pr-4">
              <span className="flex h-20 w-20 items-center justify-center rounded-full bg-brand-navy-soft transition group-hover:scale-105 sm:h-24 sm:w-24">
                <Building2 className="h-9 w-9 text-brand-navy sm:h-11 sm:w-11" strokeWidth={1.75} />
              </span>
            </div>
          </Link>
          <div className="flex flex-col items-center justify-center gap-2 rounded-xl border border-brand-navy/30 bg-brand-navy-soft p-6 text-center">
            <span className="flex h-16 w-16 items-center justify-center rounded-full bg-white">
              <House className="h-8 w-8 text-brand-navy" strokeWidth={1.75} />
            </span>
            <h3 className="text-lg font-bold text-brand-ink">Post Your Property</h3>
            <p className="max-w-[16rem] text-xs text-brand-charcoal-soft">Reach thousands of potential buyers and tenants in Domlur.</p>
            <Link to="/become-pm" className="mt-2 rounded-md bg-brand-navy px-5 py-2 text-sm font-bold text-white hover:bg-brand-navy-dark">
              Post Now – It's Free!
            </Link>
          </div>
        </div>
      </section>

      {/* Localities */}
      {topLocalities.length > 0 && (
        <section className="mx-auto max-w-6xl px-4 pt-12">
          <SectionHeader title="Browse by Locality" sub="Zero-brokerage verified flats, PGs & rooms" />
          <div className="flex flex-wrap gap-2">
            {topLocalities.map((loc) => (
              <button
                key={loc.id}
                onClick={() => go(loc.name)}
                className="rounded-full border border-brand-hairline bg-brand-surface px-4 py-2 text-sm font-medium text-brand-charcoal hover:border-brand-navy hover:text-brand-navy"
              >
                {loc.name} <span className="text-brand-muted">· {loc.listing_count}</span>
              </button>
            ))}
          </div>
        </section>
      )}

      {/* Testimonials */}
      {reviews && reviews.length > 0 && (
        <section className="mx-auto max-w-6xl px-4 pt-12">
          <SectionHeader title="What people say" />
          <div className="grid grid-cols-1 gap-5 sm:grid-cols-3">
            {reviews.slice(0, 3).map((review) => (
              <div key={review.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-5">
                <div className="flex items-center gap-3">
                  <span className="flex h-9 w-9 items-center justify-center rounded-full bg-brand-navy-soft text-sm font-bold text-brand-navy">
                    {review.author_name.charAt(0).toUpperCase()}
                  </span>
                  <div>
                    <p className="text-sm font-bold text-brand-ink">{review.author_name}</p>
                    <div className="flex text-brand-amber">
                      {Array.from({ length: review.overall_rating }, (_, i) => (
                        <Star key={i} className="h-3 w-3 fill-current" />
                      ))}
                    </div>
                  </div>
                </div>
                <p className="mt-3 text-sm text-brand-charcoal-soft">{review.body || 'Rated their experience highly.'}</p>
              </div>
            ))}
          </div>
        </section>
      )}

      {/* Local updates + sidebar ad */}
      <section id="local-updates" className="mx-auto grid max-w-6xl scroll-mt-32 gap-6 px-4 pt-12 lg:grid-cols-[1fr_300px]">
        <div>
          <SectionHeader title="Local Updates" link={{ to: '/#local-updates', label: 'View All Updates' }} />
          <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
            {LOCAL_UPDATES.map((u) => {
              return (
                <article key={u.id} className="overflow-hidden rounded-xl border border-brand-hairline bg-brand-surface transition hover:shadow-md">
                  <div className="relative aspect-[4/3] overflow-hidden bg-brand-canvas">
                    <img src={u.image} alt={u.imageAlt} loading="lazy" className="h-full w-full object-cover" />
                    <span className={`absolute left-2 top-2 rounded px-1.5 py-0.5 text-[10px] font-bold uppercase text-white ${UPDATE_BADGE[u.tag]}`}>
                      {u.tag}
                    </span>
                  </div>
                  <div className="p-3">
                    <h3 className="line-clamp-3 text-sm font-semibold text-brand-ink">{u.title}</h3>
                    <p className="mt-2 text-xs text-brand-muted">{u.timeAgo}</p>
                  </div>
                </article>
              );
            })}
          </div>
          <p className="mt-3 text-[11px] text-brand-muted">
            Photos: {LOCAL_UPDATES.map((u) => u.credit).join(' · ')} — via Wikimedia Commons.
          </p>
        </div>
        <AdSpace label="Sidebar Ad Space" size="300 × 250" className="h-[250px] lg:mt-12" />
      </section>

      {/* Community — OLX-style category row: round icon + label, swipeable on phones */}
      <section className="mx-auto max-w-6xl px-4 pt-12">
        <SectionHeader title="Community" sub="Explore what's happening around Domlur" link={{ to: '/browse', label: 'View all' }} />
        <div className="-mx-4 flex snap-x gap-5 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:gap-y-8 sm:overflow-visible sm:px-0 lg:grid-cols-6">
          {COMMUNITY.map(({ label, sub, icon: Icon, bg, fg, to }) => (
            <Link key={label} to={to} className="group flex w-24 shrink-0 snap-start flex-col items-center text-center sm:w-auto">
              <span className={`flex h-20 w-20 items-center justify-center rounded-full ${bg} transition group-hover:scale-105 group-hover:bg-brand-amber-soft sm:h-24 sm:w-24`}>
                <Icon className={`h-9 w-9 sm:h-10 sm:w-10 ${fg} transition-colors group-hover:text-brand-amber`} strokeWidth={1.75} />
              </span>
              <span className="mt-2.5 text-sm font-bold leading-tight text-brand-ink group-hover:text-brand-navy">{label}</span>
              <span className="mt-0.5 text-xs text-brand-muted">{sub}</span>
            </Link>
          ))}
        </div>
      </section>

      {/* CTA band */}
      <section className="relative -mb-16 mt-14 overflow-hidden bg-brand-navy text-white">
        <Skyline />
        <div className="relative mx-auto flex max-w-6xl flex-col items-start justify-between gap-5 px-4 py-10 md:flex-row md:items-center">
          <div>
            <h2 className="text-2xl font-bold">Own a property in Domlur?</h2>
            <p className="mt-1 text-sm text-white/80">Get discovered by thousands of local tenants and buyers.</p>
          </div>
          <div className="flex flex-wrap gap-3">
            <Link to="/become-pm" className="rounded-lg bg-white px-6 py-3 text-sm font-bold text-brand-navy hover:bg-brand-navy-soft">
              Add Your Property
            </Link>
            <a href="mailto:hello@domlur.com" className="rounded-lg bg-brand-amber px-6 py-3 text-sm font-bold text-white hover:bg-brand-amber-dark">
              Advertise With Us
            </a>
          </div>
        </div>
      </section>
    </div>
  );
}
