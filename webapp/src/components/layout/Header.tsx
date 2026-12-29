import { useCallback, useEffect, useRef, useState, useSyncExternalStore, type FormEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import {
  BedDouble, Bell, Briefcase, Building2, Car, ChevronDown, ChevronRight, Dumbbell, Heart, House, LayoutGrid, MapPin,   MessageCircle, PawPrint, Plus, Scissors, Search, Shirt, ShoppingCart, Smartphone, Sofa, Sprout, Stethoscope,
  Store, UserRound, Utensils, Wrench, X, type LucideIcon,
} from 'lucide-react';
import { useAuth } from '@/auth/AuthContext';
import { BrandLogo } from '@/components/BrandLogo';
import { ROLES } from '@/types/models';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { RollingHint } from '@/components/ui/RollingHint';
import { SelectMenu } from '@/components/ui/SelectMenu';
import { CategoryMegaMenu } from '@/components/layout/CategoryMegaMenu';
import { AccountMenu } from '@/components/layout/AccountMenu';
import { TopBar } from '@/components/layout/TopBar';
import { MEGA_MENUS } from '@/lib/megaMenus';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { favoritesApi } from '@/api/favorites';
import { marketplaceApi } from '@/api/marketplace';
import { notificationsApi } from '@/api/notifications';
import { onSavedChange, readSaved } from '@/lib/catalogDisplay';

type MenuLink = { label: string; to: string };
/** `photo`: a cut-out picture for the phone Categories sheet (the icon is shown where there is none). */
type Category = MenuLink & { icon: LucideIcon; tint: string; photo?: string };

const PG_PATH = MARKETPLACE_ENABLED ? '/directory/pg-rentals' : '/browse?type=pg';
const dir = (slug: string) => `/directory/${slug}`;
// The home page's category pictures (public/categories, see Home.tsx) and the header menus' pictures (public/menu).
const pic = (slug: string) => `/categories/${slug}.webp`;

// The category chips under the search bar. Property search is always there; the rest are directory categories and
// exist only when the marketplace is switched on.
const CHIPS: Category[] = [
  { label: 'House/Flat', to: '/browse?type=flat', icon: House, tint: 'text-sky-700', photo: pic('real-estate') },
  { label: 'PG & Hostels', to: PG_PATH, icon: BedDouble, tint: 'text-emerald-700', photo: pic('pg-rentals') },
  ...(MARKETPLACE_ENABLED ? [
    { label: 'Commercial', to: `${dir('real-estate')}?a.property_type=Commercial`, icon: Store, tint: 'text-violet-700', photo: '/menu/real-estate-commercial.webp' },
    { label: 'Services', to: dir('home-services'), icon: Wrench, tint: 'text-amber-700', photo: pic('home-services') },
    { label: 'Vehicles', to: dir('vehicles'), icon: Car, tint: 'text-rose-700', photo: pic('vehicles') },
    { label: 'Furniture', to: dir('home-furniture'), icon: Sofa, tint: 'text-orange-700', photo: pic('home-furniture') },
    { label: 'Jobs', to: dir('jobs'), icon: Briefcase, tint: 'text-indigo-700', photo: pic('jobs') },
  ] : []),
];
// Everything else, shown under "More" (desktop) and in the Categories sheet (phones) together with the chips.
const MORE: Category[] = MARKETPLACE_ENABLED ? [
  { label: 'Mobiles & Electronics', to: dir('mobiles-electronics'), icon: Smartphone, tint: 'text-sky-700', photo: pic('mobiles-electronics') },
  { label: 'Fashion & Beauty', to: dir('fashion-beauty'), icon: Shirt, tint: 'text-pink-700', photo: pic('fashion-beauty') },
  { label: 'Pets', to: dir('pets'), icon: PawPrint, tint: 'text-amber-700', photo: pic('pets') },
  { label: 'Agriculture & Farming', to: dir('agriculture-farming'), icon: Sprout, tint: 'text-emerald-700', photo: pic('agriculture-farming') },
  { label: 'Real Estate', to: dir('real-estate'), icon: Building2, tint: 'text-violet-700', photo: '/menu/real-estate-plot.webp' },
  { label: 'Restaurants', to: dir('restaurants'), icon: Utensils, tint: 'text-orange-700', photo: pic('restaurants') },
  { label: 'Clinics & Hospitals', to: dir('clinics-hospitals'), icon: Stethoscope, tint: 'text-rose-700', photo: pic('clinics-hospitals') },
  { label: 'Gyms & Fitness', to: dir('gyms-fitness'), icon: Dumbbell, tint: 'text-indigo-700', photo: pic('gyms-fitness') },
  { label: 'Grocery Stores', to: dir('grocery-stores'), icon: ShoppingCart, tint: 'text-emerald-700', photo: pic('grocery-stores') },
  { label: 'Salons & Spas', to: dir('salons-spas'), icon: Scissors, tint: 'text-pink-700', photo: pic('salons-spas') },
] : [];
const AREAS = [
  { value: 'Bengaluru', label: 'Bengaluru', hint: 'The whole city', icon: <Building2 size={16} /> },
  { value: 'Domlur', label: 'Domlur', hint: 'Your neighbourhood', icon: <MapPin size={16} /> },
  { value: 'Indiranagar', label: 'Indiranagar', hint: 'Right next to Domlur', icon: <MapPin size={16} /> },
];

function dashboardLinkFor(hasRole: (...r: string[]) => boolean): MenuLink | null {
  if (hasRole(ROLES.SUPER_ADMIN, ROLES.MODERATOR)) return { to: '/admin/pm-applications', label: 'Admin' };
  if (MARKETPLACE_ENABLED && hasRole(ROLES.SUPPORT, ROLES.BILLING)) return { to: '/admin', label: 'Staff area' };
  if (hasRole(ROLES.PROPERTY_MANAGER)) return { to: '/pm', label: 'PM Dashboard' };
  if (hasRole(ROLES.TENANT)) return { to: '/tenant', label: 'My Tenancy' };
  return null;
}

function isActive(pathname: string, search: string, to: string) {
  const [path, query = ''] = to.split('?');
  if (path === '/browse') return pathname === '/browse' && new URLSearchParams(search).get('type') === new URLSearchParams(query).get('type');
  if (query) return pathname === path && search.includes(query);
  return pathname === path || pathname.startsWith(`${path}/`);
}

/** Location + keyword search. Sends both to the property search, the same way the homepage search does. */
// What the search box suggests, one at a time. It searches properties, so these are all homes.
const HINTS = ['Search flats', 'Search PG & hostels', 'Search 2 BHK', 'Search by area'];

function HeaderSearch({ id, onDone }: { id: string; onDone?: () => void }) {
  const navigate = useNavigate();
  const [area, setArea] = useState('Bengaluru');
  const submit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const term = String(new FormData(e.currentTarget).get('q') ?? '').trim();
    const q = [term, area === 'Bengaluru' ? '' : area].filter(Boolean).join(' ');
    navigate(q ? `/browse?q=${encodeURIComponent(q)}` : '/browse');
    onDone?.();
  };
  return (
    <form role="search" onSubmit={submit} className="group/search flex h-12 min-w-0 flex-1 items-center rounded-full border border-brand-hairline bg-brand-canvas pr-1.5 transition duration-300 ease-soft focus-within:border-brand-navy focus-within:bg-brand-surface focus-within:shadow-lg focus-within:ring-4 focus-within:ring-brand-navy/10 hover:border-brand-navy/40 hover:bg-brand-surface hover:shadow-md">
      <SelectMenu label="Location" value={area} onChange={setArea} options={AREAS} heading="Where are you looking?" menuWidth={240}
        className="h-full shrink-0 after:absolute after:inset-y-3 after:right-0 after:w-px after:bg-slate-300" buttonClassName="h-full rounded-l-full pl-4 pr-3 text-sm font-bold text-brand-ink transition-colors hover:text-brand-navy focus-visible:bg-brand-navy-soft" />
      <label htmlFor={`${id}-q`} className="sr-only">Search Domlur</label>
      <span className="relative h-full min-w-0 flex-1">
        {/* The one-space placeholder is what tells CSS the box is empty, so the hint can show. */}
        <input id={`${id}-q`} name="q" type="search" placeholder=" " autoComplete="off" className="peer h-full w-full bg-transparent px-3 text-sm focus-visible:outline-none" />
        <RollingHint hints={HINTS} className="px-3" />
      </span>
      <button aria-label="Search site" className="grid h-9 w-11 shrink-0 place-items-center rounded-full bg-gradient-to-br from-[#c9530f] to-brand-amber-dark text-white shadow-sm transition duration-300 ease-soft hover:w-14 hover:shadow-md active:scale-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">
        <Search size={18} aria-hidden />
      </button>
    </form>
  );
}

