import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '@/api/admin';
import { ApiException } from '@/api/client';

const ALL_ROLES = ['super_admin', 'moderator', 'property_manager', 'tenant', 'technician', 'user'];

export function AdminUsers() {
  const queryClient = useQueryClient();
  const [roleFilter, setRoleFilter] = useState('');
  const [editingId, setEditingId] = useState<number | null>(null);
  const [editingRoles, setEditingRoles] = useState<string[]>([]);
  const [editDetailsId, setEditDetailsId] = useState<number | null>(null);
  const [editDetailsForm, setEditDetailsForm] = useState({ name: '', phone: '' });
  const [error, setError] = useState<string | null>(null);

  const { data, isLoading } = useQuery({ queryKey: ['admin-users', roleFilter], queryFn: () => adminApi.users(roleFilter || undefined) });

  const updateDetails = useMutation({
    mutationFn: ({ id, input }: { id: number; input: any }) => adminApi.updateUser(id, input),
    onSuccess: () => {
      setEditDetailsId(null);
      queryClient.invalidateQueries({ queryKey: ['admin-users'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const updateRoles = useMutation({
    mutationFn: ({ id, roles }: { id: number; roles: string[] }) => adminApi.updateUserRoles(id, roles),
    onSuccess: () => {
      setEditingId(null);
      queryClient.invalidateQueries({ queryKey: ['admin-users'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const toggleStatus = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'active' | 'suspended' }) => adminApi.updateUserStatus(id, status),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-users'] }),
  });

  function startEditDetails(id: number, name: string, phone: string | null) {
    setEditDetailsId(id);
    setEditDetailsForm({ name, phone: phone || '' });
    setError(null);
  }

  function startEdit(id: number, roles: string[]) {
    setEditingId(id);
    setEditingRoles(roles);
    setError(null);
  }

  return (
    <div>
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-lg font-bold text-brand-ink">Users</h2>
        <select value={roleFilter} onChange={(e) => setRoleFilter(e.target.value)} className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm">
          <option value="">All roles</option>
          {ALL_ROLES.map((r) => (
            <option key={r} value={r}>
              {r.replaceAll('_', ' ')}
            </option>
          ))}
        </select>
      </div>

      {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
      {isLoading && <p className="text-brand-muted">Loading…</p>}

      <div className="space-y-2">
        {data?.map((u) => (
          <div key={u.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div className="min-w-0">
                <p className="font-semibold text-brand-ink">
                  {u.name} <span className="font-normal text-brand-muted">(#{u.id})</span>
                </p>
                <p className="truncate text-sm text-brand-muted">{u.phone ?? u.email}</p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <span
                  className={`rounded-full px-3 py-1 text-xs font-bold ${
                    u.status === 'active' ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-danger/10 text-brand-danger'
                  }`}
                >
                  {u.status}
                </span>
                <button
                  onClick={() => toggleStatus.mutate({ id: u.id, status: u.status === 'active' ? 'suspended' : 'active' })}
                  className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas"
                >
                  {u.status === 'active' ? 'Suspend' : 'Reactivate'}
                </button>
                <button onClick={() => startEditDetails(u.id, u.name, u.phone)} className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas">
                  Edit user
                </button>
                <button onClick={() => startEdit(u.id, u.roles)} className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas">
                  Edit roles
                </button>
              </div>
            </div>

            {editDetailsId === u.id ? (
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  updateDetails.mutate({ id: u.id, input: editDetailsForm });
                }}
                className="mt-3 grid grid-cols-1 gap-2 border-t border-brand-hairline pt-3 sm:grid-cols-3"
              >
                <input required placeholder="Name" value={editDetailsForm.name} onChange={(e) => setEditDetailsForm((f) => ({ ...f, name: e.target.value }))} className="rounded-lg border border-brand-hairline px-3 py-2 text-sm" />
                <input placeholder="Phone" value={editDetailsForm.phone} onChange={(e) => setEditDetailsForm((f) => ({ ...f, phone: e.target.value }))} className="rounded-lg border border-brand-hairline px-3 py-2 text-sm" />
                <div className="flex gap-2">
                  <button disabled={updateDetails.isPending} className="rounded-lg bg-brand-charcoal px-3 py-2 text-sm font-bold text-white disabled:opacity-50">Save</button>
                  <button type="button" onClick={() => setEditDetailsId(null)} className="rounded-lg border border-brand-hairline px-3 py-2 text-sm">Cancel</button>
                </div>
              </form>
            ) : editingId === u.id ? (
              <div className="mt-3 border-t border-brand-hairline pt-3">
                <div className="flex flex-wrap gap-3">
                  {ALL_ROLES.map((role) => (
                    <label key={role} className="flex items-center gap-1.5 text-sm capitalize text-brand-charcoal-soft">
                      <input
                        type="checkbox"
                        checked={editingRoles.includes(role)}
                        onChange={(e) =>
                          setEditingRoles((prev) => (e.target.checked ? [...prev, role] : prev.filter((r) => r !== role)))
                        }
                        className="accent-brand-amber"
                      />
                      {role.replaceAll('_', ' ')}
                    </label>
                  ))}
                </div>
                <div className="mt-2 flex gap-2">
                  <button
                    onClick={() => updateRoles.mutate({ id: u.id, roles: editingRoles })}
                    disabled={updateRoles.isPending || editingRoles.length === 0}
                    className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                  >
                    Save
                  </button>
                  <button onClick={() => setEditingId(null)} className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm">
                    Cancel
                  </button>
                </div>
              </div>
            ) : (
              <p className="mt-2 text-xs capitalize text-brand-muted">{u.roles.join(', ').replaceAll('_', ' ')}</p>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
