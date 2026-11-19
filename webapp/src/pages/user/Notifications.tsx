import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { notificationsApi } from '@/api/notifications';

export function Notifications() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['notifications'], queryFn: notificationsApi.list });

  const markRead = useMutation({
    mutationFn: (id: number) => notificationsApi.markRead(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['notifications'] }),
  });

  return (
    <div className="mx-auto max-w-2xl px-4 py-8">
      <h1 className="mb-6 text-2xl font-extrabold text-brand-ink">Notifications</h1>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data && data.length === 0 && <p className="text-brand-muted">You're all caught up.</p>}
      <div className="space-y-2">
        {data?.map((n) => (
          <button
            key={n.id}
            onClick={() => !n.is_read && markRead.mutate(n.id)}
            className={`w-full rounded-xl border p-4 text-left ${
              n.is_read ? 'border-brand-hairline bg-brand-surface' : 'border-brand-amber bg-brand-amber-soft'
            }`}
          >
            <div className="flex items-center justify-between">
              <span className="font-semibold text-brand-ink">{n.title}</span>
              <span className="text-xs text-brand-muted">{new Date(n.created_at).toLocaleDateString()}</span>
            </div>
            <p className="mt-1 text-sm text-brand-charcoal-soft">{n.message}</p>
          </button>
        ))}
      </div>
    </div>
  );
}
