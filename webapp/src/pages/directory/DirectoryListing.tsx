import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { marketplaceApi } from '@/api/marketplace';
import { ApiException } from '@/api/client';
import { ErrorState } from '@/components/directory/states';
import { AttributeValue } from '@/components/directory/AttributeValue';
import { NotFound } from '@/pages/NotFound';

function freshness(iso: string | null): string | null {
  if (!iso) return null;
  const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000);
  if (days <= 0) return 'Updated today';
  if (days === 1) return 'Updated yesterday';
  return `Updated ${days} days ago`;
}

export function DirectoryListing() {
  const { categorySlug = '', listingSlug = '' } = useParams();

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['marketplace', 'listing', listingSlug],
    queryFn: () => marketplaceApi.listing(listingSlug),
    retry: (count, err) => !(err instanceof ApiException && err.status === 404) && count < 2,
  });

  if (error instanceof ApiException && error.status === 404) return <NotFound />;

  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <nav aria-label="Breadcrumb" className="text-xs text-brand-muted">
        <Link to="/directory" className="hover:text-brand-navy hover:underline">All categories</Link>
        <span aria-hidden> / </span>
        <Link to={`/directory/${categorySlug}`} className="hover:text-brand-navy hover:underline">{data?.category.name ?? categorySlug}</Link>
      </nav>

      {isLoading ? (
        <div aria-busy="true" className="mt-6 animate-pulse space-y-3">
          <span className="sr-only">Loading…</span>
          <div className="h-7 w-2/3 rounded bg-brand-hairline" />
          <div className="h-4 w-1/3 rounded bg-brand-hairline" />
          <div className="h-24 w-full rounded bg-brand-hairline" />
        </div>
      ) : error ? (
        <div className="mt-6"><ErrorState error={error} onRetry={() => refetch()} /></div>
      ) : data ? (
        <article className="mt-4">
          <h1 className="text-2xl font-extrabold text-brand-ink">{data.title}</h1>
          <p className="mt-1 text-sm text-brand-muted">
            {data.category.name}
            {data.locality && ` · ${data.locality.name}`}
            {data.city && `, ${data.city.name}`}
          </p>
          {freshness(data.refreshed_at) && <p className="mt-1 text-xs text-brand-muted">{freshness(data.refreshed_at)}</p>}

          {data.summary && <p className="mt-4 text-brand-charcoal">{data.summary}</p>}

          {data.attributes.length > 0 && (
            <dl className="mt-5 grid grid-cols-1 gap-x-6 gap-y-3 rounded-xl border border-brand-hairline bg-brand-surface p-4 sm:grid-cols-2">
              {data.attributes.map((a) => (
                <div key={a.key}>
                  <dt className="text-xs font-bold text-brand-muted">{a.label}</dt>
                  <dd className="text-sm font-semibold text-brand-ink"><AttributeValue attr={a} /></dd>
                </div>
              ))}
            </dl>
          )}

          {data.description && <p className="mt-5 whitespace-pre-line text-sm leading-relaxed text-brand-charcoal-soft">{data.description}</p>}

          {/* Contact access arrives in a later slice (paid, entitlement-checked). Nothing contact-related is rendered or fetched here. */}
          <div className="mt-6 rounded-xl border border-brand-hairline bg-brand-navy-soft p-4 text-sm text-brand-charcoal">
            Business contact details will be available to members in a later release.
          </div>
        </article>
      ) : null}
    </div>
  );
}
