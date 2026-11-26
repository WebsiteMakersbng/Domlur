// The vendor service photo gallery: limits, tiles, and what the API needs to save it.

export const MAX_PHOTOS = 8;
export const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
export const MAX_PHOTO_BYTES = 5 * 1024 * 1024;

/** One tile: a photo the service already has (by its position) or a file picked now. */
export type GalleryItem =
  | { key: string; kind: 'existing'; index: number; url: string }
  | { key: string; kind: 'new'; file: File; src: string };

export const galleryFrom = (urls: string[]): GalleryItem[] => urls.map((url, index) => ({ key: `e${index}`, kind: 'existing', index, url }));

/**
 * What the API needs to save the gallery: the new files, and the order as tokens (a number is a current photo's
 * position, "nI" the I-th new file). `changed` is false when the vendor left the photos exactly as they were.
 */
export function galleryPayload(items: GalleryItem[], originalCount: number) {
  const files = items.flatMap((item) => (item.kind === 'new' ? [item.file] : []));
  let n = 0;
  const order = items.map((item) => (item.kind === 'existing' ? item.index : `n${n++}`));
  const changed = files.length > 0 || order.length !== originalCount || order.some((token, i) => token !== i);
  return { files, order, changed };
}

/** Frees the in-memory previews of files picked but no longer shown. */
export function revokePreviews(items: GalleryItem[]) {
  items.forEach((item) => item.kind === 'new' && URL.revokeObjectURL(item.src));
}

// ---- the optional video ------------------------------------------------------

export const VIDEO_TYPES = ['video/mp4', 'video/webm', 'video/quicktime'];
/** Matches MARKETPLACE_VIDEO_MAX_MB on the API (the server has the final say). */
export const MAX_VIDEO_MB = 50;

export type VideoChoice = { kind: 'none' } | { kind: 'existing'; url: string } | { kind: 'new'; file: File; src: string };

export const videoFrom = (url?: string | null): VideoChoice => (url ? { kind: 'existing', url } : { kind: 'none' });

/** What a save sends for the video: a new file, a removal, or nothing when it is unchanged. */
export function videoPayload(choice: VideoChoice, hadVideo: boolean): { video?: File; removeVideo?: boolean } {
  if (choice.kind === 'new') return { video: choice.file };
  if (choice.kind === 'none' && hadVideo) return { removeVideo: true };
  return {};
}
