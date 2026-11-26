import { useState } from 'react';
import { Heart } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { favoritesApi } from '@/api/favorites';
import { marketplaceApi } from '@/api/marketplace';
import { useAuth } from '@/auth/AuthContext';
import { ListingCard } from '@/components/ListingCard';
import { ResultCard } from '@/components/listing/ResultCard';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import { catalogPhoto, factsLine, locationOf, priceOf, readSaved, writeSaved } from '@/lib/catalogDisplay';
import { categoryIcon } from '@/lib/categoryIcons';
import { MARKETPLACE_ENABLED } from '@/lib/flags';

/**
 * Everything the heart saves. Directory listings (home page, category and listing pages) are remembered on this
 * device, so they show signed out too; saved properties belong to the account and need a login.
 */
export function Saved() {
  const { isAuthenticated } = useAuth();
  const location = useLocation();
  const queryClient = useQueryClient();
  const [slugs, setSlugs] = useState(() => (MARKETPLACE_ENABLED ? readSaved() : []));

  const directory = useQuery({
    queryKey: ['marketplace', 'saved', slugs],
    queryFn: () => marketplaceApi.listingsBySlug(slugs),
    enabled: slugs.length > 0,
    placeholderData: keepPreviousData,
  });
  const categories = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories, enabled: slugs.length > 0 });
  const properties = useQuery({ queryKey: ['favorites'], queryFn: favoritesApi.list, enabled: isAuthenticated });
  const removeProperty = useMutation({
    mutationFn: favoritesApi.remove,
    onSettled: () => Promise.all([queryClient.invalidateQueries({ queryKey: ['favorites'] }), queryClient.invalidateQueries({ queryKey: ['listings'] })]),
  });

  const remove = (gone: string[]) => {
    const next = readSaved().filter((slug) => !gone.includes(slug));
    writeSaved(next);
    setSlugs(next);
  };

  // Newest save first; a slug the server no longer returns has been taken down or has expired.
  const found = new Map((directory.data ?? []).map((row) => [row.slug, row]));
  const rows = [...slugs].reverse().flatMap((slug) => found.get(slug) ?? []);
  const unavailable = directory.data && !directory.isPlaceholderData ? slugs.filter((slug) => !found.has(slug)) : [];
  const favorites = isAuthenticated ? properties.data ?? [] : [];

  const loading = (slugs.length > 0 && directory.isLoading) || (isAuthenticated && properties.isLoading);
  const nothing = !loading && !directory.error && !properties.error && slugs.length === 0 && favorites.length === 0;

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <h1 className="text-2xl font-extrabold text-brand-ink">Saved listings</h1>
      {slugs.length > 0 && <p className="mt-1 text-sm text-brand-muted">Listings you save from the directory are kept on this device.</p>}

      {loading && <div className="mt-6"><SkeletonGrid count={3} /></div>}

      {nothing && (
        <div className="mt-6">
          <EmptyState title="You haven't saved any listings yet." hint="Tap the heart on a listing to keep it here."
            action={<Link to={MARKETPLACE_ENABLED ? '/directory' : '/browse'} className="inline-block rounded-lg bg-brand-navy px-4 py-2 text-sm font-bold text-white hover:bg-brand-navy-dark">Browse listings</Link>} />
        </div>
      )}

      {directory.error && <div className="mt-6"><ErrorState error={directory.error} onRetry={() => directory.refetch()} /></div>}

      {rows.length > 0 && (
        <section aria-labelledby="saved-directory-h" className="mt-6">
          <h2 id="saved-directory-h" className="mb-4 text-lg font-extrabold text-brand-ink">Businesses, services and more <span className="font-semibold text-brand-muted">({rows.length})</span></h2>
          <ul className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            {rows.map((r) => (
              <ResultCard key={r.slug} heading="h3" href={`/directory/${r.category.slug}/${r.slug}`} title={r.title}
                location={locationOf(r)} facts={factsLine(r, 2)} kicker={r.category.name} price={priceOf(r)} photo={catalogPhoto(r)}
                icon={categoryIcon(categories.data?.find((c) => c.slug === r.category.slug)?.icon)}
                saved={{ on: true, toggle: () => remove([r.slug]), noun: r.category.slug === 'pg-rentals' ? 'property' : 'listing' }} />
            ))}
          </ul>
        </section>
      )}

      {unavailable.length > 0 && (
        <div role="status" className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-hairline bg-brand-surface px-4 py-3 text-sm">
          <span className="text-brand-charcoal">{unavailable.length === 1 ? '1 saved listing is' : `${unavailable.length} saved listings are`} no longer available.</span>
          <button type="button" onClick={() => remove(unavailable)} className="font-bold text-brand-navy hover:underline">Remove from saved</button>
        </div>
      )}

      {properties.error && <div className="mt-6"><ErrorState error={properties.error} onRetry={() => properties.refetch()} /></div>}

      {favorites.length > 0 && (
        <section aria-labelledby="saved-properties-h" className="mt-8">
          <h2 id="saved-properties-h" className="mb-4 text-lg font-extrabold text-brand-ink">Properties <span className="font-semibold text-brand-muted">({favorites.length})</span></h2>
          <ul className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {favorites.map((listing) => (
              <li key={listing.id} className="relative grid">
                <ListingCard listing={listing} />
                <button type="button" aria-label={`Remove saved property: ${listing.title}`} aria-pressed onClick={() => removeProperty.mutate(listing.id)}
                  disabled={removeProperty.isPending} className="absolute right-3 top-3 grid h-10 w-10 place-items-center rounded-xl bg-white shadow disabled:opacity-60">
                  <Heart size={19} className="fill-brand-navy text-brand-navy" aria-hidden />
                </button>
              </li>
            ))}
          </ul>
        </section>
      )}

      {!isAuthenticated && (
        <p className="mt-6 text-sm text-brand-charcoal-soft">
          <Link to="/login" state={{ from: location.pathname }} className="font-bold text-brand-navy hover:underline">Log in</Link> to see properties saved to your account.
        </p>
      )}
    </div>
  );
}
