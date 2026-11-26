import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown } from 'lucide-react';

export type SelectOption = { value: string; label: string; icon?: ReactNode };

/**
 * A styled single-choice dropdown (the WAI-ARIA "select-only combobox" pattern) for places where the browser's own
 * <select> menu looks out of place. The list is rendered at <body> with fixed positioning, so a parent with
 * overflow-hidden (the home search box) or the sticky header can never clip it.
 *
 * Keyboard: Enter, Space, Alt+Down or Down opens; Up/Down/Home/End move; typing a letter jumps; Enter or Space picks;
 * Escape or Tab closes.
 */
export function SelectMenu({ label, value, options, onChange, className = '', buttonClassName = '', menuWidth }: {
  /** Accessible name of the control (it has no visible label of its own). */
  label: string;
  value: string;
  options: SelectOption[];
  onChange: (value: string) => void;
  className?: string;
  buttonClassName?: string;
  /** Minimum menu width in px (defaults to the button's width). */
  menuWidth?: number;
}) {
  const id = useId();
  const button = useRef<HTMLButtonElement>(null);
  const list = useRef<HTMLUListElement>(null);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const [pos, setPos] = useState<{ top: number; left: number; width: number; maxHeight: number } | null>(null);
  const typed = useRef({ text: '', at: 0 });

  const selectedIndex = Math.max(0, options.findIndex((o) => o.value === value));
  const selected = options[selectedIndex];

  const place = () => {
    const r = button.current?.getBoundingClientRect();
    if (!r) return;
    const width = Math.max(r.width, menuWidth ?? 0);
    const left = Math.min(Math.max(8, r.left), window.innerWidth - width - 8);
    // Phones and tablets have the fixed bottom tab bar (shown below 1024 px); keep the list clear of it.
    const bar = window.innerWidth < 1024 ? (document.querySelector('nav[aria-label="Primary"]')?.getBoundingClientRect().height ?? 72) : 0;
    const below = window.innerHeight - r.bottom - 12 - bar;
    const above = r.top - 12;
    // Open upwards only when there is clearly more room above.
    if (below < 220 && above > below) {
      const maxHeight = Math.min(360, above);
      setPos({ top: Math.max(8, r.top - 6 - maxHeight), left, width, maxHeight });
    } else {
      setPos({ top: r.bottom + 6, left, width, maxHeight: Math.min(360, Math.max(160, below)) });
    }
  };

  const openMenu = (index = selectedIndex) => { place(); setActive(index); setOpen(true); };
  const close = (focusButton = true) => { setOpen(false); if (focusButton) button.current?.focus(); };
  const pick = (i: number) => { onChange(options[i].value); close(); };

  useEffect(() => {
    if (!open) return;
    const onDown = (e: PointerEvent) => {
      const t = e.target as Node;
      if (!button.current?.contains(t) && !list.current?.contains(t)) close(false);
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

  // Keep the highlighted option visible while moving with the keyboard.
  useEffect(() => {
    if (open) list.current?.querySelector(`[data-index="${active}"]`)?.scrollIntoView({ block: 'nearest' });
  }, [open, active]);

  const jumpTo = (key: string) => {
    const now = Date.now();
    typed.current = { text: (now - typed.current.at < 700 ? typed.current.text : '') + key.toLowerCase(), at: now };
    const start = typed.current.text.length > 1 ? active : active + 1;
    const order = [...options.keys()].map((i) => (start + i) % options.length);
    const hit = order.find((i) => options[i].label.toLowerCase().startsWith(typed.current.text));
    return hit;
  };

  const onKeyDown = (e: React.KeyboardEvent) => {
    const last = options.length - 1;
    if (!open) {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); openMenu(); }
      else if (e.key.length === 1 && /\S/.test(e.key)) {
        const hit = jumpTo(e.key);
        if (hit !== undefined) onChange(options[hit].value);
      }
      return;
    }
    switch (e.key) {
      case 'ArrowDown': e.preventDefault(); setActive((a) => Math.min(last, a + 1)); break;
      case 'ArrowUp': e.preventDefault(); if (e.altKey) pick(active); else setActive((a) => Math.max(0, a - 1)); break;
      case 'Home': e.preventDefault(); setActive(0); break;
      case 'End': e.preventDefault(); setActive(last); break;
      case 'PageDown': e.preventDefault(); setActive((a) => Math.min(last, a + 8)); break;
      case 'PageUp': e.preventDefault(); setActive((a) => Math.max(0, a - 8)); break;
      case 'Enter': case ' ': e.preventDefault(); pick(active); break;
      case 'Escape': e.preventDefault(); close(); break;
      case 'Tab': close(false); break;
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
        aria-controls={`${id}-list`} aria-activedescendant={open ? `${id}-opt-${active}` : undefined}
        onClick={() => (open ? close() : openMenu())} onKeyDown={onKeyDown}
        className={`flex w-full items-center gap-2 text-left focus-visible:outline-none ${buttonClassName}`}>
        {selected?.icon && <span aria-hidden className="shrink-0 text-brand-navy">{selected.icon}</span>}
        <span className="min-w-0 flex-1 truncate">{selected?.label}</span>
        <ChevronDown size={16} aria-hidden className={`shrink-0 text-brand-muted transition-transform ${open ? 'rotate-180' : ''}`} />
      </button>
      {open && pos && createPortal(
        <ul ref={list} id={`${id}-list`} role="listbox" aria-label={label} tabIndex={-1}
          style={{ top: pos.top, left: pos.left, minWidth: pos.width, maxHeight: pos.maxHeight }}
          className="fixed z-[150] overflow-y-auto overscroll-contain rounded-2xl border border-brand-hairline bg-brand-surface p-1.5 text-sm shadow-2xl ring-1 ring-black/5 [scrollbar-width:thin]">
          {options.map((o, i) => {
            const isSelected = o.value === value;
            return (
              <li key={o.value} id={`${id}-opt-${i}`} data-index={i} role="option" aria-selected={isSelected}
                onPointerDown={(e) => e.preventDefault()} onClick={() => pick(i)} onPointerMove={() => setActive(i)}
                className={`flex min-h-10 cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2 ${i === active ? 'bg-brand-navy-soft' : ''} ${isSelected ? 'font-bold text-brand-navy' : 'font-medium text-brand-ink'}`}>
                {o.icon && <span aria-hidden className={`shrink-0 ${isSelected ? 'text-brand-navy' : 'text-brand-muted'}`}>{o.icon}</span>}
                <span className="flex-1 whitespace-nowrap">{o.label}</span>
                <Check size={16} aria-hidden className={`shrink-0 ${isSelected ? 'text-brand-navy' : 'invisible'}`} />
              </li>
            );
          })}
        </ul>,
        document.body,
      )}
    </div>
  );
}
