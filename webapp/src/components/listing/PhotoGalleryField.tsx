import { useRef } from 'react';
import { ChevronLeft, ChevronRight, ImagePlus, Star, X } from 'lucide-react';
import { AuthedImage } from '@/components/AuthedImage';
import { MAX_PHOTOS, MAX_PHOTO_BYTES, PHOTO_TYPES, type GalleryItem } from '@/lib/photoGallery';

let seq = 0;

/**
 * The service's photos: up to eight, the first is the cover. Add several at once, reorder, pick the cover, remove.
 * The page that owns `items` frees the previews of picked files when it is done with them (see revokePreviews), since
 * it may keep showing them after this field is gone (e.g. on a review step).
 */
export function PhotoGalleryField({ items, onChange, errors, onErrors, keepOne }: {
  items: GalleryItem[];
  onChange: (items: GalleryItem[]) => void;
  errors: string[];
  onErrors: (errors: string[]) => void;
  /** A live service keeps at least one photo once it has one. */
  keepOne: boolean;
}) {
  const input = useRef<HTMLInputElement>(null);

  const add = (files: File[]) => {
    const room = MAX_PHOTOS - items.length;
    const problems: string[] = [];
    const added: GalleryItem[] = [];
    for (const file of files) {
      if (file.type && !PHOTO_TYPES.includes(file.type)) problems.push(`${file.name}: choose a JPG, PNG or WebP image.`);
      else if (file.size > MAX_PHOTO_BYTES) problems.push(`${file.name}: larger than 5 MB.`);
      else if (added.length >= room) problems.push(`${file.name}: a service can have up to ${MAX_PHOTOS} photos.`);
      else added.push({ key: `n${++seq}`, kind: 'new', file, src: URL.createObjectURL(file) });
    }
    onErrors(problems);
    if (added.length) onChange([...items, ...added]);
  };
  const remove = (key: string) => {
    const item = items.find((i) => i.key === key);
    if (item?.kind === 'new') URL.revokeObjectURL(item.src);
    onChange(items.filter((i) => i.key !== key));
  };
  const move = (from: number, to: number) => {
    const next = [...items];
    const [item] = next.splice(from, 1);
    next.splice(to, 0, item);
    onChange(next);
  };

  return (
    <div>
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <span id="ls-photos-label" className="text-sm font-semibold text-brand-ink">Photos</span>
        <span className="text-xs text-brand-muted" aria-live="polite">{items.length} of {MAX_PHOTOS}</span>
      </div>
      <p id="ls-photos-hint" className="mt-0.5 text-xs text-brand-muted">
        Optional. Up to {MAX_PHOTOS} JPG, PNG or WebP images, 5 MB each. The first photo is the cover customers see first.
      </p>
      <ul aria-labelledby="ls-photos-label" className="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
        {items.map((item, i) => {
          const label = `Photo ${i + 1}${i === 0 ? ' (cover)' : ''}`;
          const lastKept = keepOne && items.length === 1;
          return (
            <li key={item.key} className="relative overflow-hidden rounded-xl border border-brand-hairline bg-brand-canvas">
              <div className="relative">
                {item.kind === 'new'
                  ? <img src={item.src} alt={label} className="aspect-[4/3] w-full object-cover" />
                  : <AuthedImage path={item.url} alt={label} className="aspect-[4/3] w-full object-cover" />}
                {i === 0 && <span className="absolute left-2 top-2 inline-flex items-center gap-1 rounded-md bg-brand-navy px-2 py-0.5 text-xs font-bold text-white"><Star size={12} aria-hidden className="fill-current" /> Cover</span>}
                {item.kind === 'new' && <span className="absolute bottom-2 left-2 rounded-md bg-white/90 px-2 py-0.5 text-xs font-semibold text-brand-ink">New</span>}
                <button type="button" onClick={() => remove(item.key)} disabled={lastKept} aria-label={`Remove ${label.toLowerCase()}`}
                  title={lastKept ? 'A live service keeps at least one photo. Add another first.' : undefined}
                  className="absolute right-2 top-2 grid h-8 w-8 place-items-center rounded-full bg-white/95 text-brand-ink shadow hover:bg-white disabled:cursor-not-allowed disabled:opacity-40">
                  <X size={16} aria-hidden />
                </button>
              </div>
              <div className="flex items-center justify-between gap-1 border-t border-brand-hairline bg-brand-surface px-1.5 py-1">
                <button type="button" onClick={() => move(i, i - 1)} disabled={i === 0} aria-label={`Move photo ${i + 1} earlier`}
                  className="grid h-8 w-8 place-items-center rounded-lg text-brand-ink hover:bg-brand-canvas disabled:opacity-30"><ChevronLeft size={16} aria-hidden /></button>
                {i > 0
                  ? <button type="button" onClick={() => move(i, 0)} className="whitespace-nowrap rounded-lg px-1.5 py-1 text-xs font-semibold text-brand-navy hover:bg-brand-canvas">Make cover</button>
                  : <span className="whitespace-nowrap text-xs text-brand-muted">Cover photo</span>}
                <button type="button" onClick={() => move(i, i + 1)} disabled={i === items.length - 1} aria-label={`Move photo ${i + 1} later`}
                  className="grid h-8 w-8 place-items-center rounded-lg text-brand-ink hover:bg-brand-canvas disabled:opacity-30"><ChevronRight size={16} aria-hidden /></button>
              </div>
            </li>
          );
        })}
        {items.length < MAX_PHOTOS && (
          <li>
            <label htmlFor="ls-photos" className="flex aspect-[4/3] h-full w-full cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-brand-hairline bg-brand-surface text-center text-sm font-semibold text-brand-navy hover:border-brand-navy/50 hover:bg-brand-canvas focus-within:outline focus-within:outline-2 focus-within:outline-brand-navy">
              <ImagePlus size={26} aria-hidden />
              {items.length ? 'Add more photos' : 'Add photos'}
              <span className="text-xs font-normal text-brand-muted">You can pick several at once</span>
              <input ref={input} id="ls-photos" type="file" multiple accept={PHOTO_TYPES.join(',')} aria-describedby="ls-photos-hint" className="sr-only"
                onChange={(event) => {
                  add(Array.from(event.currentTarget.files ?? []));
                  // Let the same file be picked again after it was removed.
                  if (input.current) input.current.value = '';
                }} />
            </label>
          </li>
        )}
      </ul>
      {errors.length > 0 && (
        <ul role="alert" className="mt-2 space-y-0.5 rounded-lg bg-brand-danger/10 p-2 text-sm text-brand-danger">
          {errors.map((e) => <li key={e}>{e}</li>)}
        </ul>
      )}
    </div>
  );
}
