import { Fragment, useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown, Search, X } from 'lucide-react';

export type SelectOption = { value: string; label: string; icon?: ReactNode;
  /** A short line under the label. Visual only: screen readers get the label alone. */
  hint?: string;
  /** A short figure at the end of the row ("24 homes"). Visual only, like the hint. */
  meta?: string;
  /** Options that share a group sit together under its name. */
  group?: string;
  /** Icon colours, as Tailwind classes ("bg-orange-50 text-orange-700"). */
  tone?: string;
};

/** The label with the part that matches the search picked out. */
function Marked({ text, find }: { text: string; find: string }) {
  const at = find ? text.toLowerCase().indexOf(find) : -1;
  if (at < 0) return <>{text}</>;
  return <>{text.slice(0, at)}<mark className="rounded bg-amber-200/80 text-inherit">{text.slice(at, at + find.length)}</mark>{text.slice(at + find.length)}</>;
}

/**
 * A styled single-choice dropdown (the WAI-ARIA "select-only combobox" pattern) for places where the browser's own
 * <select> menu looks out of place. The list is rendered at <body> with fixed positioning, so a parent with
 * overflow-hidden (the home search box) or the sticky header can never clip it.
 *
 * Keyboard: Enter, Space, Alt+Down or Down opens; Up/Down/Home/End move; typing a letter jumps; Enter or Space picks;
 * Escape or Tab closes. With `searchPlaceholder` the list gets a search box, and typing filters it instead.
 */
