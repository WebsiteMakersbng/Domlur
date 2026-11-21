import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { marketplaceApi } from '@/api/marketplace';
import { categoryIcon } from '@/lib/categoryIcons';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

export function DirectoryHome() {
  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['marketplace', 'categories'],
    queryFn: marketplaceApi.categories,
  });

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <h1 className="text-2xl font-extrabold text-brand-ink">All categories</h1>
      <p className="mt-1 text-sm text-brand-muted">Browse local businesses and services. Counts show live listings only.</p>

      <div className="mt-6">
        {isLoading ? (
          <SkeletonGrid count={8} />
        ) : error ? (
          <ErrorState error={error} onRetry={() => refetch()} />
        ) : !data || data.length === 0 ? (
          <EmptyState title="No categories yet" hint="Check back soon." />
        ) : (
          <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            {data.map((c) => {
              const Icon = categoryIcon(c.icon);
              return (
                <li key={c.slug}>
                  <Link
                    to={`/directory/${c.slug}`}
                    className="group flex h-full flex-col gap-2 rounded-xl border border-brand-hairline bg-brand-surface p-4 transition hover:border-brand-amber hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
                  >
                    <Icon className="h-8 w-8 text-brand-navy group-hover:text-brand-amber" strokeWidth={1.5} aria-hidden />
                    <span className="font-bold text-brand-ink">{c.name}</span>
                    {c.description && <span className="text-xs text-brand-muted">{c.description}</span>}
                    <span className="mt-auto text-xs font-semibold text-brand-navy">
                      {c.listing_count === 0 ? 'No listings yet' : `${c.listing_count} ${c.listing_count === 1 ? 'listing' : 'listings'}`}
                    </span>
                  </Link>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </div>
  );
}