const iconItem = 'group/icon flex min-w-10 flex-col items-center gap-0.5 whitespace-nowrap rounded-xl px-1 text-xs font-semibold text-brand-ink transition-colors hover:text-brand-navy aria-[current=page]:text-brand-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy sm:min-w-12';
const iconCircle = 'relative grid h-9 w-9 place-items-center rounded-full transition duration-300 ease-soft group-hover/icon:-translate-y-0.5 group-hover/icon:shadow-md group-active/icon:scale-90';
// Each icon rests on a soft circle of its own colour, which fills in on hover and on its own page.
const ICON_LOOK = {
  amber: 'bg-brand-amber-soft text-brand-amber group-hover/icon:bg-brand-amber group-hover/icon:text-white group-aria-[current=page]/icon:bg-brand-amber group-aria-[current=page]/icon:text-white',
  rose: 'bg-rose-50 text-rose-700 group-hover/icon:bg-rose-600 group-hover/icon:text-white group-aria-[current=page]/icon:bg-rose-600 group-aria-[current=page]/icon:text-white',
  navy: 'bg-brand-navy-soft text-brand-navy group-hover/icon:bg-brand-navy group-hover/icon:text-white group-aria-[current=page]/icon:bg-brand-navy group-aria-[current=page]/icon:text-white',
};

