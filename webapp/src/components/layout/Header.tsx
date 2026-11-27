import { useCallback, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import {
  BedDouble, Bell, Briefcase, Building2, Car, ChevronDown, ChevronRight, Dumbbell, Heart, House, LayoutGrid, MapPin,
  MessageCircle, PawPrint, Phone, Plus, Scissors, Search, Shirt, ShoppingCart, Smartphone, Sofa, Sprout, Stethoscope,
  Store, UserRound, Utensils, Wrench, X, type LucideIcon,
} from 'lucide-react';
import { useAuth } from '@/auth/AuthContext';
import { BrandLogo } from '@/components/BrandLogo';
import { ROLES } from '@/types/models';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { SelectMenu } from '@/components/ui/SelectMenu';
import { CategoryMegaMenu } from '@/components/layout/CategoryMegaMenu';
import { MEGA_MENUS } from '@/lib/megaMenus';
import { useQueryClient } from '@tanstack/react-query';
import { marketplaceApi } from '@/api/marketplace';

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
const AREAS = ['Bengaluru', 'Domlur', 'Indiranagar'];
const HELP_PHONE = '+91 73862 58844';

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
    <form role="search" onSubmit={submit} className="flex h-12 min-w-0 flex-1 items-center rounded-2xl border border-brand-hairline bg-brand-surface pr-1.5 shadow-sm focus-within:border-brand-navy">
      <SelectMenu label="Location" value={area} onChange={setArea} options={AREAS.map((a) => ({ value: a, label: a }))} menuWidth={180}
        className="h-full shrink-0 border-r border-brand-hairline" buttonClassName="h-full rounded-l-2xl pl-4 pr-2.5 text-sm font-bold text-brand-ink hover:bg-brand-canvas focus-visible:bg-brand-navy-soft" />
      <label htmlFor={`${id}-q`} className="sr-only">Search Domlur</label>
      <input id={`${id}-q`} name="q" type="search" placeholder="Search flats, PG, hostels…"
        className="h-full min-w-0 flex-1 bg-transparent px-3 text-sm placeholder:text-brand-muted focus-visible:outline-none" />
      <button aria-label="Search site" className="grid h-9 w-11 shrink-0 place-items-center rounded-xl bg-brand-amber text-white hover:bg-brand-amber-dark">
        <Search size={19} aria-hidden />
      </button>
    </form>
  );
}

