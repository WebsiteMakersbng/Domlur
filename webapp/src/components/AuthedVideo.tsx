import { useEffect, useState } from 'react';
import { Play } from 'lucide-react';
import { api } from '@/api/client';

/**
 * A protected video (needs the login token). It is only downloaded when someone presses play, so lists and review
 * queues never pull large files in the background.
 */
export function AuthedVideo({ path, label, className = '' }: { path: string; label: string; className?: string }) {
  const [src, setSrc] = useState<string | null>(null);
  const [state, setState] = useState<'idle' | 'loading' | 'failed'>('idle');

  useEffect(() => () => { if (src) URL.revokeObjectURL(src); }, [src]);

  const load = () => {
    setState('loading');
    api.blob(path)
      .then((blob) => { setSrc(URL.createObjectURL(blob)); setState('idle'); })
      .catch(() => setState('failed'));
  };

  if (src) return <video src={src} controls autoPlay playsInline aria-label={label} className={`bg-black ${className}`} />;
  return (
    <button type="button" onClick={load} disabled={state === 'loading'}
      className={`grid place-items-center gap-1 bg-slate-900 text-sm font-semibold text-white ${className}`}>
      <span className="grid place-items-center gap-1.5">
        <span className="grid h-12 w-12 place-items-center rounded-full bg-white/90 text-slate-900"><Play size={22} aria-hidden className="ml-0.5 fill-current" /></span>
        {state === 'loading' ? 'Loading video…' : state === 'failed' ? 'Video unavailable. Try again' : `Play ${label.toLowerCase()}`}
      </span>
    </button>
  );
}
