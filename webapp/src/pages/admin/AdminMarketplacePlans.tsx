import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { marketplaceAdminApi, type AdminPlan, type AdminPlanInput } from '@/api/marketplaceAdmin';
import { BTN_DANGER, BTN_GHOST, BTN_ORANGE, BTN_PRIMARY, Card, Field, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

interface Draft { code: string; audience: 'customer' | 'vendor'; name: string; duration_days: string; price: string; reveal_limit: string; listing_limit: string; banner_limit: string }

const BLANK: Draft = { code: '', audience: 'vendor', name: '', duration_days: '30', price: '', reveal_limit: '10', listing_limit: '5', banner_limit: '1' };

function toDraft(p: AdminPlan): Draft {
  return {
    code: p.code, audience: p.audience, name: p.name, duration_days: String(p.duration_days), price: (p.price_paise / 100).toFixed(2),
    reveal_limit: String(p.allowances.contact_reveals ?? ''), listing_limit: String(p.allowances.active_listings ?? ''), banner_limit: String(p.allowances.active_banners ?? ''),
  };
}

function toInput(d: Draft, creating: boolean): AdminPlanInput {
  const body: AdminPlanInput = { name: d.name.trim(), duration_days: Number(d.duration_days), price_paise: Math.round(Number(d.price) * 100) };
  if (d.audience === 'customer') body.reveal_limit = Number(d.reveal_limit);
  else { body.listing_limit = Number(d.listing_limit); body.banner_limit = Number(d.banner_limit); }
  if (creating) { body.code = d.code.trim(); body.audience = d.audience; }
  return body;
}

function PlanForm({ initial, editingId, onDone, onCancel }: { initial: Draft; editingId: number | null; onDone: (text: string) => void; onCancel: () => void }) {
  const [d, setD] = useState<Draft>(initial);
  const [err, setErr] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: () => (editingId === null ? marketplaceAdminApi.createPlan(toInput(d, true)) : marketplaceAdminApi.updatePlan(editingId, toInput(d, false))),
    onSuccess: () => onDone(editingId === null ? 'Plan created.' : 'Plan saved. New purchases use the new price and limits; existing access is unchanged.'),
    onError: (e) => setErr(errText(e)),
  });
  const creating = editingId === null;
  const set = (k: keyof Draft) => (e: { target: { value: string } }) => setD({ ...d, [k]: e.target.value });
  const priceOk = Number(d.price) >= 1;

  return (
    <form onSubmit={(e) => { e.preventDefault(); setErr(null); save.mutate(); }} className="space-y-3">
      {err && <Notice tone="red">{err}</Notice>}
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Plan name" htmlFor="pl-name"><input id="pl-name" value={d.name} onChange={set('name')} className={INPUT} maxLength={120} /></Field>
        <Field label="Code" htmlFor="pl-code" hint={creating ? 'Lowercase letters, numbers, - and _. Cannot be changed later.' : 'Fixed once created.'}>
          <input id="pl-code" value={d.code} onChange={set('code')} disabled={!creating} className={INPUT} maxLength={40} />
        </Field>
        <Field label="Audience" htmlFor="pl-aud">
          <select id="pl-aud" value={d.audience} onChange={set('audience')} disabled={!creating} className={INPUT}>
            <option value="vendor">Vendor (businesses)</option><option value="customer">Customer (contact pass)</option>
          </select>
        </Field>
        <Field label="Price (INR)" htmlFor="pl-price" hint="At least ₹1.00"><input id="pl-price" type="number" min={1} step="0.01" value={d.price} onChange={set('price')} className={INPUT} /></Field>
        <Field label="Duration (days)" htmlFor="pl-days" hint="30 = monthly, 90 = quarterly, 365 = yearly"><input id="pl-days" type="number" min={1} max={3650} value={d.duration_days} onChange={set('duration_days')} className={INPUT} /></Field>
        {d.audience === 'customer' ? (
          <Field label="Contact reveals included" htmlFor="pl-rev"><input id="pl-rev" type="number" min={1} value={d.reveal_limit} onChange={set('reveal_limit')} className={INPUT} /></Field>
        ) : (
          <>
            <Field label="Live services allowed" htmlFor="pl-lst"><input id="pl-lst" type="number" min={0} max={1000} value={d.listing_limit} onChange={set('listing_limit')} className={INPUT} /></Field>
            <Field label="Live banners allowed" htmlFor="pl-bnr"><input id="pl-bnr" type="number" min={0} max={50} value={d.banner_limit} onChange={set('banner_limit')} className={INPUT} /></Field>
          </>
        )}
      </div>
      <div className="flex gap-2">
        <button disabled={save.isPending || d.name.trim().length < 3 || !priceOk || (creating && d.code.trim().length < 2)} className={BTN_PRIMARY}>{creating ? 'Create plan' : 'Save plan'}</button>
        <button type="button" onClick={onCancel} className={BTN_GHOST}>Cancel</button>
      </div>
    </form>
  );
}

