import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { BTN_GHOST, BTN_PRIMARY, Card, Notice } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import type { PlanTransition, TransitionKind } from '@/types/marketplace';

function Picker({ title, kind, limit, chosen, toggle, disabled }: { title: string; kind: TransitionKind; limit: number; chosen: Set<number>; toggle: (id: number) => void; disabled: boolean }) {
  if (kind.live === 0 && limit > 0) return null;
  return (
    <fieldset className="mt-4">
      <legend className="text-sm font-bold text-brand-ink">{title}: your new plan keeps {limit}</legend>
      {limit === 0 ? (
        <p className="mt-1 text-sm text-brand-charcoal">The new plan has no live slots for {title.toLowerCase()}, so {kind.live === 1 ? 'your live one' : 'all your live ones'} will pause. You can still edit {kind.live === 1 ? 'it' : 'them'}.</p>
      ) : kind.live <= limit ? (
        <p className="mt-1 text-sm text-brand-charcoal">All {kind.live} live will stay live.</p>
      ) : (
        <>
          <p className="mt-1 text-xs text-brand-muted">Choose up to {limit}. {chosen.size} chosen. Items you do not choose are filled in automatically (oldest approved first).</p>
          <ul className="mt-2 space-y-1">
            {kind.items.map((i) => {
              const picked = chosen.has(i.id);
              const full = chosen.size >= limit && !picked;
              return (
                <li key={i.id} className="flex items-center justify-between gap-3 rounded-lg border border-brand-hairline px-3 py-2 text-sm">
                  <label className="flex min-w-0 items-center gap-2">
                    <input type="checkbox" checked={picked} disabled={disabled || full} onChange={() => toggle(i.id)} />
                    <span className="truncate font-semibold text-brand-ink">{i.title}</span>
                  </label>
                  <span className={`shrink-0 text-xs font-bold ${i.will_keep ? 'text-brand-success' : 'text-brand-amber'}`}>{i.will_keep ? 'Stays live' : 'Will pause'}</span>
                </li>
              );
            })}
          </ul>
        </>
      )}
    </fieldset>
  );
}

/** Shown while a lower-limit plan window is scheduled: what will pause, and what to keep. Server applies it when the window starts. */
export function PlanChangeCard({ vendorId, isOwner }: { vendorId: number; isOwner: boolean }) {
  const q = useQuery({ queryKey: ['vendor', vendorId, 'plan-transition'], queryFn: () => vendorApi.planTransition(vendorId) });
  const t = q.data?.transition ?? null;
  const [msg, setMsg] = useState<Msg | null>(null); // lives here: the form below is re-keyed (remounted) when the saved choice changes
  if (q.isLoading || !t) return null;
  // Re-keyed when the saved choice changes so the checkboxes start from what the server holds.
  return <ChangeForm key={`${t.listings.selected.join(',')}|${t.banners.selected.join(',')}`} vendorId={vendorId} isOwner={isOwner} t={t} msg={msg} setMsg={setMsg} />;
}

type Msg = { tone: 'green' | 'red'; text: string };

function ChangeForm({ vendorId, isOwner, t, msg, setMsg }: { vendorId: number; isOwner: boolean; t: PlanTransition; msg: Msg | null; setMsg: (m: Msg | null) => void }) {
  const qc = useQueryClient();
  const [listings, setListings] = useState<Set<number>>(new Set(t.listings.selected));
  const [banners, setBanners] = useState<Set<number>>(new Set(t.banners.selected));

  const done = async (text: string) => { setMsg({ tone: 'green', text }); await qc.invalidateQueries({ queryKey: ['vendor', vendorId] }); };
  const save = useMutation({ mutationFn: () => vendorApi.saveTransitionSelection(vendorId, { listing_ids: [...listings], banner_ids: [...banners] }), onSuccess: () => done('Your choice is saved. It applies when the new plan starts.'), onError: (e) => setMsg({ tone: 'red', text: errText(e) }) });
  const clear = useMutation({ mutationFn: () => vendorApi.clearTransitionSelection(vendorId), onSuccess: () => done('Choice cleared. The oldest approved items will be kept.'), onError: (e) => setMsg({ tone: 'red', text: errText(e) }) });

  const flip = (set: Set<number>, id: number) => { const n = new Set(set); if (n.has(id)) n.delete(id); else n.add(id); return n; };
  const pauses = t.listings.will_pause + t.banners.will_pause;

  return (
    <Card title="Upcoming plan change">
      <p className="text-sm text-brand-charcoal">
        A smaller plan starts <strong>{fmtDate(t.starts_at)}</strong>: {t.to.listings} live services and {t.to.banners} banner{t.to.banners === 1 ? '' : 's'} (you have {t.from.listings} and {t.from.banners} now).
      </p>
      {pauses === 0 ? (
        <div className="mt-3"><Notice tone="green">Everything you have live fits the new plan, so nothing will pause.</Notice></div>
      ) : (
        <div className="mt-3"><Notice tone="amber" title={`${pauses} item${pauses === 1 ? '' : 's'} will pause when it starts`}>Paused items are hidden from the public, stay editable, and can be resumed when a slot is free. {t.fallback}</Notice></div>
      )}
      {msg && <div className="mt-3"><Notice tone={msg.tone}>{msg.text}</Notice></div>}
      <Picker title="Services" kind={t.listings} limit={t.to.listings} chosen={listings} toggle={(id) => setListings((s) => flip(s, id))} disabled={!isOwner} />
      <Picker title="Banners" kind={t.banners} limit={t.to.banners} chosen={banners} toggle={(id) => setBanners((s) => flip(s, id))} disabled={!isOwner} />
      {!isOwner && <p className="mt-3 text-xs text-brand-muted">Only the business owner can choose what to keep.</p>}
      {isOwner && t.needs_choice && (
        <div className="mt-4 flex flex-wrap gap-2">
          <button type="button" className={BTN_PRIMARY} disabled={save.isPending} onClick={() => { setMsg(null); save.mutate(); }}>{save.isPending ? 'Saving…' : 'Save my choice'}</button>
          {t.selection_saved && <button type="button" className={BTN_GHOST} disabled={clear.isPending} onClick={() => { setMsg(null); clear.mutate(); }}>Use the automatic choice</button>}
        </div>
      )}
    </Card>
  );
}
