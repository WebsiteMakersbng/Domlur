import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { marketplaceApi } from '@/api/marketplace';
import { useVendor } from './vendorContext';
import { BTN_GHOST, BTN_ORANGE, BTN_PRIMARY, Card, Field, FlagList, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { CategoryField, VendorListing } from '@/types/marketplace';

type AttrValue = string | number | boolean | string[];

function AttributeInputs({ fields, values, onChange }: { fields: CategoryField[]; values: Record<string, AttrValue>; onChange: (k: string, v: AttrValue | undefined) => void }) {
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      {fields.map((f) => {
        const id = `attr-${f.key}`;
        const val = values[f.key];
        if (f.type === 'boolean') {
          return (
            <label key={f.key} className="flex items-center gap-2 text-sm text-brand-charcoal sm:col-span-2">
              <input type="checkbox" checked={val === true} onChange={(e) => onChange(f.key, e.target.checked)} className="h-4 w-4 accent-brand-navy" />
              {f.label}
            </label>
          );
        }
        if (f.type === 'multiselect') {
          const chosen = Array.isArray(val) ? val : [];
          return (
            <fieldset key={f.key} className="sm:col-span-2">
              <legend className="mb-1 text-xs font-bold text-brand-charcoal">{f.label}{f.is_required && ' *'}</legend>
              <div className="flex flex-wrap gap-3">
                {(f.options ?? []).map((o) => (
                  <label key={o} className="flex items-center gap-1.5 text-sm text-brand-charcoal">
                    <input type="checkbox" checked={chosen.includes(o)} onChange={(e) => {
                      const next = e.target.checked ? [...chosen, o] : chosen.filter((x) => x !== o);
                      onChange(f.key, next.length ? next : undefined);
                    }} className="h-4 w-4 accent-brand-navy" />
                    {o}
                  </label>
                ))}
              </div>
            </fieldset>
          );
        }
        return (
          <Field key={f.key} label={f.label + (f.is_required ? ' *' : '')} htmlFor={id}>
            {f.type === 'select' ? (
              <select id={id} value={typeof val === 'string' ? val : ''} onChange={(e) => onChange(f.key, e.target.value || undefined)} className={INPUT}>
                <option value="">—</option>
                {(f.options ?? []).map((o) => <option key={o} value={o}>{o}</option>)}
              </select>
            ) : (
              <input id={id} type={f.type === 'number' ? 'number' : 'text'} value={val === undefined ? '' : String(val)}
                onChange={(e) => onChange(f.key, e.target.value === '' ? undefined : f.type === 'number' ? Number(e.target.value) : e.target.value)} className={INPUT} />
            )}
          </Field>
        );
      })}
    </div>
  );
}