/** A labelled icon link, icon above text (Alerts, Saved, Login). */
function IconLink({ to, icon: Icon, label, onClick, accent = false }: { to: string; icon: LucideIcon; label: string; onClick?: () => void; accent?: boolean }) {
  return (
    <Link to={to} onClick={onClick} className="flex min-w-10 flex-col items-center gap-0.5 whitespace-nowrap rounded-lg px-1.5 py-1 text-xs font-semibold text-brand-ink hover:bg-brand-canvas sm:min-w-12">
      <Icon size={21} aria-hidden className={accent ? 'text-brand-amber' : ''} /> {label}
    </Link>
  );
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
        className="fixed inset-x-0 bottom-0 z-[120] max-h-[85vh] overflow-y-auto rounded-t-3xl bg-brand-surface p-4 pb-24 shadow-2xl">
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
  const canHover = () => window.matchMedia('(hover: hover) and (min-width: 1024px)').matches;
  const openMega = (label: string, delay = 120) => {
    window.clearTimeout(megaTimer.current);
    megaTimer.current = window.setTimeout(() => { setMoreOpen(false); setFocusMega(false); setMega(label); }, delay);
  };
  const closeMega = (delay = 180) => {
    window.clearTimeout(megaTimer.current);
    megaTimer.current = window.setTimeout(() => setMega(null), delay);
  };
  const keepMega = () => window.clearTimeout(megaTimer.current);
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

  const accountLinks: MenuLink[] = [
    { label: 'Saved', to: '/saved' },
    { label: 'Interested', to: '/interested' },
    { label: 'Applications', to: '/applications' },
    { label: 'Messages', to: '/messages' },
    { label: 'Notifications', to: '/notifications' },
    ...(dashboard ? [dashboard] : []),
    ...(MARKETPLACE_ENABLED ? [{ label: 'Contact pass', to: '/pass' }, { label: 'My business', to: '/vendor' }] : []),
    { label: 'My Profile', to: '/profile' },
  ];
  const chipClass = (active: boolean) =>
    `inline-flex shrink-0 items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold transition lg:gap-1.5 lg:px-2.5 xl:gap-2 xl:px-4 ${active ? 'border-brand-amber bg-brand-amber-soft text-brand-amber-dark' : 'border-brand-hairline bg-brand-surface text-brand-ink hover:border-brand-navy/40 hover:shadow-sm'}`;
  const tab = 'flex flex-1 flex-col items-center justify-center gap-0.5 py-2 text-xs font-semibold text-brand-charcoal aria-[current=page]:text-brand-navy';

  return (
    <>
      <header className="sticky top-0 z-[100] bg-brand-surface/95 shadow-sm backdrop-blur">
        {/* Utility bar */}
        <div className="bg-brand-navy-dark text-white">
          <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-2 text-xs font-medium sm:px-6 sm:text-sm lg:px-8">
            <span className="inline-flex items-center gap-1.5"><MapPin size={15} aria-hidden /> Bengaluru, Karnataka</span>
            <div className="flex items-center gap-4">
              <a href={`tel:${HELP_PHONE.replace(/\s/g, '')}`} className="inline-flex items-center gap-1.5 hover:underline">
                <Phone size={14} aria-hidden /> Need Help?<span className="hidden sm:inline"> Call {HELP_PHONE}</span>
              </a>
              <Link to="/become-pm" className="hidden border-l border-white/30 pl-4 hover:underline md:inline">List Your Property</Link>
            </div>
          </div>
        </div>

        {/* Brand, search and account */}
        <div className="border-b border-brand-hairline">
          <div className="mx-auto flex min-h-[4.5rem] max-w-7xl items-center gap-3 px-4 max-[399px]:gap-2 max-[379px]:px-3 sm:px-6 lg:gap-6 lg:px-8">
            <Link to="/" onClick={closeAll} className="flex shrink-0 items-center py-2"><BrandLogo /></Link>
            {/* min-w-0: the search gives up width first, so wider fallback fonts never push the account links off screen. */}
            <div className="hidden min-w-0 max-w-xl flex-1 lg:flex"><HeaderSearch id="hs-desktop" onDone={closeAll} /></div>
            <nav aria-label="Account" className="ml-auto flex items-center gap-1 sm:gap-2">
              <span className="hidden sm:block"><IconLink to="/notifications" icon={Bell} label="Alerts" accent onClick={closeAll} /></span>
              <IconLink to="/saved" icon={Heart} label="Saved" onClick={closeAll} />
              {isAuthenticated ? (
                <div className="group relative hidden lg:block">
                  <button type="button" className="flex min-w-12 flex-col items-center gap-0.5 rounded-lg px-1.5 py-1 text-xs font-semibold text-brand-ink hover:bg-brand-canvas">
                    <UserRound size={21} aria-hidden /> <span className="max-w-24 truncate">{user?.name?.split(' ')[0] ?? 'Account'}</span>
                  </button>
                  <div className="invisible absolute right-0 top-full z-50 min-w-52 rounded-xl border border-brand-hairline bg-brand-surface py-2 opacity-0 shadow-xl transition group-hover:visible group-hover:opacity-100 group-focus-within:visible group-focus-within:opacity-100">
                    {accountLinks.map((l) => <Link key={l.label} to={l.to} className="block px-4 py-2 text-sm font-medium text-brand-charcoal hover:bg-brand-navy-soft hover:text-brand-navy">{l.label}</Link>)}
                    <button onClick={handleLogout} className="mt-1 block w-full border-t border-brand-hairline px-4 py-2 text-left text-sm font-medium text-brand-danger hover:bg-brand-canvas">Log out</button>
                  </div>
                </div>
              ) : (
                <span className="hidden lg:block"><IconLink to="/login" icon={UserRound} label="Login / Register" /></span>
              )}
              <Link to={MARKETPLACE_ENABLED ? '/post' : '/become-pm'} onClick={closeAll}
                className="inline-flex items-center gap-1 whitespace-nowrap rounded-2xl bg-brand-amber px-3 py-2.5 max-[379px]:px-2 max-[379px]:text-xs sm:ml-1 sm:gap-1.5 sm:px-3.5 text-sm font-bold text-white shadow-md hover:bg-brand-amber-dark lg:px-5 lg:py-3">
                <Plus size={18} aria-hidden /> <span className="lg:hidden">Post Ad</span><span className="hidden lg:inline">Post Property</span>
              </Link>
            </nav>
          </div>
          <div className="px-4 pb-3 sm:px-6 lg:hidden"><HeaderSearch id="hs-mobile" onDone={closeAll} /></div>
        </div>

        {/* Category chips */}
        <nav aria-label="Categories" className="relative border-b border-brand-hairline bg-brand-surface" onMouseLeave={() => mega && closeMega()}>
          <div className="mx-auto flex max-w-7xl items-center gap-2.5 overflow-x-auto px-4 py-2.5 [scrollbar-width:none] sm:px-6 lg:flex-wrap lg:justify-center lg:gap-1.5 lg:overflow-visible lg:px-6 xl:gap-2.5 xl:px-8 [&::-webkit-scrollbar]:hidden">
            {CHIPS.map(({ label, to, icon: Icon, tint }) => {
              const active = isActive(location.pathname, location.search, to);
              return (
                <Link key={label} to={to} onClick={() => { setMega(null); closeAll(); }} aria-current={active ? 'page' : undefined}
                  className={`${chipClass(active)} ${mega === label ? 'border-brand-navy/40 shadow-sm' : ''}`}
                  {...(MARKETPLACE_ENABLED && MEGA_MENUS[label] ? {
                    'data-mega-chip': label,
                    'aria-controls': mega === label ? 'category-mega-menu' : undefined,
                    onMouseEnter: () => { if (canHover()) openMega(label, mega ? 0 : 120); },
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
                  <Icon size={18} aria-hidden className={tint} /> {label}
                </Link>
              );
            })}
            {MORE.length > 0 && (
              <div ref={moreRef} className="relative hidden shrink-0 lg:block">
                <button type="button" aria-expanded={moreOpen} aria-controls="more-categories" onClick={() => { setMega(null); setMoreOpen((o) => !o); }}
                  onMouseEnter={() => mega && closeMega(0)} className={chipClass(false)}>
                  <LayoutGrid size={18} aria-hidden className="text-amber-700" /> More <ChevronDown size={15} aria-hidden className={moreOpen ? 'rotate-180' : ''} />
                </button>
                {moreOpen && (
                  <div id="more-categories" role="region" aria-label="More categories"
                    className="absolute right-0 top-full z-50 mt-2 grid w-[30rem] grid-cols-2 gap-x-3 rounded-2xl border border-brand-hairline bg-brand-surface p-3 shadow-2xl">
                    {MORE.map(({ label, to, icon: Icon, tint }) => (
                      <Link key={label} to={to} onClick={closeAll} className="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold text-brand-ink hover:bg-brand-canvas">
                        <Icon size={20} aria-hidden className={tint} /> {label}
                      </Link>
                    ))}
                    <Link to="/directory" onClick={closeAll} className="col-span-2 mt-1 flex items-center justify-center gap-1 rounded-lg border-t border-brand-hairline pt-3 text-sm font-bold text-brand-navy hover:underline">
                      Explore all categories <ChevronRight size={16} aria-hidden />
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
      </header>

      {/* Phone tab bar */}
      <nav aria-label="Primary" className="fixed inset-x-0 bottom-0 z-[100] border-t border-brand-hairline bg-brand-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden">
        <div className="mx-auto flex max-w-lg items-end">
          <Link to="/" onClick={closeAll} aria-current={location.pathname === '/' ? 'page' : undefined} className={tab}><House size={21} aria-hidden /> Home</Link>
          <button type="button" onClick={() => setSheet('categories')} aria-expanded={sheet === 'categories'} className={tab}><LayoutGrid size={21} aria-hidden /> Categories</button>
          <Link to={MARKETPLACE_ENABLED ? '/post' : '/become-pm'} onClick={closeAll} aria-label="Post ad" className={`${tab} -mt-5`}>
            <span className="grid h-12 w-12 place-items-center rounded-full bg-brand-amber text-white shadow-lg ring-4 ring-brand-surface"><Plus size={24} aria-hidden /></span> Post Ad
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
        </Sheet>
      )}
      {sheet === 'account' && (
        <Sheet title="My account" onClose={closeSheet}>
          <ul className="divide-y divide-brand-hairline">
            {accountLinks.map((l) => <li key={l.label}><Link to={l.to} onClick={closeAll} className="block px-2 py-3 text-base font-semibold text-brand-ink">{l.label}</Link></li>)}
          </ul>
          <button onClick={handleLogout} className="mt-3 w-full rounded-xl border border-brand-hairline py-3 text-base font-semibold text-brand-danger">Log out</button>
        </Sheet>
      )}
    </>
  );
}
