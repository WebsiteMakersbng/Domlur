import { createElement, useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ArrowRight, type LucideIcon } from 'lucide-react';
import { marketplaceApi } from '@/api/marketplace';
import { INTENT_LABEL, OPTION_ICON, OPTION_ICON_IN, optionPhoto, type MegaMenu } from '@/lib/megaMenus';

/**
 * Column count for a row of type cards, chosen so no row is ever left short of a card.
 * 1-2: two wide cards. 3: three. 4: four. 6: three (two full rows). 5, 7, 8+: four.
 */
function gridFor(count: number): string {
  if (count <= 2) return 'grid-cols-2';
  if (count === 3) return 'grid-cols-2 lg:grid-cols-3';
  if (count === 6) return 'grid-cols-2 lg:grid-cols-3';
  return 'grid-cols-2 lg:grid-cols-4';
}

/**
 * The hover panel under a header category chip (desktop only): the category's types as cards linking to the already
 * filtered results, Rent / Buy / Lease shortcuts, a "See all" link and a promo card.
 */
export function CategoryMegaMenu({ id, label, menu, icon, tint, focusFirst, onFocused, onPick, onMouseEnter, onMouseLeave }: {
  id: string;
  label: string;
  menu: MegaMenu;
  icon: LucideIcon;
  tint: string;
  focusFirst: boolean;
  onFocused: () => void;
  onPick: () => void;
  onMouseEnter: () => void;
  onMouseLeave: () => void;
}) {
  const detail = useQuery({ queryKey: ['marketplace', 'category', menu.slug], queryFn: () => marketplaceApi.category(menu.slug), staleTime: 5 * 60_000 });
  const filters = detail.data?.filters ?? [];
  const typeField = filters.find((f) => f.step === 'type' && f.type === 'select');
  const intentField = menu.noIntent ? undefined : filters.find((f) => f.step === 'intent' && f.type === 'select');
  const values = (typeField?.options ?? []).filter((v) => !menu.only || menu.only.includes(v));
  const ordered = menu.only ? menu.only.filter((v) => values.includes(v)) : values;
  const href = (type: string, intent?: string) => {
    const q = new URLSearchParams({ [`a.${typeField!.key}`]: type, ...(intent && intentField ? { [`a.${intentField.key}`]: intent } : {}) });
    return `/directory/${menu.slug}?${q}`;
  };
  const Promo = menu.promo.icon;
  const panel = useRef<HTMLDivElement>(null);
  // Opened from the keyboard: wait for the options, otherwise focus lands on a link further down the loading panel.
  useEffect(() => {
    if (!focusFirst || detail.isLoading) return;
    // Someone who has already moved elsewhere while it loaded is left where they are.
    const at = document.activeElement;
    if (at?.getAttribute('data-mega-chip') === label) panel.current?.querySelector('a')?.focus();
    onFocused();
  }, [focusFirst, detail.isLoading, label, onFocused]);

  return (
    <div ref={panel} id={id} role="region" aria-label={`${label} menu`} onMouseEnter={onMouseEnter} onMouseLeave={onMouseLeave}
      className="absolute inset-x-0 top-full hidden border-b border-brand-hairline bg-brand-surface shadow-[0_24px_40px_-24px_rgba(15,23,42,0.35)] lg:block">
      <div className="mx-auto grid max-w-7xl grid-cols-[minmax(0,1fr)_15rem] gap-6 px-6 xl:grid-cols-[minmax(0,1fr)_17rem] xl:gap-8 py-6 xl:px-8">
        <div className="min-w-0">
          <p className="flex items-center gap-2 px-1 text-xs font-bold uppercase tracking-wider text-brand-muted">
            {createElement(icon, { size: 15, 'aria-hidden': true, className: tint })} {menu.heading}
          </p>
          {detail.isLoading ? (
            // Six placeholders in three columns fill exactly two rows, so the skeleton has no hole either.
            <ul aria-busy="true" className="mt-4 grid grid-cols-2 gap-x-3 gap-y-3 lg:grid-cols-3">
              {Array.from({ length: 6 }, (_, i) => (
                <li key={i} className="flex items-center gap-3 rounded-xl border border-brand-hairline p-2.5 xl:gap-3.5">
                  <span className="h-14 w-14 shrink-0 animate-pulse xl:h-16 xl:w-16 rounded-full bg-brand-canvas" />
                  <span className="grid flex-1 gap-2"><span className="h-3.5 w-3/4 animate-pulse rounded bg-brand-canvas" /><span className="h-3 w-1/2 animate-pulse rounded bg-brand-canvas" /></span>
                </li>
              ))}
            </ul>
          ) : (
            // Column count follows the item count so the row is always full: a 4-item menu never leaves a hole at a
            // 3-column step, which is what made the old Jobs band look ragged next to the 3-item ones.
            <ul className={`mt-3 grid gap-x-3 gap-y-3 ${gridFor(ordered.length)}`}>
              {ordered.map((value) => {
                const Icon = OPTION_ICON_IN[menu.slug]?.[value] ?? OPTION_ICON[value] ?? icon;
                const photo = optionPhoto(menu.slug, value);
                const name = menu.names?.[value] ?? value;
                return (
                  // The name's link covers the whole card (picture included); the Rent / Buy / Lease tags sit above it.
                  // Each item is a bordered card, not bare text: the reference storefronts (Amazon, Flipkart) tile
                  // these choices so a 3- or 4-item row reads as a set instead of floating at different widths.
                  <li key={value} className="group relative flex items-center gap-3 rounded-xl border border-brand-hairline bg-brand-surface p-2.5 transition-all hover:border-brand-navy/40 hover:shadow-md has-[a:focus-visible]:border-brand-navy xl:gap-3.5">
                    {photo ? (
                      // Cut-outs sit on a soft circle like OLX / RentHub360 category pictures; plain photos fill it.
                      <span aria-hidden className={`grid h-14 w-14 shrink-0 place-items-center overflow-hidden xl:h-16 xl:w-16 rounded-full bg-gradient-to-b from-brand-navy-soft to-brand-canvas ring-1 ring-brand-hairline transition group-hover:ring-brand-navy/30 group-hover:shadow-sm ${photo.cutout ? 'p-1.5' : ''}`}>
                        <img src={photo.src} alt="" width={64} height={64} loading="lazy" decoding="async"
                          className={`h-full w-full transition-transform duration-300 group-hover:scale-110 motion-reduce:transition-none ${photo.cutout ? 'object-contain drop-shadow-[0_3px_4px_rgba(15,23,42,0.18)]' : 'object-cover'}`} />
                      </span>
                    ) : (
                      <span aria-hidden className="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-brand-navy-soft xl:h-16 xl:w-16 text-brand-navy ring-1 ring-brand-hairline transition group-hover:bg-brand-navy group-hover:text-white">
                        <Icon size={24} />
                      </span>
                    )}
                    <div className="min-w-0 flex-1">
                      <Link to={href(value)} onClick={onPick}
                        className="block text-[15px] font-semibold leading-snug text-brand-ink transition-colors after:absolute after:inset-0 after:rounded-xl group-hover:text-brand-navy focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-2 focus-visible:after:outline-offset-[-2px] focus-visible:after:outline-brand-navy">
                        {name}
                      </Link>
                      {intentField && (
                        <div className="relative mt-1.5 flex flex-wrap gap-1">
                          {(intentField.options ?? []).map((intent) => (
                            <Link key={intent} to={href(value, intent)} onClick={onPick} aria-label={`${INTENT_LABEL[intent] ?? intent}: ${name}`}
                              className="whitespace-nowrap rounded-md border border-brand-hairline bg-brand-surface px-1.5 py-0.5 text-xs xl:px-2 font-semibold text-brand-charcoal transition-colors hover:border-brand-navy hover:bg-brand-navy hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand-navy">
                              {INTENT_LABEL[intent] ?? intent}
                            </Link>
                          ))}
                        </div>
                      )}
                    </div>
                  </li>
                );
              })}
            </ul>
          )}
          <div className="mt-4 border-t border-brand-hairline pt-3.5 pl-1">
            <Link to={menu.seeAll.to} onClick={onPick}
              className="group/all inline-flex items-center gap-1 rounded text-sm font-bold text-brand-amber-dark hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">
              {menu.seeAll.label} <ArrowRight size={15} aria-hidden className="transition-transform group-hover/all:translate-x-0.5 motion-reduce:transition-none" />
            </Link>
          </div>
        </div>
        <div className="group/promo relative isolate flex min-h-56 flex-col justify-end self-stretch overflow-hidden rounded-2xl bg-brand-navy-dark p-5 text-white shadow-sm ring-1 ring-black/5">
          <img src={menu.promo.photo} alt="" loading="lazy" decoding="async"
            className="absolute inset-0 -z-10 h-full w-full object-cover transition-transform duration-500 group-hover/promo:scale-105 motion-reduce:transition-none" />
          {/* Darkens the photo towards the text so it always stays readable, while the top of the photo stays visible. */}
          <div aria-hidden className="absolute inset-0 -z-10 bg-gradient-to-t from-brand-navy-dark from-25% via-brand-navy-dark/70 via-55% to-brand-navy-dark/0" />
          <span aria-hidden className="absolute left-4 top-4 grid h-9 w-9 place-items-center rounded-full bg-white/95 text-brand-navy shadow-md"><Promo size={18} /></span>
          <p className="text-lg font-extrabold leading-tight">{menu.promo.title}</p>
          <p className="mt-1 text-sm leading-snug text-white/85">{menu.promo.text}</p>
          <Link to={menu.promo.to} onClick={onPick}
            className="mt-4 inline-flex w-fit items-center gap-1.5 rounded-lg bg-brand-amber px-3.5 py-2 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-amber-dark focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
            {menu.promo.cta} <ArrowRight size={15} aria-hidden />
          </Link>
        </div>
      </div>
    </div>
  );
}
