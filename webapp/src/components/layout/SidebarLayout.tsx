import { useState } from 'react';
import { NavLink, Outlet, useLocation } from 'react-router-dom';
import { ChevronDown, type LucideIcon } from 'lucide-react';

export type SidebarItem = { to: string; label: string; icon: LucideIcon; end?: boolean };

/** Page title + vertical left menu + content. Shared by the Admin and Property Manager areas. */
export function SidebarLayout({ title, items }: { title: string; items: SidebarItem[] }) {
  const [open, setOpen] = useState(false);
  const { pathname } = useLocation();
  const current =
    items.find((i) => (i.end ? pathname === i.to : pathname === i.to || pathname.startsWith(i.to + '/'))) ?? items[0];

  return (
    <div className="mx-auto max-w-7xl px-4 py-6">
      <h1 className="mb-5 text-2xl font-extrabold text-brand-ink">{title}</h1>
      <div className="flex flex-col gap-6 md:flex-row md:items-start">
        <nav className="shrink-0 rounded-xl border border-brand-hairline bg-brand-surface p-2 md:sticky md:top-32 md:w-60">
          {/* Phones: collapse the vertical menu behind a button so content isn't pushed off-screen */}
          <button
            type="button"
            onClick={() => setOpen((o) => !o)}
            aria-expanded={open}
            className="flex w-full items-center justify-between rounded-lg px-3 py-2.5 text-sm font-bold text-brand-navy md:hidden"
          >
            <span className="flex items-center gap-3">
              <current.icon className="h-4 w-4" />
              {current.label}
            </span>
            <ChevronDown className={`h-4 w-4 transition-transform ${open ? 'rotate-180' : ''}`} />
          </button>
          <ul className={`flex-col gap-1 ${open ? 'mt-1 flex' : 'hidden'} md:mt-0 md:flex`}>
            {items.map(({ to, label, icon: Icon, end }) => (
              <li key={to}>
                <NavLink
                  to={to}
                  end={end}
                  onClick={() => setOpen(false)}
                  className={({ isActive }) =>
                    `flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold transition-colors ${
                      isActive
                        ? 'bg-brand-navy text-white'
                        : 'text-brand-charcoal hover:bg-brand-navy-soft hover:text-brand-navy'
                    }`
                  }
                >
                  <Icon className="h-4 w-4 shrink-0" />
                  {label}
                </NavLink>
              </li>
            ))}
          </ul>
        </nav>

        <div className="min-w-0 flex-1">
          <Outlet />
        </div>
      </div>
    </div>
  );
}
