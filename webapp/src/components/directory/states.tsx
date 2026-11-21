import { ApiException } from '@/api/client';

function errorMessage(err: unknown): string {
  if (err instanceof ApiException) return err.message;
  return 'Something went wrong. Please try again.';
}

export function SkeletonGrid({ count = 6 }: { count?: number }) {
  return (
    <div aria-busy="true" aria-live="polite" className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <span className="sr-only">Loading…</span>
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="animate-pulse rounded-xl border border-brand-hairline bg-brand-surface p-4">
          <div className="h-4 w-2/3 rounded bg-brand-hairline" />
          <div className="mt-3 h-3 w-1/3 rounded bg-brand-hairline" />
          <div className="mt-5 h-3 w-full rounded bg-brand-hairline" />
          <div className="mt-2 h-3 w-4/5 rounded bg-brand-hairline" />
        </div>
      ))}
    </div>
  );
}

export function ErrorState({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  return (
    <div role="alert" className="rounded-xl border border-brand-danger/30 bg-brand-danger/5 p-6 text-center">
      <p className="font-semibold text-brand-ink">We couldn&apos;t load this right now.</p>
      <p className="mt-1 text-sm text-brand-muted">{errorMessage(error)}</p>
      <button
        type="button"
        onClick={onRetry}
        className="mt-4 rounded-lg bg-brand-navy px-4 py-2 text-sm font-bold text-white hover:bg-brand-navy-dark focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
      >
        Try again
      </button>
    </div>
  );
}

export function EmptyState({ title, hint, action }: { title: string; hint?: string; action?: React.ReactNode }) {
  return (
    <div className="rounded-xl border border-dashed border-brand-hairline bg-brand-surface p-10 text-center">
      <p className="font-semibold text-brand-ink">{title}</p>
      {hint && <p className="mt-1 text-sm text-brand-muted">{hint}</p>}
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}
