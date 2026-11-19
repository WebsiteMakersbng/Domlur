import { useQuery } from '@tanstack/react-query';
import { favoritesApi } from '@/api/favorites';
import { ListingCard } from '@/components/ListingCard';

export function Saved() {
  const { data, isLoading } = useQuery({ queryKey: ['favorites'], queryFn: favoritesApi.list });

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <h1 className="mb-6 text-2xl font-extrabold text-brand-ink">Saved listings</h1>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data && data.length === 0 && <p className="text-brand-muted">You haven't saved any listings yet.</p>}
      <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
        {data?.map((listing) => (
          <ListingCard key={listing.id} listing={listing} />
        ))}
      </div>
    </div>
  );
}
