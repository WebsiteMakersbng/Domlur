import { useEffect, useState } from 'react';
import { api } from '@/api/client';

/** Shows a protected image (needs the login token) by fetching it as a blob. Falls back to a labelled placeholder. */
export function AuthedImage({ path, alt, className = '' }: { path: string; alt: string; className?: string }) {
  const [src, setSrc] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let url: string | null = null;
    let cancelled = false;
    api
      .blob(path)
      .then((blob) => {
        if (cancelled) return;
        url = URL.createObjectURL(blob);
        setSrc(url);
      })
      .catch(() => !cancelled && setFailed(true));
    return () => {
      cancelled = true;
      if (url) URL.revokeObjectURL(url);
    };
  }, [path]);

  if (failed) return <div className={`flex items-center justify-center bg-brand-canvas text-xs text-brand-muted ${className}`}>Image unavailable</div>;
  if (!src) return <div aria-busy="true" className={`animate-pulse bg-brand-hairline ${className}`} />;

  return <img src={src} alt={alt} className={className} />;
}
