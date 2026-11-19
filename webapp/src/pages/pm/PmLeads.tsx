import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import { leadsApi } from '@/api/leads';
import { conversationsApi } from '@/api/conversations';
import { ApiException } from '@/api/client';

export function PmLeads() {
  const navigate = useNavigate();
  const { data, isLoading } = useQuery({ queryKey: ['leads'], queryFn: leadsApi.list });
  const [error, setError] = useState<string | null>(null);

  const message = useMutation({
    mutationFn: ({ userId, body }: { userId: number; body: string }) => conversationsApi.start(userId, body),
    onSuccess: (conversation) => navigate(`/messages/${conversation.id}`),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Leads &amp; inquiries</h2>
      {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">No inquiries on your properties yet.</p>}
      <div className="space-y-3">
        {data?.map((lead) => (
          <div key={lead.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <div>
                <Link to={`/listings/${lead.listing_id}`} className="font-semibold text-brand-ink hover:underline">
                  {lead.listing_title}
                </Link>
                <p className="text-sm text-brand-muted">
                  {lead.name}
                  {lead.user_id != null && ` (#${lead.user_id})`}
                  {lead.phone ? ` · ${lead.phone}` : ''}
                </p>
              </div>
              <div className="flex items-center gap-2">
                <span className="rounded-full bg-brand-canvas px-3 py-1 text-xs font-bold capitalize text-brand-charcoal-soft">
                  {lead.source}
                </span>
                {lead.user_id != null && (
                  <button
                    onClick={() => {
                      setError(null);
                      message.mutate({ userId: lead.user_id!, body: `Hi ${lead.name}, thanks for your interest in "${lead.listing_title}".` });
                    }}
                    disabled={message.isPending}
                    className="rounded-lg bg-brand-amber px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50"
                  >
                    Message
                  </button>
                )}
              </div>
            </div>
            {lead.message && <p className="mt-2 text-sm text-brand-charcoal-soft">{lead.message}</p>}
            <p className="mt-1 text-xs text-brand-muted">
              {lead.preferred_move_date ? `Preferred move-in ${new Date(lead.preferred_move_date).toLocaleDateString()} · ` : ''}
              {new Date(lead.created_at).toLocaleDateString()}
            </p>
          </div>
        ))}
      </div>
    </div>
  );
}