/** A labelled icon link, icon above text (Alerts, Saved, Login). `count` shows a small number on the icon;
 *  `countOf` says what it counts, for screen readers. */
function IconLink({ to, icon: Icon, label, onClick, look, iconClass = '', count = 0, countOf = '' }: { to: string; icon: LucideIcon; label: string; onClick?: () => void; look: keyof typeof ICON_LOOK; iconClass?: string; count?: number; countOf?: string }) {
  const { pathname } = useLocation();
  return (
    <Link to={to} onClick={onClick} aria-current={pathname === to ? 'page' : undefined} aria-description={count ? `${count} ${countOf}` : undefined} className={iconItem}>
      <span className={`${iconCircle} ${ICON_LOOK[look]}`}>
        <Icon size={19} aria-hidden className={iconClass} />
        {/* The key restarts the pop each time the number changes. */}
        {count > 0 && <span key={count} aria-hidden className="absolute -right-0.5 -top-0.5 grid h-[18px] min-w-[18px] animate-pop place-items-center rounded-full bg-brand-amber px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">{count > 99 ? '99+' : count}</span>}
      </span>
      {label}
    </Link>
  );
}

/** Unread alerts on the signed-in account (the Notifications page shares this query, so reading one updates the number). */
function useUnreadAlerts(isAuthenticated: boolean): number {
  const { data } = useQuery({ queryKey: ['notifications'], queryFn: notificationsApi.list, enabled: isAuthenticated });
  return isAuthenticated ? data?.filter((n) => !n.is_read).length ?? 0 : 0;
}

/** How many things the visitor has saved: directory listings on this device plus properties on the account. */
function useSavedCount(isAuthenticated: boolean): number {
  const onDevice = useSyncExternalStore(onSavedChange, () => readSaved().length);
  const { data } = useQuery({ queryKey: ['favorites'], queryFn: favoritesApi.list, enabled: isAuthenticated });
  return (MARKETPLACE_ENABLED ? onDevice : 0) + (isAuthenticated ? data?.length ?? 0 : 0);
}