function ListingForm({ vendorId, defaultCategory, existing, onDone, onCancel }: { vendorId: number; defaultCategory: string; existing?: VendorListing; onDone: (msg: string) => void; onCancel: () => void }) {
  const qc = useQueryClient();
  const categories = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories });
  const [category, setCategory] = useState(existing?.category?.slug ?? defaultCategory);
  const [title, setTitle] = useState(existing?.title ?? '');
  const [summary, setSummary] = useState(existing?.summary ?? '');
  const [description, setDescription] = useState(existing?.description ?? '');
  const [attrs, setAttrs] = useState<Record<string, AttrValue>>((existing?.attributes as Record<string, AttrValue>) ?? {});
  const [error, setError] = useState<string | null>(null);

  const fields = useQuery({ queryKey: ['vendor', 'fields', category], queryFn: () => vendorApi.categoryFields(category), enabled: !!category });

  const save = useMutation({
    mutationFn: () => {
      const body = { title: title.trim(), summary: summary.trim() || null, description: description.trim() || null, attributes: attrs };
      return existing ? vendorApi.updateListing(vendorId, existing.id, body) : vendorApi.createListing(vendorId, { ...body, category });
    },
    onSuccess: async (res) => {
      await qc.invalidateQueries({ queryKey: ['vendor'] });
      onDone('revision_pending' in res && res.revision_pending ? 'Your change is waiting for review. The live listing is unchanged until it is approved.' : existing ? 'Saved.' : 'Draft saved. Submit it when you are ready.');
    },
    onError: (e) => setError(errText(e)),
  });

  const isLive = existing?.status === 'published';
  // A required <select> whose <option>s have not arrived yet fails native validation and swallows the click with no
  // feedback, so the form is only submittable once the category list can actually supply a value. While it cannot, the
  // reason is always stated and a failed load can be retried, so Save is never a dead button with no explanation.
  const categoryReady = categories.data?.some((c) => c.slug === category) ?? false;
  const needsCategory = !existing;
  const saveBlockedReason = !needsCategory ? null
    : categories.isError ? 'We could not load the category list.'
    : categories.isLoading ? 'Loading the category list…'
    : !categoryReady ? 'This category is no longer available. Pick another one.'
    : null;
  const canSave = !save.isPending && !saveBlockedReason;
  return (
    <form onSubmit={(e) => { e.preventDefault(); setError(null); save.mutate(); }} className="space-y-4">
      {isLive && <Notice tone="amber">This service is live. Your changes are reviewed before they replace what customers see.</Notice>}
      {error && <Notice tone="red">{error}</Notice>}
      {categories.isError && (
        <Notice tone="red" title="We could not load the category list.">
          A service needs a category, so it cannot be saved yet.{' '}
          <button type="button" onClick={() => categories.refetch()} className="font-semibold text-brand-navy underline">
            Try again
          </button>
        </Notice>
      )}
      {!existing && (
        <Field label="Category" htmlFor="ls-cat">
          <select id="ls-cat" value={category} onChange={(e) => { setCategory(e.target.value); setAttrs({}); }} className={INPUT} required disabled={categories.isLoading || categories.isError}>
            {categories.isLoading && <option value="">Loading categories…</option>}
            {categories.data?.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}
          </select>
        </Field>
      )}
      <Field label="Title" htmlFor="ls-title"><input id="ls-title" required minLength={3} maxLength={160} value={title} onChange={(e) => setTitle(e.target.value)} className={INPUT} /></Field>
      <Field label="Short summary" htmlFor="ls-sum" hint="Up to 280 characters. No phone numbers, emails or links."><input id="ls-sum" maxLength={280} value={summary} onChange={(e) => setSummary(e.target.value)} className={INPUT} /></Field>
      <Field label="Description" htmlFor="ls-desc"><textarea id="ls-desc" rows={4} value={description} onChange={(e) => setDescription(e.target.value)} className={INPUT} /></Field>
      {fields.isLoading ? <p className="text-sm text-brand-muted">Loading fields…</p> : fields.data && <AttributeInputs fields={fields.data.fields} values={attrs} onChange={(k, v) => setAttrs((a) => { const n = { ...a }; if (v === undefined) delete n[k]; else n[k] = v; return n; })} />}
      <div className="flex flex-wrap items-center gap-2">
        <button disabled={!canSave} aria-describedby={saveBlockedReason ? 'ls-save-blocked' : undefined} className={BTN_PRIMARY}>{save.isPending ? 'Saving…' : isLive ? 'Send change for review' : 'Save'}</button>
        <button type="button" onClick={onCancel} className={BTN_GHOST}>Cancel</button>
        {saveBlockedReason && <p id="ls-save-blocked" className="text-xs text-brand-muted">{saveBlockedReason}{categories.isError && ' Use Try again above.'}</p>}
      </div>
    </form>
  );
}

