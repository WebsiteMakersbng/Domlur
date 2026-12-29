import type { AboutPhoto } from '@/lib/aboutDomlur';

/** The credit a Creative Commons photo must carry: who took it, its licence, and links to both. */
export function PhotoCredit({ credit, className }: { credit: AboutPhoto['credit']; className?: string }) {
  return (
    <span className={className}>
      Photo: <a href={credit.page} target="_blank" rel="noreferrer" className="underline">{credit.artist}</a>,{' '}
      <a href={credit.licenseUrl} target="_blank" rel="noreferrer" className="underline">{credit.license}</a>, cropped
    </span>
  );
}
