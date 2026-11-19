import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { leadsApi } from '@/api/leads';

export function Interested() {
  const { data, isLoading } = useQuery({ queryKey: ['leads', 'mine'], queryFn: leadsApi.mine });

  return (
    <div className="mx-auto max-w-2xl px-4 py-8">
      <h1 className="mb-6 text-2xl font-extrabold text-brand-ink">Properties I'm interested in</h1>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">You haven't expressed interest in any listings yet.</p>}
      <div className="space-y-3">
        {data?.map((lead) => (
          <div key={lead.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <Link to={`/listings/${lead.listing_id}`} className="font-semibold text-brand-ink hover:underline">
                {lead.listing_title}
              </Link>
              <span className="text-xs text-brand-muted">{new Date(lead.created_at).toLocaleDateString()}</span>
            </div>
            {lead.message && <p className="mt-1 text-sm text-brand-charcoal-soft">{lead.message}</p>}
          </div>
        ))}
      </div>
    </div>
  );
}
