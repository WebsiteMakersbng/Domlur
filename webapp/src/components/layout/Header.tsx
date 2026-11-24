import { useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { ChevronDown, MapPin, Menu, Plus, X } from 'lucide-react';
import { useAuth } from '@/auth/AuthContext';
import { BrandLogo } from '@/components/BrandLogo';
import { ROLES } from '@/types/models';
import { MARKETPLACE_ENABLED } from '@/lib/flags';

type MenuLink = { label: string; to: string };
type MenuGroup = { label: string; items: MenuLink[] };

// Same menu structure as the Domlur.com design: Home, Listings ▾, Real Estate ▾,
// Local Updates, Community ▾.
const LISTINGS: MenuGroup = {
  label: 'Listings',
  items: [
    { label: 'All Listings', to: '/browse' },
    { label: 'Flats', to: '/browse?q=flat' },
    // With the marketplace on, PG / Rentals is a directory category; otherwise it stays the property search. Desktop and
    // mobile menus both render this group, so one definition keeps them in step.
    { label: 'PG / Rentals', to: MARKETPLACE_ENABLED ? '/directory/pg-rentals' : '/browse?q=pg' },
    { label: 'Rooms & Flatmates', to: '/browse?q=flatmate' },
  ],
};

const REAL_ESTATE: MenuGroup = {
  label: 'Real Estate',
  items: [
    { label: 'Flats for Rent', to: '/browse?q=flat' },
    { label: 'PGs & Rooms', to: '/browse?q=pg' },
    { label: 'Post Your Property', to: '/become-pm' },
  ],
};

const COMMUNITY: MenuGroup = {
  label: 'Community',
  items: [
    { label: 'Buy / Sell', to: '/become-pm' },
    { label: 'Jobs in Domlur', to: '/browse' },
    { label: 'Events', to: '/browse' },
    { label: 'Offers & Deals', to: '/browse' },
    { label: 'Domlur Forum', to: '/messages' },
  ],
};

// A technician is never authenticated through this consumer session at all
// anymore — its own separate login/table/context (see TechAuthContext) — so
// there's no technician branch here; hasRole(ROLES.TECHNICIAN) can never be true.
function dashboardLinkFor(hasRole: (...r: string[]) => boolean): MenuLink | null {
  if (hasRole(ROLES.SUPER_ADMIN, ROLES.MODERATOR)) return { to: '/admin/pm-applications', label: 'Admin' };
  if (MARKETPLACE_ENABLED && hasRole(ROLES.SUPPORT, ROLES.BILLING)) return { to: '/admin', label: 'Staff area' };
  if (hasRole(ROLES.PROPERTY_MANAGER)) return { to: '/pm', label: 'PM Dashboard' };
  if (hasRole(ROLES.TENANT)) return { to: '/tenant', label: 'My Tenancy' };
  return null;
}

const topLink = ({ isActive }: { isActive: boolean }) =>
  `inline-flex items-center gap-1 whitespace-nowrap border-b-2 py-5 text-sm font-semibold transition-colors ${
    isActive ? 'border-brand-amber text-brand-amber' : 'border-transparent text-brand-charcoal hover:text-brand-navy'
  }`;

function Dropdown({ group }: { group: MenuGroup }) {
  return (
    <div className="group relative">
      <button
        type="button"
        className="inline-flex items-center gap-1 whitespace-nowrap border-b-2 border-transparent py-5 text-sm font-semibold text-brand-charcoal transition-colors hover:text-brand-navy group-focus-within:text-brand-navy"
      >
        {group.label}
        <ChevronDown className="h-3.5 w-3.5 transition-transform group-hover:rotate-180 group-focus-within:rotate-180" />
      </button>
      <div className="invisible absolute left-0 top-full z-50 min-w-52 translate-y-1 rounded-b-xl border border-brand-hairline bg-brand-surface py-2 opacity-0 shadow-xl transition group-hover:visible group-hover:translate-y-0 group-hover:opacity-100 group-focus-within:visible group-focus-within:translate-y-0 group-focus-within:opacity-100">
        {group.items.map((item) => (
          <Link
            key={item.label}
            to={item.to}
            className="block px-4 py-2 text-sm font-medium text-brand-charcoal hover:bg-brand-navy-soft hover:text-brand-navy"
          >
            {item.label}
          </Link>
        ))}
      </div>
    </div>
  );
}

export function Header() {
  const { user, isAuthenticated, hasRole, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const dashboard = dashboardLinkFor(hasRole);
  const [mobileOpen, setMobileOpen] = useState(false);

  const closeMenu = () => setMobileOpen(false);

  async function handleLogout() {
    await logout();
    closeMenu();
    navigate('/');
  }

  // "Local Updates" is a section on the homepage, so jump to it (from any page).
  function goToLocalUpdates(e: React.MouseEvent) {
    e.preventDefault();
    closeMenu();
    const scroll = () => document.getElementById('local-updates')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (location.pathname === '/') scroll();
    else {
      navigate('/');
      setTimeout(scroll, 400);
    }
  }

  const accountLinks: MenuLink[] = [
    { label: 'Saved', to: '/saved' },
    { label: 'Interested', to: '/interested' },
    { label: 'Applications', to: '/applications' },
    { label: 'Messages', to: '/messages' },
    ...(dashboard ? [dashboard] : []),
    ...(MARKETPLACE_ENABLED ? [{ label: 'Contact pass', to: '/pass' }, { label: 'My business', to: '/vendor' }] : []),
    { label: 'My Profile', to: '/profile' },
  ];

  return (
    <header className="sticky top-0 z-[100] bg-brand-surface/95 shadow-sm backdrop-blur">
      {/* Top utility bar */}
      <div className="bg-brand-navy text-white">
        <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-1.5 text-xs font-medium">
          <span className="inline-flex items-center gap-1.5">
            <MapPin className="h-3.5 w-3.5 text-brand-amber" />
            Domlur, Bengaluru
            <ChevronDown className="h-3 w-3" />
          </span>
          <div className="flex items-center gap-3 sm:gap-4">
            <Link to={MARKETPLACE_ENABLED ? '/vendor' : '/become-pm'} className="hidden hover:text-brand-amber sm:inline">List Your Business</Link>
            <span className="hidden text-white/30 sm:inline">|</span>
            <a href="mailto:hello@domlur.com" className="hidden hover:text-brand-amber sm:inline">Advertise With Us</a>
            <span className="hidden text-white/30 sm:inline">|</span>
            {isAuthenticated ? (
              <button onClick={handleLogout} className="hover:text-brand-amber">Log out</button>
            ) : (
              <Link to="/login" className="inline-flex items-center gap-1 hover:text-brand-amber">
                Login / Sign Up
              </Link>
            )}
          </div>
        </div>
      </div>

      {/* Main bar */}
      <div className="border-b border-brand-hairline">
        <div className="mx-auto flex min-h-[4.25rem] max-w-6xl items-center justify-between gap-3 px-4">
          <Link to="/" className="flex shrink-0 items-center gap-2 py-2" onClick={closeMenu}>
            <BrandLogo />
          </Link>

          {/* Desktop nav */}
          <nav aria-label="Primary" className="hidden items-center gap-7 lg:flex">
            <NavLink to="/" end className={topLink}>Home</NavLink>
            <Dropdown group={LISTINGS} />
            <Dropdown group={REAL_ESTATE} />
            <a
              href="/#local-updates"
              onClick={goToLocalUpdates}
              className="inline-flex items-center whitespace-nowrap border-b-2 border-transparent py-5 text-sm font-semibold text-brand-charcoal hover:text-brand-navy"
            >
              Local Updates
            </a>
            <Dropdown group={COMMUNITY} />
          </nav>

          <div className="flex items-center gap-2 sm:gap-3">
            {isAuthenticated && (
              <div className="group relative hidden lg:block">
                <button
                  type="button"
                  className="inline-flex items-center gap-1 text-sm font-semibold text-brand-ink hover:text-brand-navy"
                >
                  <span className="max-w-28 truncate">{user?.name}</span>
                  <ChevronDown className="h-3.5 w-3.5" />
                </button>
                <div className="invisible absolute right-0 top-full z-50 min-w-48 rounded-xl border border-brand-hairline bg-brand-surface py-2 opacity-0 shadow-xl transition group-hover:visible group-hover:opacity-100 group-focus-within:visible group-focus-within:opacity-100">
                  {accountLinks.map((l) => (
                    <Link key={l.label} to={l.to} className="block px-4 py-2 text-sm font-medium text-brand-charcoal hover:bg-brand-navy-soft hover:text-brand-navy">
                      {l.label}
                    </Link>
                  ))}
                  <button onClick={handleLogout} className="mt-1 block w-full border-t border-brand-hairline px-4 py-2 text-left text-sm font-medium text-brand-danger hover:bg-brand-canvas">
                    Log out
                  </button>
                </div>
              </div>
            )}

            <Link
              to="/become-pm"
              aria-label="Add listing"
              className="inline-flex items-center gap-1.5 rounded-lg bg-brand-navy px-3 py-2 text-xs font-bold text-white hover:bg-brand-navy-dark sm:px-4 sm:text-sm"
            >
              <Plus className="h-4 w-4" />
              <span className="hidden sm:inline">Add Listing</span>
            </Link>

            <button
              className="p-2 text-brand-charcoal lg:hidden"
              onClick={() => setMobileOpen((o) => !o)}
              aria-label="Toggle menu"
            >
              {mobileOpen ? <X className="h-6 w-6" /> : <Menu className="h-6 w-6" />}
            </button>
          </div>
        </div>
      </div>

      {/* Mobile menu */}
      {mobileOpen && (
        <div className="absolute left-0 right-0 top-full max-h-[calc(100vh-4rem)] overflow-y-auto border-b border-brand-hairline bg-brand-surface p-4 shadow-xl lg:hidden">
          <nav aria-label="Primary" className="flex flex-col gap-1">
            <NavLink to="/" end onClick={closeMenu} className="rounded-lg px-4 py-3 text-base font-semibold text-brand-charcoal hover:bg-brand-canvas">
              Home
            </NavLink>
            {[LISTINGS, REAL_ESTATE].map((g) => (
              <div key={g.label}>
                <p className="px-4 pt-3 text-xs font-bold uppercase tracking-wide text-brand-muted">{g.label}</p>
                {g.items.map((i) => (
                  <Link key={i.label} to={i.to} onClick={closeMenu} className="block rounded-lg px-4 py-2.5 text-base font-medium text-brand-charcoal hover:bg-brand-canvas">
                    {i.label}
                  </Link>
                ))}
              </div>
            ))}
            <a href="/#local-updates" onClick={goToLocalUpdates} className="rounded-lg px-4 py-3 text-base font-semibold text-brand-charcoal hover:bg-brand-canvas">
              Local Updates
            </a>
            <div>
              <p className="px-4 pt-3 text-xs font-bold uppercase tracking-wide text-brand-muted">{COMMUNITY.label}</p>
              {COMMUNITY.items.map((i) => (
                <Link key={i.label} to={i.to} onClick={closeMenu} className="block rounded-lg px-4 py-2.5 text-base font-medium text-brand-charcoal hover:bg-brand-canvas">
                  {i.label}
                </Link>
              ))}
            </div>
            {isAuthenticated && (
              <div className="mt-2 border-t border-brand-hairline pt-2">
                <p className="px-4 pt-2 text-xs font-bold uppercase tracking-wide text-brand-muted">My account</p>
                {accountLinks.map((l) => (
                  <Link key={l.label} to={l.to} onClick={closeMenu} className="block rounded-lg px-4 py-2.5 text-base font-medium text-brand-charcoal hover:bg-brand-canvas">
                    {l.label}
                  </Link>
                ))}
              </div>
            )}
          </nav>

          <div className="mt-4 border-t border-brand-hairline pt-4">
            {isAuthenticated ? (
              <button onClick={handleLogout} className="w-full rounded-lg border border-brand-hairline px-4 py-3 text-base font-semibold text-brand-charcoal hover:bg-brand-canvas">
                Log out
              </button>
            ) : (
              <Link to="/login" onClick={closeMenu} className="block w-full rounded-lg bg-brand-amber px-4 py-3 text-center text-base font-bold text-white hover:bg-brand-amber-dark">
                Login / Sign Up
              </Link>
            )}
          </div>
        </div>
      )}
    </header>
  );
}
