import { apiUrl } from '@/api/client';
import { AuthedImage } from '@/components/AuthedImage';

/** Uploaded photos of unpublished properties need an owner or staff token. */
export function PropertyPhoto({ src, alt, className, protectedPreview = false, lazy = false }: {
  src: string;
  alt: string;
  className?: string;
  protectedPreview?: boolean;
  lazy?: boolean;
}) {
  // Never send a bearer token to a CDN or to a URL supplied by a listing.
  if (protectedPreview) {
    const prefix = new URL(apiUrl('/listings/'), window.location.href).href;
    const suffix = src.startsWith(prefix) ? src.slice(prefix.length) : '';
    if (/^\d+\/photos\/\d+$/.test(suffix)) {
      const path = `/listings/${suffix}`;
      return <AuthedImage key={path} path={path} alt={alt} className={className} />;
    }
  }

  return <img src={src} alt={alt} className={className} loading={lazy ? 'lazy' : undefined} />;
}