export function SelectMenu({ label, value, options, onChange, className = '', buttonClassName = '', menuWidth, heading, searchPlaceholder }: {
  /** Accessible name of the control (it has no visible label of its own). */
  label: string;
  value: string;
  options: SelectOption[];
  onChange: (value: string) => void;
  className?: string;
  buttonClassName?: string;
  /** Minimum menu width in px (defaults to the button's width). */
  menuWidth?: number;
  /** A small title above the options. */
  heading?: string;
  /** Adds a search box above a long list. Also its accessible name. */
  searchPlaceholder?: string;
}) {
  const id = useId();
  const button = useRef<HTMLButtonElement>(null);
  const search = useRef<HTMLInputElement>(null);
  const panel = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLUListElement>(null);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const [pos, setPos] = useState<{ top?: number; bottom?: number; left: number; width: number; maxHeight: number } | null>(null);
  const [find, setFind] = useState('');
  // The list follows the keyboard, never the mouse: scrolling a row out from under the pointer feels like a slip.
  const byPointer = useRef(false);
  const typed = useRef({ text: '', at: 0 });

  const selectedIndex = Math.max(0, options.findIndex((o) => o.value === value));
  const selected = options[selectedIndex];
  // Names that start with the search come before names that only contain it.
  const needle = find.trim().toLowerCase();
  const shown = needle
    ? options.filter((o) => o.label.toLowerCase().includes(needle))
        .sort((a, b) => Number(b.label.toLowerCase().startsWith(needle)) - Number(a.label.toLowerCase().startsWith(needle)))
    : options;

  const place = () => {
    const r = button.current?.getBoundingClientRect();
    if (!r) return;
    const width = Math.min(Math.max(r.width, menuWidth ?? 0), window.innerWidth - 16);
    const left = Math.min(Math.max(8, r.left), window.innerWidth - width - 8);
    // Phones and tablets have the fixed bottom tab bar (shown below 1024 px); keep the list clear of it.
    const bar = window.innerWidth < 1024 ? (document.querySelector('nav[aria-label="Primary"]')?.getBoundingClientRect().height ?? 72) : 0;
    const below = window.innerHeight - r.bottom - 12 - bar;
    const above = r.top - 12;
    // Open upwards only when there is clearly more room above.
    if (below < 220 && above > below) {
      const maxHeight = Math.min(420, above);
      // Anchored by its bottom edge, so a short list still sits right above the button.
      setPos({ bottom: window.innerHeight - r.top + 8, left, width, maxHeight });
    } else {
      setPos({ top: r.bottom + 8, left, width, maxHeight: Math.min(420, Math.max(160, below)) });
    }
  };

  const openMenu = (index = selectedIndex) => { byPointer.current = false; place(); setFind(''); setActive(index); setOpen(true); };
  const close = (focusButton = true) => { setOpen(false); if (focusButton) button.current?.focus(); };
  const pick = (i: number) => { if (!shown[i]) return; onChange(shown[i].value); close(); };

  useEffect(() => {
    if (!open) return;
    const onDown = (e: PointerEvent) => {
      const t = e.target as Node;
      if (!button.current?.contains(t) && !panel.current?.contains(t)) close(false);
    };
    const onMove = () => place();
    document.addEventListener('pointerdown', onDown);
    window.addEventListener('resize', onMove);
    window.addEventListener('scroll', onMove, true);
    return () => {
      document.removeEventListener('pointerdown', onDown);
      window.removeEventListener('resize', onMove);
      window.removeEventListener('scroll', onMove, true);
    };
  }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

  // Ready to type straight away, except on touch screens, where that would pop the keyboard up over the list.
  useEffect(() => {
    if (open && window.matchMedia('(pointer: fine)').matches) search.current?.focus({ preventScroll: true });
  }, [open]);

  // Keep the highlighted option visible while moving with the keyboard.
  useEffect(() => {
    if (open && !byPointer.current) list.current?.querySelector(`[data-index="${active}"]`)?.scrollIntoView({ block: 'nearest' });
  }, [open, active, needle]);

  const jumpTo = (key: string) => {
    const now = Date.now();
    typed.current = { text: (now - typed.current.at < 700 ? typed.current.text : '') + key.toLowerCase(), at: now };
    const start = typed.current.text.length > 1 ? active : active + 1;
    const order = [...options.keys()].map((i) => (start + i) % options.length);
    const hit = order.find((i) => options[i].label.toLowerCase().startsWith(typed.current.text));
    return hit;
  };

  const onKeyDown = (e: React.KeyboardEvent) => {
    byPointer.current = false;
    const last = shown.length - 1;
    const inSearch = e.target === search.current;
    if (!open) {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); openMenu(); }
      else if (e.key.length === 1 && /\S/.test(e.key)) {
        const hit = jumpTo(e.key);
        if (hit !== undefined) onChange(options[hit].value);
      }
      return;
    }
    // In the search box these keys belong to the text, not the list.
    if (inSearch && ([' ', 'Home', 'End'].includes(e.key) || (e.key.length === 1))) return;
    switch (e.key) {
      case 'ArrowDown': e.preventDefault(); setActive((a) => Math.max(0, Math.min(last, a + 1))); break;
      case 'ArrowUp': e.preventDefault(); if (e.altKey) pick(active); else setActive((a) => Math.max(0, a - 1)); break;
      case 'Home': e.preventDefault(); setActive(0); break;
      case 'End': e.preventDefault(); setActive(last); break;
      case 'PageDown': e.preventDefault(); setActive((a) => Math.max(0, Math.min(last, a + 8))); break;
      case 'PageUp': e.preventDefault(); setActive((a) => Math.max(0, a - 8)); break;
      case 'Enter': case ' ': e.preventDefault(); pick(active); break;
      case 'Escape': e.preventDefault(); e.stopPropagation(); close(); break;
      case 'Tab': close(inSearch); break;
      default:
        if (e.key.length === 1 && /\S/.test(e.key)) {
          const hit = jumpTo(e.key);
          if (hit !== undefined) setActive(hit);
        }
    }
  };

  return (
    <div className={`relative ${className}`}>
      <button ref={button} type="button" role="combobox" aria-label={label} aria-haspopup="listbox" aria-expanded={open}
        aria-controls={`${id}-list`} aria-activedescendant={open && shown[active] ? `${id}-opt-${active}` : undefined}
        onClick={() => (open ? close() : openMenu())} onKeyDown={onKeyDown}
        className={`flex w-full items-center gap-2 text-left focus-visible:outline-none ${buttonClassName}`}>
        {selected?.icon && <span aria-hidden className="shrink-0 text-brand-navy">{selected.icon}</span>}
        <span className="min-w-0 flex-1 truncate">{selected?.label}</span>
        <ChevronDown size={16} aria-hidden className={`shrink-0 text-brand-muted transition-transform duration-300 ease-soft ${open ? 'rotate-180' : ''}`} />
      </button>
      {open && pos && createPortal(
        <div ref={panel} style={{ top: pos.top, bottom: pos.bottom, left: pos.left, width: pos.width, maxHeight: pos.maxHeight }}
          className={`fixed z-[150] flex animate-unfold flex-col overflow-hidden rounded-2xl border border-brand-hairline bg-brand-surface text-sm shadow-2xl ring-1 ring-black/5 ${pos.bottom === undefined ? 'origin-top' : 'origin-bottom'}`}>
          {(heading || searchPlaceholder) && (
            <div className="shrink-0 border-b border-brand-hairline bg-gradient-to-r from-brand-navy-soft to-brand-canvas px-4 py-2.5">
              {heading && <p aria-hidden className="text-[13px] font-extrabold text-brand-navy">{heading}</p>}
              {searchPlaceholder && (
                <div className="relative -mx-2 mt-2">
                  <Search size={16} aria-hidden className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-brand-amber" />
                  {/* 16px text on phones: anything smaller makes iOS zoom the page in. */}
                  <input ref={search} type="text" role="combobox" aria-label={searchPlaceholder} aria-expanded aria-autocomplete="list" aria-controls={`${id}-list`}
                    aria-activedescendant={shown[active] ? `${id}-opt-${active}` : undefined} autoComplete="off" spellCheck={false} placeholder={searchPlaceholder}
                    value={find} onChange={(e) => { setFind(e.target.value); setActive(0); }} onKeyDown={onKeyDown}
                    className="h-10 w-full rounded-full border border-brand-hairline bg-white pl-9 pr-10 text-base text-brand-ink outline-none transition duration-200 placeholder:text-brand-muted focus:border-brand-navy focus:ring-4 focus:ring-brand-navy/10 sm:text-sm" />
                  {find && (
                    <button type="button" aria-label="Clear" onClick={() => { setFind(''); setActive(0); search.current?.focus(); }}
                      className="absolute right-1 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-full text-brand-charcoal-soft transition hover:rotate-90 hover:bg-brand-canvas hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-brand-navy"><X size={15} aria-hidden /></button>
                  )}
                </div>
              )}
            </div>
          )}
          {/* A long list fades out at its lower edge, which shows there is more to scroll to. */}
          <ul ref={list} id={`${id}-list`} role="listbox" aria-label={label} tabIndex={-1}
            className={`min-h-0 space-y-0.5 overflow-y-auto overscroll-contain p-1.5 [scrollbar-width:thin] ${shown.length > 6 ? 'scroll-pb-7 pb-7 [mask-image:linear-gradient(to_bottom,#000_calc(100%-1.75rem),transparent)]' : ''} ${shown.length ? '' : 'hidden'}`}>
            {shown.map((o, i) => {
              const isSelected = o.value === value;
              const isActive = i === active;
              const newGroup = !needle && o.group && o.group !== shown[i - 1]?.group;
              return (
                <Fragment key={o.value}>
                  {newGroup && (
                    <li role="presentation" aria-hidden className="flex items-center gap-2.5 px-2.5 pb-1 pt-3 text-xs font-bold text-brand-charcoal-soft after:h-px after:flex-1 after:bg-brand-hairline">{o.group}</li>
                  )}
                  <li id={`${id}-opt-${i}`} data-index={i} role="option" aria-selected={isSelected}
                    onPointerDown={(e) => e.preventDefault()} onClick={() => pick(i)} onPointerMove={() => { byPointer.current = true; setActive(i); }} style={needle ? undefined : { animationDelay: `${Math.min(i, 8) * 25}ms` }}
                    className={`group/opt relative flex min-h-12 cursor-pointer items-center gap-3 rounded-xl px-2 py-1.5 transition-colors duration-150 before:absolute before:inset-y-3 before:left-0 before:w-[3px] before:rounded-full before:bg-brand-amber before:transition-transform before:duration-200 before:ease-soft active:scale-[0.98] ${needle ? '' : 'animate-rise'} ${isActive ? 'bg-brand-navy-soft before:scale-y-100' : 'before:scale-y-0'} ${isSelected ? 'font-bold text-brand-navy' : 'font-medium text-brand-ink'}`}>
                    {o.icon && (
                      <span aria-hidden className={`grid h-9 w-9 shrink-0 place-items-center rounded-xl transition duration-200 ease-soft ${isSelected ? 'bg-gradient-to-br from-brand-navy to-brand-navy-dark text-white shadow-md' : o.tone ?? (isActive ? 'bg-white text-brand-amber' : 'bg-brand-canvas text-brand-charcoal-soft')} ${isActive ? '-rotate-6 scale-110 shadow-md' : ''}`}>{o.icon}</span>
                    )}
                    <span className={`min-w-0 flex-1 transition-transform duration-200 ease-soft ${o.icon ? '' : 'pl-1.5'} ${isActive ? 'translate-x-0.5' : ''}`}>
                      <span className="block truncate leading-tight"><Marked text={o.label} find={needle} /></span>
                      {o.hint && <span aria-hidden className="mt-0.5 block truncate text-xs font-normal leading-tight text-brand-charcoal-soft">{o.hint}</span>}
                    </span>
                    {o.meta && <span aria-hidden className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums transition-colors ${isActive ? 'bg-white text-brand-navy' : 'bg-brand-canvas text-brand-charcoal-soft'}`}>{o.meta}</span>}
                    {isSelected && <span aria-hidden className="grid h-5 w-5 shrink-0 animate-pop place-items-center rounded-full bg-brand-amber text-white"><Check size={13} strokeWidth={3} /></span>}
                  </li>
                </Fragment>
              );
            })}
          </ul>
          <p role="status" className={shown.length ? 'sr-only' : 'px-6 py-8 text-center text-sm text-brand-charcoal-soft'}>
            {shown.length ? (needle ? `${shown.length} found` : '') : `Nothing matches “${find.trim()}”. Check the spelling or try a nearby area.`}
          </p>
        </div>,
        document.body,
      )}
    </div>
  );
}
