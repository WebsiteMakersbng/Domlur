import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { useVendor } from './vendorContext';
import { AuthedImage } from '@/components/AuthedImage';
import { BTN_DANGER, BTN_GHOST, BTN_ORANGE, BTN_PRIMARY, Card, Field, FlagList, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

const toLocalInput = (d: Date) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);

function NewBanner({ vendorId, onDone, onCancel }: { vendorId: number; onDone: () => void; onCancel: () => void }) {
  const qc = useQueryClient();
  const [f, setF] = useState(() => {
    const start = new Date(Date.now() + 86_400_000);
    return { title: '', alt_text: '', target_url: 'https://', starts_at: toLocalInput(start), ends_at: toLocalInput(new Date(start.getTime() + 14 * 86_400_000)) };
  });
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const save = useMutation({
    mutationFn: () => {
      const form = new FormData();
      form.append('title', f.title.trim());
      form.append('alt_text', f.alt_text.trim());
      form.append('target_url', f.target_url.trim());
      form.append('starts_at', new Date(f.starts_at).toISOString());
      form.append('ends_at', new Date(f.ends_at).toISOString());
      if (file) form.append('image', file);
      return vendorApi.createBanner(vendorId, form);
    },
    onSuccess: async () => { await qc.invalidateQueries({ queryKey: ['vendor'] }); onDone(); },
    onError: (e) => setError(errText(e)),
  });

  return (
    <Card title="New banner">
      <form onSubmit={(e) => { e.preventDefault(); setError(null); save.mutate(); }} className="space-y-4">
        {error && <Notice tone="red">{error}</Notice>}
        <Field label="Title" htmlFor="nb-title"><input id="nb-title" required minLength={3} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={INPUT} /></Field>
        <Field label="Image description (alt text)" htmlFor="nb-alt" hint="Describe the banner for people who cannot see it. At least 5 characters."><input id="nb-alt" required minLength={5} maxLength={200} value={f.alt_text} onChange={(e) => setF({ ...f, alt_text: e.target.value })} className={INPUT} /></Field>
        <Field label="Link (where the banner goes)" htmlFor="nb-url" hint="A public https:// website. Chat and messaging links are not allowed."><input id="nb-url" type="url" required value={f.target_url} onChange={(e) => setF({ ...f, target_url: e.target.value })} className={INPUT} /></Field>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Starts" htmlFor="nb-start"><input id="nb-start" type="datetime-local" required value={f.starts_at} onChange={(e) => setF({ ...f, starts_at: e.target.value })} className={INPUT} /></Field>
          <Field label="Ends" htmlFor="nb-end" hint="At most 90 days."><input id="nb-end" type="datetime-local" required value={f.ends_at} onChange={(e) => setF({ ...f, ends_at: e.target.value })} className={INPUT} /></Field>
        </div>
        <Field label="Image" htmlFor="nb-img" hint="JPG, PNG or WebP, up to 1 MB. A wide strip about 970×90 (width 5–12× the height).">
          <input id="nb-img" type="file" required accept="image/jpeg,image/png,image/webp" className="block w-full text-sm"
            onChange={(e) => { const x = e.target.files?.[0] ?? null; setFile(x); setPreview(x ? URL.createObjectURL(x) : null); }} />
        </Field>
        {preview && <img src={preview} alt="Preview of the selected banner" className="max-h-24 w-full rounded-lg border border-brand-hairline object-contain" />}
        <div className="flex gap-2">
          <button disabled={save.isPending} className={BTN_PRIMARY}>{save.isPending ? 'Uploading…' : 'Save draft'}</button>
          <button type="button" onClick={onCancel} className={BTN_GHOST}>Cancel</button>
        </div>
      </form>
    </Card>
  );
}

export function VendorBanners() {
  const vendor = useVendor();
  const qc = useQueryClient();
  const list = useQuery({ queryKey: ['vendor', vendor.id, 'banners'], queryFn: () => vendorApi.banners(vendor.id) });
  const [creating, setCreating] = useState(false);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const act = useMutation<unknown, unknown, { kind: 'submit' | 'withdraw' | 'delete'; id: number }>({
    mutationFn: ({ kind, id }) =>
      kind === 'submit' ? vendorApi.submitBanner(vendor.id, id) : kind === 'withdraw' ? vendorApi.withdrawBanner(vendor.id, id) : vendorApi.deleteBanner(vendor.id, id),
    onSuccess: async () => { setMsg(null); await qc.invalidateQueries({ queryKey: ['vendor'] }); },
    onError: (e) => setMsg({ tone: 'red', text: errText(e) }),
  });
  const suspended = vendor.status === 'suspended';

  if (creating) return <NewBanner vendorId={vendor.id} onDone={() => { setCreating(false); setMsg({ tone: 'green', text: 'Banner draft saved. Submit it for review when ready.' }); }} onCancel={() => setCreating(false)} />;

  return (
    <div className="space-y-4">
      {msg && <Notice tone={msg.tone}>{msg.text}</Notice>}
      <div className="flex items-center justify-between gap-3">
        <p className="text-sm text-brand-muted">Banners are reviewed before they run and are marked “Sponsored” on the site.</p>
        <button onClick={() => { setMsg(null); setCreating(true); }} disabled={suspended} className={BTN_ORANGE}>+ New banner</button>
      </div>

      {list.isLoading ? <SkeletonGrid count={2} /> : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} /> : (list.data ?? []).length === 0 ? (
        <EmptyState title="No banners yet" hint="Create a draft banner, then submit it for review." />
      ) : (
        <ul className="space-y-3">
          {list.data!.map((b) => (
            <li key={b.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
              <AuthedImage path={b.image_url} alt={b.alt_text} className="mb-3 h-20 w-full rounded-lg border border-brand-hairline object-contain" />
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0"><p className="font-bold text-brand-ink">{b.title}</p><p className="text-xs text-brand-muted">{fmtDate(b.starts_at)} → {fmtDate(b.ends_at)}</p></div>
                <StatusBadge status={b.status} />
              </div>
              {b.review_reason && (b.status === 'rejected' || b.status === 'stopped') && <p className="mt-2 text-sm text-brand-danger"><span className="font-bold">Reviewer:</span> {b.review_reason}</p>}
              <FlagList flags={b.flags} />
              <div className="mt-3 flex flex-wrap gap-2">
                {b.status === 'draft' && <button onClick={() => act.mutate({ kind: 'submit', id: b.id })} disabled={suspended || act.isPending} className={BTN_PRIMARY}>Submit for review</button>}
                {(b.status === 'draft' || b.status === 'rejected') && <button onClick={() => act.mutate({ kind: 'delete', id: b.id })} disabled={act.isPending} className={BTN_DANGER}>Delete</button>}
                {(b.status === 'pending' || b.status === 'approved') && <button onClick={() => act.mutate({ kind: 'withdraw', id: b.id })} disabled={act.isPending} className={BTN_GHOST}>{b.status === 'pending' ? 'Withdraw' : 'End campaign'}</button>}
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
