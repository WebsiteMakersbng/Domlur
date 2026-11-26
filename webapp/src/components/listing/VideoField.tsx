import { useRef, useState } from 'react';
import { Film, X } from 'lucide-react';
import { AuthedVideo } from '@/components/AuthedVideo';
import { MAX_VIDEO_MB, VIDEO_TYPES, type VideoChoice } from '@/lib/photoGallery';

/**
 * The service's optional video: one MP4, WebM or MOV file. The page that owns `value` frees a picked file's preview
 * when it is done with it.
 */
export function VideoField({ value, onChange }: { value: VideoChoice; onChange: (v: VideoChoice) => void }) {
  const input = useRef<HTMLInputElement>(null);
  const [error, setError] = useState<string | null>(null);

  const pick = (file: File | undefined) => {
    if (!file) return;
    if (file.type && !VIDEO_TYPES.includes(file.type)) { setError(`${file.name}: choose an MP4, WebM or MOV video.`); return; }
    if (file.size > MAX_VIDEO_MB * 1024 * 1024) { setError(`${file.name}: the video must be ${MAX_VIDEO_MB} MB or smaller.`); return; }
    setError(null);
    if (value.kind === 'new') URL.revokeObjectURL(value.src);
    onChange({ kind: 'new', file, src: URL.createObjectURL(file) });
  };
  const remove = () => {
    if (value.kind === 'new') URL.revokeObjectURL(value.src);
    setError(null);
    onChange({ kind: 'none' });
  };

  return (
    <div>
      <span id="ls-video-label" className="text-sm font-semibold text-brand-ink">Video <span className="font-normal text-brand-muted">(optional)</span></span>
      <p id="ls-video-hint" className="mt-0.5 text-xs text-brand-muted">One short walkthrough, MP4, WebM or MOV, up to {MAX_VIDEO_MB} MB. It is checked with your ad before it goes live.</p>
      {value.kind === 'none' ? (
        <label htmlFor="ls-video" className="mt-2 flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed border-brand-hairline bg-brand-surface p-4 text-sm font-semibold text-brand-navy hover:border-brand-navy/50 hover:bg-brand-canvas focus-within:outline focus-within:outline-2 focus-within:outline-brand-navy">
          <Film size={24} aria-hidden />
          Add a video
          <input ref={input} id="ls-video" type="file" accept={VIDEO_TYPES.join(',')} aria-describedby="ls-video-hint" className="sr-only"
            onChange={(e) => { pick(e.currentTarget.files?.[0]); if (input.current) input.current.value = ''; }} />
        </label>
      ) : (
        <div className="relative mt-2 max-w-md overflow-hidden rounded-xl border border-brand-hairline">
          {value.kind === 'new'
            ? <video src={value.src} controls playsInline aria-label="Selected video" className="aspect-video w-full bg-black" />
            : <AuthedVideo path={value.url} label="Current video" className="aspect-video w-full" />}
          {value.kind === 'new' && <span className="absolute left-2 top-2 rounded-md bg-white/90 px-2 py-0.5 text-xs font-semibold text-brand-ink">New · {value.file.size < 1024 * 1024 ? `${Math.max(1, Math.round(value.file.size / 1024))} KB` : `${(value.file.size / 1024 / 1024).toFixed(1)} MB`}</span>}
          <button type="button" onClick={remove} aria-label="Remove the video"
            className="absolute right-2 top-2 grid h-8 w-8 place-items-center rounded-full bg-white/95 text-brand-ink shadow hover:bg-white"><X size={16} aria-hidden /></button>
        </div>
      )}
      {error && <p role="alert" className="mt-2 rounded-lg bg-brand-danger/10 p-2 text-sm text-brand-danger">{error}</p>}
    </div>
  );
}
