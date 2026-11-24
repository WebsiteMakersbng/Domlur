import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { EMPTY_FILTERS, activeFilterCount, type ListingFilters } from '@/api/listings';
import type { Locality } from '@/types/models';

const BUDGET_BANDS: { label: string; min?: number; max?: number }[] = [
  { label: 'Under ₹7k', max: 7000 },
  { label: '₹7k – 10k', min: 7000, max: 10000 },
  { label: '₹10k – 15k', min: 10000, max: 15000 },
  { label: '₹15k+', min: 15000 },
];

const SHARING = ['Private', '2 sharing', '3 sharing', '4 sharing'];

/** A collapsible rail section. Open by default so the filters are discoverable without hunting. */
function Section({ title, children, open: initialOpen = true }: { title: string; children: React.ReactNode; open?: boolean }) {
  const [open, setOpen] = useState(initialOpen);

  return (
    <div className="border-b border-brand-hairline px-5 py-4 last:border-b-0">
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        className="flex w-full items-center justify-between text-sm font-bold text-brand-ink"
      >
        {title}
        <ChevronDown size={15} className={`text-brand-muted transition-transform ${open ? '' : '-rotate-90'}`} />
      </button>
      {open && <div className="mt-3">{children}</div>}
    </div>
  );
}

/** Pill toggle, the reference pattern for a small fixed set of choices. Pressed state is exposed to AT. */
function Pill({ label, pressed, onClick }: { label: string; pressed: boolean; onClick: () => void }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={pressed}
      className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy ${
        pressed ? 'border-brand-navy bg-brand-navy text-white' : 'border-brand-hairline bg-brand-surface text-brand-charcoal hover:border-brand-navy/40'
      }`}
    >
      {label}
    </button>
  );
}

export interface FilterRailProps {
  filters: ListingFilters;
  setFilters: React.Dispatch<React.SetStateAction<ListingFilters>>;
  localities: Locality[] | undefined;
  onPageReset: () => void;
  /** Toggle a multi-select value; supplied by the page so it owns the state shape. */
  toggle: (key: 'types' | 'bhks' | 'localityIds' | 'amenities' | 'furnishing', value: string | number) => void;
}

/**
 * The category filter rail, laid out after the reference sites: a sticky left column of collapsible sections
 * (budget with quick bands, gender, sharing, locality, furnishing, room count). Every control writes straight into
 * the page's filter state, so it filters the same results the toolbar does.
 */
export function FilterRail({ filters, setFilters, localities, onPageReset, toggle }: FilterRailProps) {
  const active = activeFilterCount(filters);
  const band = (f: ListingFilters) => {
    const hit = BUDGET_BANDS.findIndex((b) => b.min === f.rentMin && b.max === f.rentMax);
    return hit === -1 ? null : hit;
  };
  const currentBand = band(filters);
  const gender = filters.gender && filters.gender !== 'any' ? filters.gender : null;

  return (
    <aside aria-label="Filters" className="w-full shrink-0 self-start rounded-2xl border border-brand-hairline bg-brand-surface lg:sticky lg:top-24 lg:w-[264px]">
      <div className="flex items-center justify-between border-b border-brand-hairline px-5 py-4">
        <h2 className="text-base font-extrabold text-brand-ink">Filters</h2>
        {active > 0 && (
          <button
            type="button"
            onClick={() => { setFilters({ ...EMPTY_FILTERS }); onPageReset(); }}
            className="text-xs font-semibold text-brand-navy hover:underline"
          >
            Clear all
          </button>
        )}
      </div>

      <Section title="Budget">
        <div className="flex flex-wrap gap-2">
          {BUDGET_BANDS.map((b, i) => (
            <Pill
              key={b.label}
              label={b.label}
              pressed={currentBand === i}
              onClick={() => {
                onPageReset();
                setFilters((p) => ({
                  ...p,
                  // Pressing the active band again clears it, so the rail cannot trap you in a price range.
                  rentMin: currentBand === i ? undefined : b.min,
                  rentMax: currentBand === i ? undefined : b.max,
                }));
              }}
            />
          ))}
        </div>
      </Section>

      <Section title="Suitable for">
        <div className="flex flex-wrap gap-2">
          {([['male', 'Men'], ['female', 'Women']] as const).map(([value, label]) => (
            <Pill
              key={value}
              label={label}
              pressed={gender === value}
              onClick={() => { onPageReset(); setFilters((p) => ({ ...p, gender: gender === value ? undefined : value })); }}
            />
          ))}
        </div>
      </Section>

      <Section title="Sharing">
        <div className="flex flex-wrap gap-2">
          {SHARING.map((label) => {
            // The API only models sharing for PG/room listings; "Private" means an entire flat.
            const isPrivate = label === 'Private';
            const value = isPrivate ? 'flat' : label;
            const pressed = isPrivate ? filters.types.includes('flat') : filters.types.includes(value);
            return <Pill key={label} label={label} pressed={pressed} onClick={() => toggle('types', value)} />;
          })}
        </div>
      </Section>

      <Section title="Locality">
        <div className="max-h-56 space-y-2 overflow-y-auto pr-1">
          {(localities ?? [])
            .slice()
            .sort((a, b) => b.listing_count - a.listing_count)
            .map((loc) => (
              <label key={loc.id} className="flex cursor-pointer items-center gap-2 text-sm text-brand-charcoal">
                <input
                  type="checkbox"
                  checked={filters.localityIds.includes(loc.id)}
                  onChange={() => toggle('localityIds', loc.id)}
                  className="h-4 w-4 rounded accent-brand-navy"
                />
                <span className="truncate">{loc.name}</span>
                <span className="ml-auto text-xs text-brand-muted">{loc.listing_count}</span>
              </label>
            ))}
          {!localities && <p className="text-sm text-brand-muted">Loading localities…</p>}
        </div>
      </Section>

      <Section title="Furnishing" open={false}>
        <div className="flex flex-wrap gap-2">
          {([['furnished', 'Furnished'], ['semi_furnished', 'Semi'], ['unfurnished', 'Unfurnished']] as const).map(([value, label]) => (
            <Pill key={value} label={label} pressed={filters.furnishing.includes(value)} onClick={() => toggle('furnishing', value)} />
          ))}
        </div>
      </Section>

      <Section title="Bedrooms" open={false}>
        <div className="flex flex-wrap gap-2">
          {[1, 2, 3, 4].map((n) => (
            <Pill key={n} label={n === 4 ? '4+ BHK' : `${n} BHK`} pressed={filters.bhks.includes(n)} onClick={() => toggle('bhks', n)} />
          ))}
        </div>
      </Section>
    </aside>
  );
}
