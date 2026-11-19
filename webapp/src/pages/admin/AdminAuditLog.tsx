import { useQuery } from '@tanstack/react-query';
import { adminApi } from '@/api/admin';

export function AdminAuditLog() {
  const { data, isLoading } = useQuery({ queryKey: ['admin-audit-log'], queryFn: adminApi.auditLog });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Audit log</h2>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">No activity recorded yet.</p>}

      <div className="overflow-x-auto rounded-2xl border border-brand-hairline bg-brand-surface">
        <table className="w-full text-sm">
          <thead>
            <tr className="border-b border-brand-hairline text-left text-brand-muted">
              <th className="px-4 py-2 font-semibold">When</th>
              <th className="px-4 py-2 font-semibold">Actor</th>
              <th className="px-4 py-2 font-semibold">Action</th>
              <th className="px-4 py-2 font-semibold">Target</th>
              <th className="px-4 py-2 font-semibold">Details</th>
            </tr>
          </thead>
          <tbody>
            {data?.map((entry) => (
              <tr key={entry.id} className="border-b border-brand-hairline last:border-0">
                <td className="px-4 py-2 text-xs text-brand-muted">{new Date(entry.created_at).toLocaleString()}</td>
                <td className="px-4 py-2 font-semibold text-brand-ink">{entry.actor_name}</td>
                <td className="px-4 py-2 text-brand-charcoal-soft">{entry.action}</td>
                <td className="px-4 py-2 text-brand-muted">
                  {entry.auditable_type ? `${entry.auditable_type} #${entry.auditable_id}` : '—'}
                </td>
                <td className="px-4 py-2 font-mono text-xs text-brand-muted">
                  {entry.metadata ? JSON.stringify(entry.metadata) : '—'}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
