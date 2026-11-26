import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { marketplaceApi } from '@/api/marketplace';
import { useVendor } from './vendorContext';
import { AuthedImage } from '@/components/AuthedImage';
import { BTN_DANGER, BTN_GHOST, BTN_ORANGE, BTN_PRIMARY, Card, Field, FlagList, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { VendorBanner } from '@/types/marketplace';

const toLocalInput = (d: Date) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);

/**
 * Create a banner, or edit one. Editing a LIVE banner never changes what is running: the change is sent for review and the
 * approved version keeps showing until staff approve it. A rejected edit reopens with the values that were sent, so it can be
 * corrected and resubmitted.
 */
function BannerForm({ vendorId, banner, onDone, onCancel }: { vendorId: number; banner?: VendorBanner; onDone: (live: boolean) => void; onCancel: () => void }) {
  const qc = useQueryClient();
  const live = banner?.status === 'approved';
  const src = banner ? (banner.revision ?? banner) : null;
  const [f, setF] = useState(() => {
    if (src) return { placement: banner?.placement ?? 'home_top', title: src.title, alt_text: src.alt_text, target_url: src.target_url, starts_at: toLocalInput(new Date(src.starts_at)), ends_at: toLocalInput(new Date(src.ends_at)) };
    const start = new Date(Date.now() + 86_400_000);
    return { placement: 'home_top', title: '', alt_text: '', target_url: 'https://', starts_at: toLocalInput(start), ends_at: toLocalInput(new Date(start.getTime() + 14 * 86_400_000)) };
  });
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const categories = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories, staleTime: 300_000 });
  const placements = [
    { value: 'home_hero', label: 'Home page carousel (rotates up to 3)' },
    { value: 'home_top', label: 'Home page strip (single sponsor)' },
    { value: 'browse_top', label: 'Property results (flats, rooms)' },
    ...(categories.data ?? []).map((c) => ({ value: `cat:${c.slug}`, label: `${c.name} listings` })),
  ];

  const save = useMutation({
    mutationFn: () => {
      const form = new FormData();
      if (!live) form.append('placement', f.placement);
      form.append('title', f.title.trim());
      form.append('alt_text', f.alt_text.trim());
      form.append('target_url', f.target_url.trim());
      form.append('starts_at', new Date(f.starts_at).toISOString());
      form.append('ends_at', new Date(f.ends_at).toISOString());
      if (file) form.append('image', file);
      return banner ? vendorApi.updateBanner(vendorId, banner.id, form) : vendorApi.createBanner(vendorId, form);
    },
    onSuccess: async () => { await qc.invalidateQueries({ queryKey: ['vendor'] }); onDone(live); },
    onError: (e) => setError(errText(e)),
  });

  return (
    <Card title={banner ? 'Edit banner' : 'New banner'}>
      <form onSubmit={(e) => { e.preventDefault(); setError(null); save.mutate(); }} className="space-y-4">
        {live && <Notice tone="navy" title="Your live banner keeps running">Changes are reviewed first. Visitors keep seeing the approved version until the new one is approved.</Notice>}
        {banner?.revision?.status === 'rejected' && <Notice tone="red" title="Your last change was not approved">{banner.revision.review_reason} Fix it below and send it again.</Notice>}
        {error && <Notice tone="red">{error}</Notice>}
        <Field label="Show on" htmlFor="nb-placement" hint={live ? 'A live banner stays where it is. To move it, withdraw it and create a new one.' : 'Where visitors will see this banner. The home carousel and category pages rotate up to 3 sponsors; the home strip shows 1.'}>
          <select id="nb-placement" value={f.placement} disabled={live} onChange={(e) => setF({ ...f, placement: e.target.value })} className={INPUT}>
            {placements.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
            {!placements.some((p) => p.value === f.placement) && <option value={f.placement}>{f.placement}</option>}
          </select>
        </Field>
        <Field label="Title" htmlFor="nb-title"><input id="nb-title" required minLength={3} maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className={INPUT} /></Field>
        <Field label="Image description (alt text)" htmlFor="nb-alt" hint="Describe the banner for people who cannot see it. At least 5 characters."><input id="nb-alt" required minLength={5} maxLength={200} value={f.alt_text} onChange={(e) => setF({ ...f, alt_text: e.target.value })} className={INPUT} /></Field>
        <Field label="Link (where the banner goes)" htmlFor="nb-url" hint="A public https:// website. Chat and messaging links are not allowed."><input id="nb-url" type="url" required value={f.target_url} onChange={(e) => setF({ ...f, target_url: e.target.value })} className={INPUT} /></Field>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Starts" htmlFor="nb-start"><input id="nb-start" type="datetime-local" required value={f.starts_at} onChange={(e) => setF({ ...f, starts_at: e.target.value })} className={INPUT} /></Field>
          <Field label="Ends" htmlFor="nb-end" hint="At most 90 days."><input id="nb-end" type="datetime-local" required value={f.ends_at} onChange={(e) => setF({ ...f, ends_at: e.target.value })} className={INPUT} /></Field>
        </div>
        <Field label={banner ? 'Replace the image (optional)' : 'Image'} htmlFor="nb-img" hint={`JPG, PNG or WebP, up to 1 MB. Best at 1900×380 (5:1), the same shape as the home page banner. Width 5–12× the height.${banner ? ' Leave empty to keep the current image.' : ''}`}>
          <input id="nb-img" type="file" required={!banner} accept="image/jpeg,image/png,image/webp" className="block w-full text-sm"
            onChange={(e) => { const x = e.target.files?.[0] ?? null; setFile(x); setPreview(x ? URL.createObjectURL(x) : null); }} />
        </Field>
        {preview && <img src={preview} alt="Preview of the selected banner" className="max-h-24 w-full rounded-lg border border-brand-hairline object-contain" />}
        <div className="flex gap-2">
          <button disabled={save.isPending} className={BTN_PRIMARY}>{save.isPending ? 'Saving…' : live ? 'Send change for review' : banner?.status === 'rejected' ? 'Save changes' : banner ? 'Save changes' : 'Save draft'}</button>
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
  const [editing, setEditing] = useState<VendorBanner | null>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const act = useMutation<unknown, unknown, { kind: 'submit' | 'withdraw' | 'delete' | 'withdraw-change' | 'resume'; id: number }>({
    mutationFn: ({ kind, id }) =>
      kind === 'resume' ? vendorApi.resumeBanner(vendor.id, id) : kind === 'submit' ? vendorApi.submitBanner(vendor.id, id) : kind === 'withdraw' ? vendorApi.withdrawBanner(vendor.id, id)
        : kind === 'withdraw-change' ? vendorApi.withdrawBannerRevision(vendor.id, id) : vendorApi.deleteBanner(vendor.id, id),
    onSuccess: async () => { setMsg(null); await qc.invalidateQueries({ queryKey: ['vendor'] }); },
    onError: (e) => setMsg({ tone: 'red', text: errText(e) }),
  });
  const suspended = vendor.status === 'suspended';

  if (creating) return <BannerForm vendorId={vendor.id} onDone={() => { setCreating(false); setMsg({ tone: 'green', text: 'Banner draft saved. Submit it for review when ready.' }); }} onCancel={() => setCreating(false)} />;
  if (editing) {
    return <BannerForm vendorId={vendor.id} banner={editing} onCancel={() => setEditing(null)}
      onDone={(wasLive) => { setEditing(null); setMsg({ tone: 'green', text: wasLive ? 'Your change is waiting for review. Your live banner is unchanged until it is approved.' : 'Banner saved.' }); }} />;
  }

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
              {b.status === 'paused' && <p className="mt-2 text-sm text-brand-charcoal"><span className="font-bold">Paused by a plan change.</span> It is not showing, but you can still edit it. {b.paused?.edited ? 'You changed it while paused, so it goes back for review when you resume.' : 'Resume it when a slot is free and its dates have not passed.'}</p>}
              {b.review_reason && (b.status === 'rejected' || b.status === 'stopped') && <p className="mt-2 text-sm text-brand-danger"><span className="font-bold">Reviewer:</span> {b.review_reason}</p>}
              <FlagList flags={b.flags} />
              {b.revision?.status === 'pending' && (
                <div className="mt-3 rounded-lg border border-brand-hairline bg-brand-canvas p-3">
                  <p className="text-sm font-bold text-brand-ink">Change waiting for review</p>
                  <p className="text-xs text-brand-muted">Your live banner is unchanged until this is approved. New version: “{b.revision.title}”, {fmtDate(b.revision.starts_at)} → {fmtDate(b.revision.ends_at)}.</p>
                  <AuthedImage path={b.revision.image_url} alt={b.revision.alt_text} className="mt-2 h-16 w-full rounded-lg border border-brand-hairline object-contain" />
                  <FlagList flags={b.revision.flags} />
                </div>
              )}
              {b.revision?.status === 'rejected' && (
                <div className="mt-3"><Notice tone="red" title="Your last change was not approved"><span data-testid="revision-reason">{b.revision.review_reason}</span> Your live banner is unchanged. Edit it to correct and send it again.</Notice></div>
              )}
              <div className="mt-3 flex flex-wrap gap-2">
                {(b.status === 'draft' || b.status === 'rejected' || b.status === 'approved' || b.status === 'paused') && (
                  <button onClick={() => { setMsg(null); setEditing(b); }} disabled={suspended || act.isPending} className={BTN_GHOST}>{b.revision?.status === 'rejected' ? 'Correct and resubmit' : 'Edit'}</button>
                )}
                {b.status === 'paused' && <button onClick={() => act.mutate({ kind: 'resume', id: b.id })} disabled={suspended || act.isPending} className={BTN_PRIMARY}>{b.paused?.edited ? 'Resume (needs review)' : 'Resume'}</button>}
                {b.revision?.status === 'pending' && <button onClick={() => act.mutate({ kind: 'withdraw-change', id: b.id })} disabled={suspended || act.isPending} className={BTN_GHOST}>Withdraw change</button>}
                {b.status === 'draft' && <button onClick={() => act.mutate({ kind: 'submit', id: b.id })} disabled={suspended || act.isPending} className={BTN_PRIMARY}>Submit for review</button>}
                {(b.status === 'draft' || b.status === 'rejected') && <button onClick={() => act.mutate({ kind: 'delete', id: b.id })} disabled={act.isPending} className={BTN_DANGER}>Delete</button>}
                {(b.status === 'pending' || b.status === 'approved' || b.status === 'paused') && <button onClick={() => act.mutate({ kind: 'withdraw', id: b.id })} disabled={act.isPending} className={BTN_GHOST}>{b.status === 'pending' ? 'Withdraw' : 'End campaign'}</button>}
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
