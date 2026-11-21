import { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { marketplaceApi } from '@/api/marketplace';
import { ApiException } from '@/api/client';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import { AttributeValue } from '@/components/directory/AttributeValue';
import type { CatalogFilter } from '@/types/marketplace';
import { NotFound } from '@/pages/NotFound';

const INPUT = 'w-full rounded-lg border border-brand-hairline bg-brand-surface px-3 py-2 text-sm focus:border-brand-navy focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30';

/** Attribute filters live in the URL as a.<key>, a.<key>.min, a.<key>.max so a filtered view is shareable. */
function attrFromParams(params: URLSearchParams, filters: CatalogFilter[]): Record<string, string> {
  const out: Record<string, string> = {};
  for (const f of filters) {
    if (f.type === 'number') {
      const min = params.get(`a.${f.key}.min`);
      const max = params.get(`a.${f.key}.max`);
      if (min) out[`attr[${f.key}][min]`] = min;
      if (max) out[`attr[${f.key}][max]`] = max;
    } else {
      const v = params.get(`a.${f.key}`);
      if (v) out[`attr[${f.key}]`] = v;
    }
  }
  return out;
}

export function DirectoryCategory() {
  const { categorySlug = '' } = useParams();
  const [params, setParams] = useSearchParams();
  const [draftQ, setDraftQ] = useState(params.get('q') ?? '');

  const detail = useQuery({
    queryKey: ['marketplace', 'category', categorySlug],
    queryFn: () => marketplaceApi.category(categorySlug),
    retry: (count, err) => !(err instanceof ApiException && err.status === 404) && count < 2,
  });

  const page = Number(params.get('page') ?? 1) || 1;
  const locality = params.get('locality') ?? '';
  const q = params.get('q') ?? '';
  const sort = (params.get('sort') as 'recent' | 'title' | null) ?? 'recent';
  const filters = detail.data?.filters ?? [];
  const attr = attrFromParams(params, filters);

  const list = useQuery({
    queryKey: ['marketplace', 'listings', categorySlug, { page, locality, q, sort, attr }],
    queryFn: () => marketplaceApi.listings({ category: categorySlug, locality, q, sort, page, attr }),
    enabled: detail.isSuccess,
    placeholderData: (prev) => prev,
  });

  function update(changes: Record<string, string | null>) {
    const next = new URLSearchParams(params);
    for (const [k, v] of Object.entries(changes)) {
      if (v === null || v === '') next.delete(k);
      else next.set(k, v);
    }
    if (!('page' in changes)) next.delete('page');
    setParams(next, { replace: true });
  }

  if (detail.error instanceof ApiException && detail.error.status === 404) return <NotFound />;

  const meta = list.data?.meta;
  const activeCount = [locality, q, ...Object.keys(attr)].filter(Boolean).length;

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <nav aria-label="Breadcrumb" className="text-xs text-brand-muted">
        <Link to="/directory" className="hover:text-brand-navy hover:underline">All categories</Link>
        <span aria-hidden> / </span>
        <span className="text-brand-charcoal">{detail.data?.category.name ?? '…'}</span>
      </nav>
      <h1 className="mt-2 text-2xl font-extrabold text-brand-ink">{detail.data?.category.name ?? 'Loading…'}</h1>
      {detail.data?.category.description && <p className="mt-1 text-sm text-brand-muted">{detail.data.category.description}</p>}

      {detail.error ? (
        <div className="mt-6"><ErrorState error={detail.error} onRetry={() => detail.refetch()} /></div>
      ) : (
        <div className="mt-6 grid gap-6 lg:grid-cols-[260px_1fr]">
          {/* Filters */}
          <form
            aria-label="Filters"
            onSubmit={(e) => { e.preventDefault(); update({ q: draftQ.trim() }); }}
            className="space-y-4 rounded-xl border border-brand-hairline bg-brand-surface p-4 lg:sticky lg:top-32 lg:self-start"
          >
            <div>
              <label htmlFor="dir-q" className="mb-1 block text-xs font-bold text-brand-charcoal">Search</label>
              <div className="flex gap-2">
                <input id="dir-q" type="search" value={draftQ} onChange={(e) => setDraftQ(e.target.value)} placeholder="Name or keyword" className={INPUT} />
                <button type="submit" className="rounded-lg bg-brand-navy px-3 text-sm font-bold text-white hover:bg-brand-navy-dark focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">Go</button>
              </div>
            </div>

            <div>
              <label htmlFor="dir-locality" className="mb-1 block text-xs font-bold text-brand-charcoal">Locality</label>
              <select id="dir-locality" value={locality} onChange={(e) => update({ locality: e.target.value })} className={INPUT}>
                <option value="">All localities</option>
                {detail.data?.localities.map((l) => (
                  <option key={l.slug} value={l.slug}>{l.name} ({l.listing_count})</option>
                ))}
              </select>
            </div>

            {filters.map((f) => (
              <div key={f.key}>
                {f.type === 'number' ? (
                  <fieldset>
                    <legend className="mb-1 text-xs font-bold text-brand-charcoal">{f.label}</legend>
                    <div className="flex gap-2">
                      {(['min', 'max'] as const).map((bound) => {
                        const param = `a.${f.key}.${bound}`;
                        const current = params.get(param) ?? '';
                        return (
                          <input
                            key={`${bound}-${current}`}
                            aria-label={`${f.label} ${bound === 'min' ? 'minimum' : 'maximum'}`}
                            inputMode="numeric"
                            placeholder={bound === 'min' ? 'Min' : 'Max'}
                            defaultValue={current}
                            // Only touch the URL when the value really changed: a plain Tab through the field
                            // must not rewrite the URL or reset pagination to page 1.
                            onBlur={(e) => {
                              const next = e.target.value.replace(/\D/g, '');
                              if (next !== current) update({ [param]: next });
                            }}
                            onKeyDown={(e) => {
                              if (e.key === 'Enter') {
                                e.preventDefault();
                                const next = e.currentTarget.value.replace(/\D/g, '');
                                if (next !== current) update({ [param]: next });
                              }
                            }}
                            className={INPUT}
                          />
                        );
                      })}
                    </div>
                  </fieldset>
                ) : f.type === 'boolean' ? (
                  <label className="flex items-center gap-2 text-sm text-brand-charcoal">
                    <input type="checkbox" checked={params.get(`a.${f.key}`) === 'true'}
                      onChange={(e) => update({ [`a.${f.key}`]: e.target.checked ? 'true' : null })} className="h-4 w-4 accent-brand-navy" />
                    {f.label}
                  </label>
                ) : (
                  <>
                    <label htmlFor={`dir-${f.key}`} className="mb-1 block text-xs font-bold text-brand-charcoal">{f.label}</label>
                    <select id={`dir-${f.key}`} value={params.get(`a.${f.key}`) ?? ''} onChange={(e) => update({ [`a.${f.key}`]: e.target.value })} className={INPUT}>
                      <option value="">Any</option>
                      {(f.options ?? []).map((o) => <option key={o} value={o}>{o}</option>)}
                    </select>
                  </>
                )}
              </div>
            ))}

            {activeCount > 0 && (
              <button type="button" onClick={() => { setDraftQ(''); setParams(new URLSearchParams(), { replace: true }); }}
                className="text-sm font-semibold text-brand-navy hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-navy">
                Clear all filters
              </button>
            )}
          </form>

          {/* Results */}
          <section aria-label="Results">
            <div className="mb-3 flex items-center justify-between gap-3">
              <p aria-live="polite" className="text-sm text-brand-muted">
                {meta ? `${meta.total} ${meta.total === 1 ? 'result' : 'results'}` : 'Loading…'}
              </p>
              <label className="flex items-center gap-2 text-sm text-brand-charcoal">
                Sort
                <select value={sort} onChange={(e) => update({ sort: e.target.value === 'recent' ? null : e.target.value })} className="rounded-lg border border-brand-hairline bg-brand-surface px-2 py-1.5 text-sm">
                  <option value="recent">Newest first</option>
                  <option value="title">Name (A–Z)</option>
                </select>
              </label>
            </div>

            {list.isLoading || detail.isLoading ? (
              <SkeletonGrid />
            ) : list.error ? (
              <ErrorState error={list.error} onRetry={() => list.refetch()} />
            ) : list.data && list.data.data.length === 0 ? (
              <EmptyState
                title={activeCount > 0 ? 'No listings match these filters' : 'No listings here yet'}
                hint={activeCount > 0 ? 'Try removing a filter or searching a different word.' : 'Listings appear here once they are published.'}
                action={activeCount > 0 ? (
                  <button type="button" onClick={() => { setDraftQ(''); setParams(new URLSearchParams(), { replace: true }); }} className="rounded-lg border border-brand-navy px-4 py-2 text-sm font-semibold text-brand-navy hover:bg-brand-navy hover:text-white">Clear filters</button>
                ) : undefined}
              />
            ) : (
              <>
                <ul className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  {list.data?.data.map((l) => (
                    <li key={l.id}>
                      <Link to={`/directory/${l.category.slug}/${l.slug}`}
                        className="flex h-full flex-col gap-2 rounded-xl border border-brand-hairline bg-brand-surface p-4 transition hover:border-brand-amber hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy">
                        <span className="font-bold text-brand-ink">{l.title}</span>
                        {l.locality && <span className="text-xs text-brand-muted">{l.locality.name}{l.city ? `, ${l.city.name}` : ''}</span>}
                        {l.summary && <span className="line-clamp-2 text-sm text-brand-charcoal-soft">{l.summary}</span>}
                        <span className="mt-auto flex flex-wrap gap-1.5 pt-1">
                          {l.attributes.slice(0, 3).map((a) => (
                            <span key={a.key} className="rounded-md bg-brand-navy-soft px-2 py-0.5 text-[11px] font-semibold text-brand-navy"><AttributeValue attr={a} compact /></span>
                          ))}
                        </span>
                      </Link>
                    </li>
                  ))}
                </ul>

                {meta && meta.last_page > 1 && (
                  <nav aria-label="Pagination" className="mt-6 flex items-center justify-between">
                    <button type="button" disabled={meta.page <= 1} onClick={() => update({ page: String(meta.page - 1) })}
                      className="rounded-lg border border-brand-hairline px-4 py-2 text-sm font-semibold text-brand-charcoal hover:bg-brand-canvas disabled:opacity-40">← Previous</button>
                    <span className="text-sm text-brand-muted">Page {meta.page} of {meta.last_page}</span>
                    <button type="button" disabled={meta.page >= meta.last_page} onClick={() => update({ page: String(meta.page + 1) })}
                      className="rounded-lg border border-brand-hairline px-4 py-2 text-sm font-semibold text-brand-charcoal hover:bg-brand-canvas disabled:opacity-40">Next →</button>
                  </nav>
                )}
              </>
            )}
          </section>
        </div>
      )}
    </div>
  );
}
