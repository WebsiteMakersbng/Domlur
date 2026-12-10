import type { CatalogAttribute } from '@/types/marketplace';

/** Renders one typed attribute value; `compact` is the short chip form used on result cards. */
export function AttributeValue({ attr, compact = false }: { attr: CatalogAttribute; compact?: boolean }) {
  const v = attr.value;
  let text: string;
  if (typeof v === 'boolean') text = compact ? (v ? attr.label : `No ${attr.label.toLowerCase()}`) : v ? 'Yes' : 'No';
  else if (Array.isArray(v)) text = v.join(', ');
  else if (attr.type === 'number') text = Number(v).toLocaleString('en-IN');
  else text = String(v);

  if (compact && typeof v !== 'boolean') {
    const label = attr.label.replace(/\s*\(₹\)\s*$/, '');
    return <>{attr.label.includes('₹') ? `${label}: ₹${text}` : text}</>;
  }
  if (attr.type === 'number' && attr.label.includes('₹')) {
    return <>₹{text}</>;
  }
  return <>{text}</>;
}
