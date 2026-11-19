import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { techJobsApi } from '@/api/techJobs';
import { useTechAuth } from '@/auth/TechAuthContext';

const STATUS_COLORS: Record<string, string> = {
  assigned: 'bg-brand-amber-soft text-brand-amber-dark',
  accepted: 'bg-brand-amber-soft text-brand-amber-dark',
  in_progress: 'bg-brand-type-flat/10 text-brand-type-flat',
  waiting_parts: 'bg-brand-danger/10 text-brand-danger',
  completed: 'bg-brand-success/10 text-brand-success',
  closed: 'bg-brand-canvas text-brand-muted',
};

export function TechJobs() {
  const { technician } = useTechAuth();
  const { data, isLoading } = useQuery({ queryKey: ['tech-maintenance-tickets'], queryFn: techJobsApi.list });

  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <div className="mb-6 flex items-center justify-between">
        <h1 className="text-2xl font-extrabold text-brand-ink">My jobs</h1>
        {technician && (
          <p className="text-sm text-brand-muted">
            {technician.jobs_completed_count} job{technician.jobs_completed_count === 1 ? '' : 's'} completed
            {technician.average_rating !== null && <> · {technician.average_rating.toFixed(1)} ★ avg rating</>}
          </p>
        )}
      </div>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">No jobs assigned to you yet.</p>}
      <div className="space-y-3">
        {data?.map((t) => (
          <Link
            key={t.id}
            to={`/tech/jobs/${t.id}`}
            className="flex items-center justify-between rounded-xl border border-brand-hairline bg-brand-surface p-4 hover:shadow-md"
          >
            <div>
              <p className="font-semibold capitalize text-brand-ink">{t.category}</p>
              <p className="text-sm text-brand-muted">{t.listing_title}</p>
            </div>
            <span className={`rounded-full px-3 py-1 text-xs font-bold capitalize ${STATUS_COLORS[t.status] ?? ''}`}>
              {t.status.replaceAll('_', ' ')}
            </span>
          </Link>
        ))}
      </div>
    </div>
  );
}
