import { apiUrl } from '@/api/client';
import { formatRupees } from '@/lib/format';
import type { CatalogAttribute, CatalogListing } from '@/types/marketplace';

/** Shared display rules for directory listings, so result cards and the listing page always agree. */

export const attrValue = (attributes: CatalogAttribute[], key: string) => attributes.find((item) => item.key === key)?.value;

export const sharingLabel = (v: string) => ({ Single: 'Private', '2-sharing': 'Twin sharing', '3-sharing': 'Triple sharing' })[v] ?? v;

// The attribute that holds a listing's headline price, in the order a category is most likely to use it.
const PRICE_KEYS = ['monthly_rent', 'price', 'monthly_salary', 'monthly_fee', 'starting_price', 'price_for_two'] as const;
export type PriceKey = (typeof PRICE_KEYS)[number];

export function priceKeyFor(keys: string[]): PriceKey | null {
  return PRICE_KEYS.find((key) => keys.includes(key)) ?? null;
}

/** "₹12,500" plus the unit that makes the number honest: per month, for two, onwards. */
export function priceOf(listing: Pick<CatalogListing, 'attributes'>): { amount: string; unit: string } | null {
  const key = priceKeyFor(listing.attributes.map((a) => a.key));
  const raw = key ? attrValue(listing.attributes, key) : undefined;
  if (typeof raw !== 'number') return null;
  if (raw === 0) return { amount: 'Free', unit: '' };
  const monthly = key === 'monthly_rent' || key === 'monthly_salary' || key === 'monthly_fee' || attrValue(listing.attributes, 'listing_for') === 'Rent';
  const unit = monthly ? '/ month' : key === 'price_for_two' ? 'for two' : key === 'starting_price' ? 'onwards' : '';
  return { amount: formatRupees(raw), unit };
}

/** One short line of the most useful facts for a card, e.g. "Twin sharing · Meals included" or "Car · Petrol · Sale". */
export function factsLine(listing: Pick<CatalogListing, 'attributes'>, max = 3): string {
  const parts: string[] = [];
  for (const a of listing.attributes) {
    if (parts.length >= max) break;
    if (a.key === 'sharing' && typeof a.value === 'string') parts.push(sharingLabel(a.value));
    else if (a.key === 'meals_included') parts.push(a.value ? 'Meals included' : 'Meals not included');
    else if (a.type === 'select' && typeof a.value === 'string' && a.key !== 'gender') parts.push(a.value);
    else if (a.type === 'multiselect' && Array.isArray(a.value) && a.value.length) parts.push(a.value.slice(0, 2).join(', '));
    else if (a.type === 'boolean' && a.value === true) parts.push(a.label);
  }
  return parts.join(' · ');
}

const DEMO_PHOTOS = ['/demo/pg-room.webp', '/demo/pg-room-blue.webp', '/demo/pg-room-ochre.webp'];
// The fictional businesses the local showcase seeder puts in the home page's featured row (sources in demo/CREDITS.md).
const DEMO_BUSINESS_PHOTOS: Record<string, string> = {
  'showcase-coastal-kitchen': '/demo/showcase-restaurant.webp',
  'showcase-domlur-family-clinic': '/demo/showcase-clinic.webp',
  'showcase-pulse-fitness-studio': '/demo/showcase-gym.webp',
  'showcase-daily-fresh-supermarket': '/demo/showcase-grocery.webp',
  'showcase-style-studio-unisex-salon': '/demo/showcase-salon.webp',
};
/** Illustrative photos for fictional rows the local seeders create. A real listing never gets one. */
function demoPhoto(listing: Pick<CatalogListing, 'id' | 'slug' | 'category'>): { src: string; alt: string } | null {
  const business = DEMO_BUSINESS_PHOTOS[listing.slug];
  if (business) return { src: business, alt: 'Illustrative photo' };
  if (listing.category?.slug !== 'pg-rentals' || !/^(e2e-stay-|showcase-)/.test(listing.slug)) return null;
  return { src: DEMO_PHOTOS[listing.id % DEMO_PHOTOS.length], alt: 'Illustrative room photo' };
}

export function catalogPhoto(listing: Pick<CatalogListing, 'id' | 'slug' | 'category' | 'title' | 'photo_url'>) {
  if (listing.photo_url) return { src: apiUrl(listing.photo_url), alt: listing.title };
  return demoPhoto(listing);
}

/** Every photo of a listing, cover first (the illustrative demo photo when it has none of its own). */
export function catalogPhotos(listing: Pick<CatalogListing, 'id' | 'slug' | 'category' | 'title' | 'photo_url' | 'photo_urls'>) {
  const urls = listing.photo_urls?.length ? listing.photo_urls : null;
  if (urls) return urls.map((url, i) => ({ src: apiUrl(url), alt: urls.length > 1 ? `${listing.title}, photo ${i + 1} of ${urls.length}` : listing.title }));
  const one = catalogPhoto(listing);
  return one ? [one] : [];
}

/** "Domlur, Bengaluru", or the city alone when the area is unknown. */
export function locationOf(listing: Pick<CatalogListing, 'locality' | 'city'>): string {
  return [listing.locality?.name, listing.city?.name].filter(Boolean).join(', ') || 'Bengaluru';
}

export function ageLabel(iso: string | null): string | null {
  if (!iso) return null;
  const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000);
  if (days <= 0) return 'Posted today';
  if (days === 1) return 'Posted yesterday';
  return `Posted ${days} days ago`;
}

const SAVED_KEY = 'domlur.pg.saved';
export function readSaved(): string[] {
  try {
    const data: unknown = JSON.parse(localStorage.getItem(SAVED_KEY) ?? '[]');
    return Array.isArray(data) ? data.filter((entry): entry is string => typeof entry === 'string') : [];
  } catch { return []; }
}
export function writeSaved(slugs: string[]) {
  try { localStorage.setItem(SAVED_KEY, JSON.stringify(slugs)); }
  catch { /* Storage blocked: saving still works for this visit. */ }
  window.dispatchEvent(new Event(SAVED_EVENT));
}
const SAVED_EVENT = 'domlur:saved';
/** Calls back when the saved list changes, in this tab or another one. Returns the unsubscribe function. */
export function onSavedChange(callback: () => void): () => void {
  window.addEventListener(SAVED_EVENT, callback);
  window.addEventListener('storage', callback);
  return () => { window.removeEventListener(SAVED_EVENT, callback); window.removeEventListener('storage', callback); };
}