export function AdminMarketplacePlans() {
  const qc = useQueryClient();
  const plans = useQuery({ queryKey: ['mk-admin', 'plans'], queryFn: marketplaceAdminApi.plans });
  const [form, setForm] = useState<{ id: number | null; draft: Draft } | null>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);
  const refresh = () => qc.invalidateQueries({ queryKey: ['mk-admin', 'plans'] });
  const fail = (e: unknown) => setMsg({ tone: 'red', text: errText(e) });

  const toggle = useMutation({
    mutationFn: (p: AdminPlan) => marketplaceAdminApi.updatePlan(p.id, { is_active: !p.is_active }),
    onSuccess: (p) => { setMsg({ tone: 'green', text: p.is_active ? 'Plan activated. Buyers can now see it.' : 'Plan deactivated. It is hidden from buyers; existing access continues.' }); refresh(); }, onError: fail,
  });
  const del = useMutation({ mutationFn: (p: AdminPlan) => marketplaceAdminApi.deletePlan(p.id), onSuccess: () => { setMsg({ tone: 'green', text: 'Plan deleted.' }); refresh(); }, onError: fail });

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div><h2 className="text-xl font-bold text-brand-ink">Subscription plans</h2><p className="text-sm text-brand-muted">Active plans appear on the vendor pricing page and at checkout. Changes apply to new purchases only.</p></div>
        <button onClick={() => { setMsg(null); setForm({ id: null, draft: BLANK }); }} className={BTN_ORANGE}>New plan</button>
      </div>
      {msg && <div className="mb-4"><Notice tone={msg.tone}>{msg.text}</Notice></div>}
      {form && (
        <div className="mb-4"><Card title={form.id === null ? 'New plan' : 'Edit plan'}>
          <PlanForm key={form.id ?? 'new'} initial={form.draft} editingId={form.id} onCancel={() => setForm(null)} onDone={(t) => { setMsg({ tone: 'green', text: t }); setForm(null); refresh(); }} />
        </Card></div>
      )}
      {plans.isLoading ? <SkeletonGrid count={3} /> : plans.error ? <ErrorState error={plans.error} onRetry={() => plans.refetch()} /> : (plans.data ?? []).length === 0 ? (
        <EmptyState title="No plans yet" hint="Create a plan to let businesses or customers buy access." />
      ) : (
        <ul className="space-y-3">
          {plans.data!.map((p) => (
            <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-hairline bg-brand-surface p-4">
              <div className="min-w-0">
                <p className="font-bold text-brand-ink">{p.name}</p>
                <p className="text-xs text-brand-muted">
                  {p.code} · {p.audience} · {p.price} for {p.duration_days} days · {p.audience === 'customer' ? `${p.allowances.contact_reveals} contact reveals` : `${p.allowances.active_listings} services, ${p.allowances.active_banners} banners`} · {p.orders_count} order(s)
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={p.is_active ? 'active' : 'archived'} label={p.is_active ? 'active' : 'inactive'} />
                <button onClick={() => { setMsg(null); setForm({ id: p.id, draft: toDraft(p) }); }} className={BTN_GHOST}>Edit</button>
                <button onClick={() => { setMsg(null); toggle.mutate(p); }} disabled={toggle.isPending} className={BTN_GHOST}>{p.is_active ? 'Deactivate' : 'Activate'}</button>
                {p.can_delete && <button onClick={() => { if (window.confirm(`Delete "${p.name}"? This cannot be undone.`)) { setMsg(null); del.mutate(p); } }} disabled={del.isPending} className={BTN_DANGER}>Delete</button>}
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