export function VendorServices() {
  const vendor = useVendor();
  const qc = useQueryClient();
  const list = useQuery({ queryKey: ['vendor', vendor.id, 'listings'], queryFn: () => vendorApi.listings(vendor.id) });
  const [editing, setEditing] = useState<VendorListing | 'new' | null>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const act = useMutation({
    mutationFn: ({ kind, id }: { kind: 'submit' | 'archive' | 'restore' | 'resume'; id: number }) =>
      kind === 'resume' ? vendorApi.resumeListing(vendor.id, id) : kind === 'submit' ? vendorApi.submitListing(vendor.id, id) : kind === 'archive' ? vendorApi.archiveListing(vendor.id, id) : vendorApi.restoreListing(vendor.id, id),
    onSuccess: async () => { setMsg(null); await qc.invalidateQueries({ queryKey: ['vendor'] }); },
    onError: (e) => setMsg({ tone: 'red', text: errText(e) }),
  });

  const suspended = vendor.status === 'suspended';
  const rows = useMemo(() => list.data ?? [], [list.data]);

  if (editing) {
    return (
      <Card title={editing === 'new' ? 'New service' : `Edit: ${editing.title}`}>
        <ListingForm vendorId={vendor.id} defaultCategory={vendor.category?.slug ?? ''} existing={editing === 'new' ? undefined : editing}
          onDone={(t) => { setEditing(null); setMsg({ tone: 'green', text: t }); }} onCancel={() => setEditing(null)} />
      </Card>
    );
  }

  return (
    <div className="space-y-4">
      {msg && <Notice tone={msg.tone}>{msg.text}</Notice>}
      <div className="flex items-center justify-between">
        <p className="text-sm text-brand-muted">Drafts and items waiting for review do not use a live slot.</p>
        <button onClick={() => { setMsg(null); setEditing('new'); }} disabled={suspended} className={BTN_ORANGE}>+ New service</button>
      </div>

      {list.isLoading ? <SkeletonGrid count={3} /> : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} /> : rows.length === 0 ? (
        <EmptyState title="No services yet" hint="Create a draft, then submit it for review." />
      ) : (
        <ul className="space-y-3">
          {rows.map((l) => (
            <li key={l.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <p className="font-bold text-brand-ink">{l.title}</p>
                  <p className="text-xs text-brand-muted">{l.category?.name}</p>
                </div>
                <div className="flex items-center gap-2">
                  {l.has_pending_revision && <StatusBadge status="pending" label="change in review" />}
                  <StatusBadge status={l.status} />
                </div>
              </div>
              {l.summary && <p className="mt-2 text-sm text-brand-charcoal-soft">{l.summary}</p>}
              {l.status === 'paused' && <p className="mt-2 text-sm text-brand-charcoal"><span className="font-bold">Paused by a plan change.</span> It is hidden from the public but you can still edit it. {l.paused?.edited ? 'You changed it while paused, so it goes back for review when you resume.' : 'Resume it when a slot is free.'}</p>}
              {l.review_reason && (l.status === 'rejected' || l.status === 'archived') && <p className="mt-2 text-sm text-brand-danger"><span className="font-bold">Reviewer:</span> {l.review_reason}</p>}
              <FlagList flags={l.flags} />
              <div className="mt-3 flex flex-wrap gap-2">
                {(l.status === 'draft' || l.status === 'rejected' || l.status === 'published' || l.status === 'paused') && <button onClick={() => { setMsg(null); setEditing(l); }} disabled={suspended} className={BTN_GHOST}>Edit</button>}
                {l.status === 'paused' && <button onClick={() => act.mutate({ kind: 'resume', id: l.id })} disabled={suspended || act.isPending} className={BTN_PRIMARY}>{l.paused?.edited ? 'Resume (needs review)' : 'Resume'}</button>}
                {l.status === 'draft' && <button onClick={() => act.mutate({ kind: 'submit', id: l.id })} disabled={suspended || act.isPending} className={BTN_PRIMARY}>Submit for review</button>}
                {l.status === 'pending' && <span className="text-xs text-brand-muted">Waiting for review — editing is locked.</span>}
                {l.status !== 'archived' && <button onClick={() => act.mutate({ kind: 'archive', id: l.id })} disabled={suspended || act.isPending} className={BTN_GHOST}>Archive</button>}
                {l.status === 'archived' && <button onClick={() => act.mutate({ kind: 'restore', id: l.id })} disabled={suspended || act.isPending} className={BTN_GHOST}>Restore as draft</button>}
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
