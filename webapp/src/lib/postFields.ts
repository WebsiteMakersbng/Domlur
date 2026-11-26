import type { CategoryField } from '@/types/marketplace';

export type AttrValue = string | number | boolean | string[];
export type AttrValues = Record<string, AttrValue>;

/** Whether a field applies to the values chosen so far (e.g. BHK only for a flat or villa). */
export function fieldApplies(field: CategoryField, values: AttrValues): boolean {
  const rule = field.show_when;
  if (!rule) return true;
  const value = values[rule.key];
  return typeof value === 'string' && rule.in.includes(value);
}

/** Drops values of fields that no longer apply, so a changed type never leaves stale answers behind. */
export function pruneHidden(fields: CategoryField[], values: AttrValues): AttrValues {
  const shown = new Set(fields.filter((f) => fieldApplies(f, values)).map((f) => f.key));
  return Object.fromEntries(Object.entries(values).filter(([key]) => shown.has(key) || !fields.some((f) => f.key === key)));
}

const isEmpty = (v: AttrValue | undefined) => v === undefined || v === '' || (Array.isArray(v) && v.length === 0);

/**
 * Fields the posting page asks for before it moves on: the category's own required ones plus the core facts
 * buyers filter and compare on (the same ones the RentHub360 form marks with *).
 */
const CORE = new Set([
  'bhk', 'bathrooms', 'furnishing', 'construction_status', 'listed_by', 'super_area', 'plot_area',
  'sharing', 'brand', 'model', 'year', 'fuel', 'km_driven', 'condition', 'company_name',
  'price', 'monthly_rent', 'monthly_salary',
]);

export function isAsked(field: CategoryField): boolean {
  return field.is_required || CORE.has(field.key);
}

/** The labels of asked fields still missing among these. */
export function missing(fields: CategoryField[], values: AttrValues): string[] {
  return fields.filter((f) => fieldApplies(f, values) && isAsked(f) && f.type !== 'boolean' && isEmpty(values[f.key])).map((f) => f.label);
}

/** "Price (₹)" reads as monthly rent or a lease amount once the ad says what it is for. */
export function priceLabel(field: CategoryField, values: AttrValues): string {
  if (field.key !== 'price') return field.label;
  if (values.listing_for === 'Rent') return 'Monthly rent (₹)';
  if (values.listing_for === 'Lease') return 'Lease amount (₹)';
  return field.label;
}