/** A bottom sheet for phones, rendered at <body> so the sticky header's blur cannot trap its fixed position. */
function Sheet({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  const panel = useRef<HTMLDivElement>(null);
  useEffect(() => {
    panel.current?.querySelector<HTMLElement>('a, button:not([data-close])')?.focus();
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [onClose]);
  return createPortal(
    <div className="lg:hidden">
      <div aria-hidden onClick={onClose} className="fixed inset-0 z-[110] bg-slate-950/40" />
      <div ref={panel} role="dialog" aria-modal="true" aria-label={title}
        className="fixed inset-x-0 bottom-0 z-[120] max-h-[85vh] overflow-y-auto animate-rise rounded-t-3xl bg-brand-surface p-4 pb-24 shadow-2xl">
        <span aria-hidden className="mx-auto mb-3 block h-1.5 w-12 rounded-full bg-brand-hairline" />
        <div className="mb-2 flex items-center justify-between">
          <h2 className="text-xl font-extrabold text-brand-ink">{title}</h2>
          <button type="button" data-close aria-label={`Close ${title.toLowerCase()}`} onClick={onClose} className="rounded-lg p-1.5 hover:bg-brand-canvas"><X size={22} aria-hidden /></button>
        </div>
        {children}
      </div>
    </div>,
    document.body,
  );
}

/** A category's picture on a soft tile, or its icon when there is no picture (decorative: the link text names it). */
function CategoryPicture({ photo, icon: Icon, tint, size }: Pick<Category, 'photo' | 'icon' | 'tint'> & { size: 'lg' | 'sm' }) {
  const box = size === 'lg' ? 'h-16 w-16 rounded-2xl p-2.5' : 'h-11 w-11 rounded-xl p-1';
  return (
    <span aria-hidden className={`grid shrink-0 place-items-center overflow-hidden bg-brand-canvas ring-1 ring-brand-hairline ${box}`}>
      {photo
        ? <img src={photo} alt="" width={64} height={64} loading="lazy" decoding="async" className="h-full w-full object-contain drop-shadow-[0_2px_3px_rgba(15,23,42,0.15)]" />
        : <Icon size={size === 'lg' ? 28 : 22} className={tint} />}
    </span>
  );
}

/** The phone Categories sheet: the header chips as picture tiles, then every other category as a row. */
function CategoryRows({ chips, more, onPick }: { chips: Category[]; more: Category[]; onPick: () => void }) {
  return (
    <>
      <ul className="grid grid-cols-4 gap-x-2 gap-y-3 pb-2 pt-1">
        {chips.map(({ label, to, ...picture }) => (
          <li key={label}>
            <Link to={to} onClick={onPick}
              className="flex min-h-11 flex-col items-center gap-1.5 rounded-xl px-0.5 py-1.5 text-center text-xs font-semibold leading-tight text-brand-ink active:bg-brand-canvas focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-navy">
              <CategoryPicture {...picture} size="lg" /> {label}
            </Link>
          </li>
        ))}
      </ul>
      {more.length > 0 && (
        <>
          <h3 className="mt-3 border-t border-brand-hairline px-2 pt-4 text-xs font-bold uppercase tracking-wider text-brand-muted">More categories</h3>
          <ul className="mt-1 divide-y divide-brand-hairline">
            {more.map(({ label, to, ...picture }) => (
              <li key={label}>
                <Link to={to} onClick={onPick}
                  className="flex min-h-14 items-center gap-3.5 rounded-lg px-2 py-1.5 text-base font-semibold text-brand-ink hover:bg-brand-canvas active:bg-brand-canvas focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-navy">
                  <CategoryPicture {...picture} size="sm" /> <span className="flex-1">{label}</span>
                  <ChevronRight size={18} aria-hidden className="text-brand-muted" />
                </Link>
              </li>
            ))}
          </ul>
        </>
      )}
    </>
  );
}

export function Header() {
  const { user, isAuthenticated, hasRole, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const dashboard = dashboardLinkFor(hasRole);
  const savedCount = useSavedCount(isAuthenticated);
  const unreadAlerts = useUnreadAlerts(isAuthenticated);
  const [sheet, setSheet] = useState<'categories' | 'account' | null>(null);
  const [moreOpen, setMoreOpen] = useState(false);
  // The desktop hover panel under a category chip (see CategoryMegaMenu). Opens after a short pause so a pointer passing
  // over the row does not flash panels, and stays open briefly so the pointer can travel from the chip into the panel.
  const here = location.pathname + location.search;
  const [megaState, setMegaState] = useState<{ label: string; at: string } | null>(null);
  // A panel opened on another page (e.g. before pressing Back) is not shown.
  const mega = megaState && megaState.at === here ? megaState.label : null;
  const setMega = (label: string | null) => setMegaState(label ? { label, at: here } : null);
  // Set by the Down arrow: the panel takes focus as soon as its options are there.
  const [focusMega, setFocusMega] = useState(false);
  const megaTimer = useRef<number | undefined>(undefined);
  const megaPending = useRef<string | null>(null);
  const canHover = () => window.matchMedia('(hover: hover) and (min-width: 1024px)').matches;
  const openMega = (label: string, delay = 120) => {
    window.clearTimeout(megaTimer.current);
    megaPending.current = label;
    megaTimer.current = window.setTimeout(() => { megaPending.current = null; setMoreOpen(false); setFocusMega(false); setMega(label); }, delay);
  };
  const closeMega = (delay = 180) => {
    window.clearTimeout(megaTimer.current);
    megaPending.current = null;
    megaTimer.current = window.setTimeout(() => setMega(null), delay);
  };
  const keepMega = () => { window.clearTimeout(megaTimer.current); megaPending.current = null; };
  // Load the menus' options in the background soon after the page settles, so a hover opens a filled panel instead of
  // placeholders. Desktop only (phones have no hover menus); same query as the panel, so nothing is fetched twice.
  const queryClient = useQueryClient();
  useEffect(() => {
    if (!MARKETPLACE_ENABLED || !window.matchMedia('(hover: hover) and (min-width: 1024px)').matches) return;
    const timer = window.setTimeout(() => {
      for (const slug of new Set(Object.values(MEGA_MENUS).map((m) => m.slug))) {
        void queryClient.prefetchQuery({ queryKey: ['marketplace', 'category', slug], queryFn: () => marketplaceApi.category(slug), staleTime: 5 * 60_000 });
      }
    }, 1500);
    return () => window.clearTimeout(timer);
  }, [queryClient]);
  useEffect(() => () => window.clearTimeout(megaTimer.current), []);
  useEffect(() => {
    if (!mega) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return;
      setMegaState(null);
      document.querySelector<HTMLElement>(`[data-mega-chip="${CSS.escape(mega)}"]`)?.focus();
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [mega]);
  // Listing counts for the More menu; the home page uses the same query, so it is usually loaded already.
  const { data: allCategories } = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories, enabled: MARKETPLACE_ENABLED && moreOpen });
  const categoryCounts = new Map((allCategories ?? []).map((c) => [dir(c.slug), c.listing_count]));
  const moreRef = useRef<HTMLDivElement>(null);

  const closeAll = () => { setSheet(null); setMoreOpen(false); };
  const closeSheet = useCallback(() => setSheet(null), []);

  useEffect(() => {
    if (!moreOpen) return;
    const onDown = (e: PointerEvent) => { if (!moreRef.current?.contains(e.target as Node)) setMoreOpen(false); };
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') setMoreOpen(false); };
    document.addEventListener('pointerdown', onDown);
    document.addEventListener('keydown', onKey);
    return () => { document.removeEventListener('pointerdown', onDown); document.removeEventListener('keydown', onKey); };
  }, [moreOpen]);

  async function handleLogout() {
    await logout();
    closeAll();
    navigate('/');
  }

  const accountMenu = <AccountMenu user={user} dashboard={dashboard} savedCount={savedCount} unreadAlerts={unreadAlerts} onPick={closeAll} onLogout={handleLogout} />;
  // A chip is navy while its menu is open, so it reads as one piece with the panel under it.
  const chipClass = (active: boolean, open = false) =>
    `group/chip inline-flex shrink-0 items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold transition duration-300 ease-soft active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy lg:gap-1.5 lg:px-2.5 xl:gap-2 xl:px-4 ${
      open ? 'border-brand-navy bg-brand-navy text-white shadow-md'
        : active ? 'border-brand-amber bg-brand-amber-soft text-brand-amber-dark shadow-sm'
          : 'border-brand-hairline bg-brand-surface text-brand-ink hover:-translate-y-0.5 hover:border-brand-navy/40 hover:shadow-md'}`;
  const chipIcon = (tint: string, open: boolean) => `transition duration-300 ease-soft group-hover/chip:-rotate-6 group-hover/chip:scale-115 ${open ? 'text-orange-300' : tint}`;
  const tab = 'flex flex-1 flex-col items-center justify-center gap-0.5 py-2 text-xs font-semibold text-brand-charcoal transition-colors aria-[current=page]:text-brand-navy';

  return (
    <>
      {/* The negative offset is the utility bar's height: it scrolls away and only the brand row stays. The category chips
          stick below it on desktop; on phones they scroll away too, which leaves far more room for the page. */}
      <header className="sticky -top-9 z-[100] bg-brand-surface/95 shadow-sm backdrop-blur">
        <TopBar />

        {/* Brand, search and account */}
        <div className="border-b border-brand-hairline">
          <div className="mx-auto flex h-16 max-w-7xl sm:h-20 items-center gap-3 px-4 max-[399px]:gap-2 max-[379px]:px-3 sm:px-6 lg:gap-6 lg:px-8">
            <Link to="/" onClick={closeAll} className="flex shrink-0 items-center rounded-lg transition-transform duration-300 ease-soft hover:scale-[1.03] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-navy"><BrandLogo /></Link>
            {/* min-w-0: the search gives up width first, so wider fallback fonts never push the account links off screen. */}
            <div className="hidden min-w-0 max-w-xl flex-1 lg:flex"><HeaderSearch id="hs-desktop" onDone={closeAll} /></div>
            <nav aria-label="Account" className="ml-auto flex items-center gap-1 sm:gap-2">
              <span className="hidden sm:block"><IconLink to="/notifications" icon={Bell} label="Alerts" look="amber" count={unreadAlerts} countOf="unread" iconClass="origin-top group-hover/icon:animate-ring" onClick={closeAll} /></span>
              <IconLink to="/saved" icon={Heart} label="Saved" look="rose" count={savedCount} countOf="saved" iconClass={`transition duration-300 ease-soft group-hover/icon:scale-110 group-hover/icon:fill-current ${savedCount ? 'fill-current' : ''}`} onClick={closeAll} />
              {isAuthenticated ? (
                <div className="group relative hidden lg:block">
                  <button type="button" className={iconItem}>
                    <span className={`${iconCircle} bg-gradient-to-br from-brand-navy to-brand-navy-dark text-sm font-bold uppercase text-white shadow-sm`} aria-hidden>{user?.name?.trim()[0] ?? <UserRound size={18} />}</span>
                    <span className="max-w-24 truncate">{user?.name?.split(' ')[0] ?? 'Account'}</span>
                  </button>
                  {/* The transparent top padding bridges the gap, so the menu stays open on the way down to it. */}
                  <div className="invisible absolute right-0 top-full z-50 translate-y-2 pt-2 opacity-0 transition duration-200 ease-soft group-hover:visible group-hover:translate-y-0 group-hover:opacity-100 group-focus-within:visible group-focus-within:translate-y-0 group-focus-within:opacity-100">
                    <div className="flex max-h-[calc(100dvh-8rem)] w-72 flex-col overflow-hidden rounded-3xl border border-brand-hairline bg-brand-surface shadow-2xl ring-1 ring-black/5">{accountMenu}</div>
                  </div>
                </div>
              ) : (
                <span className="hidden lg:block"><IconLink to="/login" icon={UserRound} label="Login / Register" look="navy" iconClass="transition-transform duration-300 ease-soft group-hover/icon:scale-110" /></span>
              )}
              <Link to={MARKETPLACE_ENABLED ? '/post' : '/become-pm'} onClick={closeAll}
                className="group/post relative isolate inline-flex items-center gap-1 overflow-hidden whitespace-nowrap rounded-full bg-gradient-to-br from-[#c9530f] to-brand-amber-dark px-3 py-2.5 max-[379px]:px-2 max-[379px]:text-xs sm:ml-1 sm:gap-1.5 sm:px-3.5 text-sm font-bold text-white shadow-md transition duration-300 ease-soft hover:-translate-y-0.5 hover:shadow-lg hover:shadow-brand-amber/30 active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy lg:px-5 lg:py-3">
                <span aria-hidden className="absolute inset-y-0 left-0 -z-10 w-1/2 -translate-x-full skew-x-[-20deg] bg-white/25 transition-transform duration-700 ease-soft group-hover/post:translate-x-[250%]" />
                <Plus size={18} aria-hidden className="transition-transform duration-300 ease-soft group-hover/post:rotate-90" /> <span className="lg:hidden">Post Ad</span><span className="hidden lg:inline">Post Property</span>
              </Link>
            </nav>
          </div>
          <div className="px-4 pb-3 sm:px-6 lg:hidden"><HeaderSearch id="hs-mobile" onDone={closeAll} /></div>
        </div>

      </header>

      {/* Category chips */}
      <nav aria-label="Categories" className="relative z-[99] border-b border-brand-hairline bg-brand-surface lg:sticky lg:top-[81px] lg:shadow-sm" onMouseLeave={() => mega && closeMega()}>
          <div className="mx-auto flex max-w-7xl items-center gap-2.5 overflow-x-auto px-4 py-2.5 [scrollbar-width:none] sm:px-6 lg:flex-wrap lg:justify-center lg:gap-1.5 lg:overflow-visible lg:px-6 xl:gap-2.5 xl:px-8 [&::-webkit-scrollbar]:hidden">
            {CHIPS.map(({ label, to, icon: Icon, tint }) => {
              const active = isActive(location.pathname, location.search, to);
              return (
                <Link key={label} to={to} onClick={() => { setMega(null); closeAll(); }} aria-current={active ? 'page' : undefined}
                  className={chipClass(active, mega === label)}
                  {...(MARKETPLACE_ENABLED && MEGA_MENUS[label] ? {
                    'data-mega-chip': label,
                    'aria-controls': mega === label ? 'category-mega-menu' : undefined,
                    // On movement, not on "enter": a dropdown closing above a resting pointer also counts as entering the chip,
                    // and the panel would then open over the page by itself.
                    onMouseMove: () => {
                      if (mega === label) keepMega();
                      else if (megaPending.current !== label && canHover()) openMega(label, mega ? 0 : 120);
                    },
                    onMouseLeave: () => closeMega(),
                    // Keyboard: Down arrow opens the panel and moves into it.
                    onKeyDown: (e: React.KeyboardEvent) => {
                      if (e.key !== 'ArrowDown' || !canHover()) return;
                      e.preventDefault();
                      keepMega();
                      setMoreOpen(false);
                      setMega(label);
                      setFocusMega(true);
                    },
                  } : {})}>
                  <Icon size={18} aria-hidden className={chipIcon(tint, mega === label)} /> {label}
                </Link>
              );
            })}
            {MORE.length > 0 && (
              <div ref={moreRef} className="relative hidden shrink-0 lg:block">
                <button type="button" aria-expanded={moreOpen} aria-controls="more-categories" onClick={() => { setMega(null); setMoreOpen((o) => !o); }}
                  onMouseEnter={() => mega && closeMega(0)} className={chipClass(false, moreOpen)}>
                  <LayoutGrid size={18} aria-hidden className={chipIcon('text-amber-700', moreOpen)} /> More <ChevronDown size={15} aria-hidden className={`transition-transform duration-200 ${moreOpen ? 'rotate-180' : ''}`} />
                </button>
                {moreOpen && (
                  <div id="more-categories" role="region" aria-label="More categories"
                    className="absolute right-0 top-full z-50 mt-3 flex max-h-[calc(100dvh-12.5rem)] w-[36rem] origin-top-right animate-unfold flex-col overflow-hidden rounded-3xl border border-brand-hairline bg-brand-surface shadow-2xl ring-1 ring-black/5">
                    <ul className="grid min-h-0 grid-cols-2 gap-1.5 overflow-y-auto overscroll-contain p-3">
                      {MORE.map(({ label, to, icon, tint, photo }, i) => {
                        const count = categoryCounts.get(to);
                        const active = isActive(location.pathname, location.search, to);
                        return (
                          <li key={label} className="animate-rise" style={{ animationDelay: `${Math.floor(i / 2) * 35}ms` }}>
                            <Link to={to} onClick={closeAll} aria-current={active ? 'page' : undefined}
                              className="group/more flex items-center gap-3 rounded-2xl border border-transparent p-2 text-sm font-bold text-brand-ink transition duration-300 ease-soft hover:border-brand-navy/15 hover:bg-brand-navy-soft hover:text-brand-navy active:scale-[0.98] aria-[current=page]:border-brand-amber/30 aria-[current=page]:bg-brand-amber-soft aria-[current=page]:text-brand-amber-dark focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-navy">
                              <span className="transition-transform duration-300 ease-soft group-hover/more:-rotate-3 group-hover/more:scale-110"><CategoryPicture photo={photo} icon={icon} tint={tint} size="sm" /></span>
                              <span className="min-w-0 flex-1">
                                {label}
                                {/* Kept out of the link's name, which stays just the category. */}
                                {!!count && <span aria-hidden className="block text-xs font-medium text-brand-charcoal-soft">{count} {count === 1 ? 'listing' : 'listings'}</span>}
                              </span>
                              <ChevronRight size={16} aria-hidden className="shrink-0 -translate-x-2 opacity-0 transition duration-300 ease-soft group-hover/more:translate-x-0 group-hover/more:opacity-100" />
                            </Link>
                          </li>
                        );
                      })}
                    </ul>
                    <Link to="/directory" onClick={closeAll} className="group/all flex shrink-0 items-center justify-center gap-2 bg-gradient-to-r from-brand-navy-dark to-brand-navy py-3.5 text-sm font-bold text-white focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white">
                      <LayoutGrid size={16} aria-hidden className="text-orange-300" /> Explore all categories
                      <ChevronRight size={16} aria-hidden className="transition-transform duration-300 ease-soft group-hover/all:translate-x-1.5" />
                    </Link>
                  </div>
                )}
              </div>
            )}
          </div>
          {mega && MEGA_MENUS[mega] && (() => {
            const chip = CHIPS.find((c) => c.label === mega)!;
            return <CategoryMegaMenu id="category-mega-menu" label={mega} menu={MEGA_MENUS[mega]} icon={chip.icon} tint={chip.tint}
              focusFirst={focusMega} onFocused={() => setFocusMega(false)}
              onPick={() => { setMega(null); closeAll(); }} onMouseEnter={keepMega} onMouseLeave={() => closeMega()} />;
          })()}
      </nav>

      {/* Phone tab bar */}
      <nav aria-label="Primary" className="fixed inset-x-0 bottom-0 z-[100] border-t border-brand-hairline bg-brand-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden">
        <div className="mx-auto flex max-w-lg items-end">
          <Link to="/" onClick={closeAll} aria-current={location.pathname === '/' ? 'page' : undefined} className={tab}><House size={21} aria-hidden /> Home</Link>
          <button type="button" onClick={() => setSheet('categories')} aria-expanded={sheet === 'categories'} className={tab}><LayoutGrid size={21} aria-hidden /> Categories</button>
          <Link to={MARKETPLACE_ENABLED ? '/post' : '/become-pm'} onClick={closeAll} aria-label="Post ad" className={`${tab} -mt-5`}>
            <span className="grid h-12 w-12 place-items-center rounded-full bg-brand-amber text-white shadow-lg ring-4 transition active:scale-90 ring-brand-surface"><Plus size={24} aria-hidden /></span> Post Ad
          </Link>
          <Link to="/messages" onClick={closeAll} aria-current={location.pathname.startsWith('/messages') ? 'page' : undefined} className={tab}><MessageCircle size={21} aria-hidden /> Chats</Link>
          {isAuthenticated
            ? <button type="button" onClick={() => setSheet('account')} aria-expanded={sheet === 'account'} className={tab}><UserRound size={21} aria-hidden /> Profile</button>
            : <Link to="/login" onClick={closeAll} className={tab}><UserRound size={21} aria-hidden /> Login</Link>}
        </div>
      </nav>

      {sheet === 'categories' && (
        <Sheet title="All categories" onClose={closeSheet}>
          <CategoryRows chips={CHIPS} more={MORE} onPick={closeAll} />
          <Link to={MARKETPLACE_ENABLED ? '/directory' : '/browse'} onClick={closeAll} className="mt-2 block rounded-lg py-3 text-center text-sm font-bold text-brand-navy hover:underline">Explore Domlur</Link>
          <Link to="/about" onClick={closeAll} className="block rounded-lg py-3 text-center text-sm font-bold text-brand-navy hover:underline">About Domlur</Link>
        </Sheet>
      )}
      {sheet === 'account' && (
        <Sheet title="My account" onClose={closeSheet}>
          {accountMenu}
        </Sheet>
      )}
    </>
  );
}
