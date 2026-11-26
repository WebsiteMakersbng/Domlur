import { useId } from 'react';
import { Check } from 'lucide-react';
import type { CategoryField } from '@/types/marketplace';
import type { AttrValue } from '@/lib/postFields';

const chip = (on: boolean) =>
  `inline-flex min-h-10 items-center gap-1.5 rounded-full border px-4 py-2 text-sm font-semibold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy ${
    on ? 'border-brand-navy bg-brand-navy text-white' : 'border-brand-hairline bg-brand-surface text-brand-ink hover:border-brand-navy/50'
  }`;

const input = 'w-full rounded-xl border border-brand-hairline bg-brand-surface px-3.5 py-2.5 text-base text-brand-ink focus:border-brand-navy focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 sm:text-sm';

/** One category field as the posting page shows it: options as tappable chips, numbers with their unit. */
export function FieldInput({ field, label = field.label, value, onChange, asked, error }: {
  field: CategoryField;
  label?: string;
  value: AttrValue | undefined;
  onChange: (value: AttrValue | undefined) => void;
  asked: boolean;
  error?: boolean;
}) {
  const id = useId();
  const title = (
    <span className="mb-2 block text-sm font-bold text-brand-ink">
      {label}{asked && field.type !== 'boolean' && <span className="text-brand-danger" aria-hidden> *</span>}
    </span>
  );

  if (field.type === 'select') {
    return (
      <div>
        <span id={id}>{title}</span>
        <div role="radiogroup" aria-labelledby={id} aria-required={asked || undefined} aria-invalid={error || undefined} className="flex flex-wrap gap-2">
          {(field.options ?? []).map((o) => (
            <button key={o} type="button" role="radio" aria-checked={value === o} onClick={() => onChange(value === o && !asked ? undefined : o)} className={chip(value === o)}>{o}</button>
          ))}
        </div>
      </div>
    );
  }
  if (field.type === 'multiselect') {
    const chosen = Array.isArray(value) ? value : [];
    return (
      <div>
        <span id={id}>{title}</span>
        <div role="group" aria-labelledby={id} className="flex flex-wrap gap-2">
          {(field.options ?? []).map((o) => {
            const on = chosen.includes(o);
            return (
              <button key={o} type="button" role="checkbox" aria-checked={on} className={chip(on)}
                onClick={() => { const next = on ? chosen.filter((x) => x !== o) : [...chosen, o]; onChange(next.length ? next : undefined); }}>
                {on && <Check size={15} aria-hidden />}{o}
              </button>
            );
          })}
        </div>
      </div>
    );
  }
  if (field.type === 'boolean') {
    const on = value === true;
    return (
      <button type="button" role="switch" aria-checked={on} onClick={() => onChange(on ? undefined : true)} className={`${chip(on)} self-start`}>
        {on && <Check size={15} aria-hidden />}{field.label}
      </button>
    );
  }
  return (
    <div>
      <label htmlFor={id}>{title}</label>
      <div className="relative">
        <input id={id} type={field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : 'text'} inputMode={field.type === 'number' ? 'numeric' : undefined}
          min={field.type === 'number' ? 0 : undefined} maxLength={field.type === 'text' ? 200 : undefined}
          aria-required={asked || undefined} aria-invalid={error || undefined}
          value={value === undefined ? '' : String(value)}
          onChange={(e) => onChange(e.target.value === '' ? undefined : field.type === 'number' ? Number(e.target.value) : e.target.value)}
          className={`${input} ${field.unit ? 'pr-16' : ''} ${error ? 'border-brand-danger' : ''}`} />
        {field.unit && <span className="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-sm text-brand-muted">{field.unit}</span>}
      </div>
    </div>
  );
}
