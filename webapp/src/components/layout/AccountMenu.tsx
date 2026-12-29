import { Link, useLocation } from 'react-router-dom';
import { Bell, ChevronRight, FileText, Heart, LayoutDashboard, LogOut, MessageCircle, Store, Ticket, ThumbsUp, UserRound, type LucideIcon } from 'lucide-react';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import type { User } from '@/types/models';

type Item = { label: string; to: string; icon: LucideIcon; look: string; count?: number; countOf?: string };

const focusRing = 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-navy';

/** The signed-in visitor's links: in the header's dropdown on desktop, in the "My account" sheet on phones. */
export function AccountMenu({ user, dashboard, savedCount, unreadAlerts, onPick, onLogout }: {
  user: User | null;
  dashboard: { label: string; to: string } | null;
  savedCount: number;
  unreadAlerts: number;
  onPick: () => void;
  onLogout: () => void;
}) {
  const { pathname } = useLocation();
  const groups: { title: string; items: Item[] }[] = [
    {
      title: 'Activity',
      items: [
        { label: 'Saved', to: '/saved', icon: Heart, look: 'bg-rose-50 text-rose-700', count: savedCount, countOf: 'saved' },
        { label: 'Interested', to: '/interested', icon: ThumbsUp, look: 'bg-violet-50 text-violet-700' },
        { label: 'Applications', to: '/applications', icon: FileText, look: 'bg-sky-50 text-sky-700' },
        { label: 'Messages', to: '/messages', icon: MessageCircle, look: 'bg-emerald-50 text-emerald-700' },
        { label: 'Notifications', to: '/notifications', icon: Bell, look: 'bg-brand-amber-soft text-brand-amber', count: unreadAlerts, countOf: 'unread' },
      ],
    },
    {
      title: 'Account',
      items: [
        ...(dashboard ? [{ ...dashboard, icon: LayoutDashboard, look: 'bg-indigo-50 text-indigo-700' }] : []),
        ...(MARKETPLACE_ENABLED ? [
          { label: 'Contact pass', to: '/pass', icon: Ticket, look: 'bg-amber-50 text-amber-700' },
          { label: 'My business', to: '/vendor', icon: Store, look: 'bg-teal-50 text-teal-700' },
        ] : []),
        { label: 'My Profile', to: '/profile', icon: UserRound, look: 'bg-brand-navy-soft text-brand-navy' },
      ],
    },
  ];

  return (
    <div className="flex min-h-0 flex-col">
      <div className="relative isolate flex shrink-0 items-center gap-3 overflow-hidden bg-gradient-to-br from-brand-navy to-brand-navy-dark p-4 text-white max-lg:rounded-2xl">
        <span aria-hidden className="absolute -right-6 -top-10 -z-10 h-28 w-28 rounded-full bg-white/5" />
        <span aria-hidden className="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-white text-lg font-extrabold uppercase text-brand-navy ring-4 ring-white/20">{user?.name?.trim()[0] ?? <UserRound size={20} />}</span>
        <span className="min-w-0">
          <span className="block truncate font-bold leading-tight">{user?.name ?? 'Your account'}</span>
          {(user?.email ?? user?.phone) && <span className="mt-0.5 block truncate text-xs text-white/85">{user?.email ?? user?.phone}</span>}
        </span>
      </div>
      <div className="min-h-0 overflow-y-auto overscroll-contain py-2 [scrollbar-width:thin] lg:px-2">
        {groups.map(({ title, items }, i) => (
          <div key={title} className={i ? 'mt-1.5 border-t border-brand-hairline pt-1.5' : ''}>
            <p className="px-2 py-1 text-xs font-bold text-brand-charcoal-soft">{title}</p>
            <ul>
              {items.map(({ label, to, icon: Icon, look, count, countOf }) => (
                <li key={label}>
                  <Link to={to} onClick={onPick} aria-current={pathname === to ? 'page' : undefined} aria-description={count ? `${count} ${countOf}` : undefined}
                    className={`group/item flex items-center gap-3 rounded-xl px-2 py-1.5 text-sm font-semibold text-brand-ink transition duration-200 ease-soft hover:bg-brand-navy-soft hover:text-brand-navy active:scale-[0.98] aria-[current=page]:bg-brand-navy-soft aria-[current=page]:text-brand-navy max-lg:py-2 max-lg:text-base ${focusRing}`}>
                    <span aria-hidden className={`grid h-8 w-8 shrink-0 place-items-center rounded-lg transition-transform duration-300 ease-soft group-hover/item:-rotate-6 group-hover/item:scale-110 ${look}`}><Icon size={16} /></span>
                    <span className="flex-1">{label}</span>
                    {!!count && <span aria-hidden className="grid h-5 min-w-5 place-items-center rounded-full bg-brand-amber px-1.5 text-[11px] font-bold leading-none text-white">{count > 99 ? '99+' : count}</span>}
                    <ChevronRight size={15} aria-hidden className="shrink-0 text-brand-muted transition duration-300 ease-soft group-hover/item:text-brand-navy lg:-translate-x-2 lg:opacity-0 lg:group-hover/item:translate-x-0 lg:group-hover/item:opacity-100" />
                  </Link>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </div>
      <div className="shrink-0 border-t border-brand-hairline p-2 max-lg:px-0">
        <button type="button" onClick={onLogout}
          className={`group/out flex w-full items-center justify-center gap-2 rounded-xl py-2.5 text-sm font-bold text-red-700 transition duration-200 ease-soft hover:bg-red-50 active:scale-[0.98] max-lg:border max-lg:border-red-200 max-lg:py-3 max-lg:text-base ${focusRing}`}>
          <LogOut size={16} aria-hidden className="transition-transform duration-300 ease-soft group-hover/out:translate-x-1" /> Log out
        </button>
      </div>
    </div>
  );
}
