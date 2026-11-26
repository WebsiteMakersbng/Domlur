import { useEffect, useMemo, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { marketplaceApi } from '@/api/marketplace';
import { referenceApi } from '@/api/reference';
import { AuthedImage } from '@/components/AuthedImage';
import { PhotoGalleryField } from '@/components/listing/PhotoGalleryField';
import { galleryFrom, galleryPayload, revokePreviews, videoFrom, videoPayload, type GalleryItem, type VideoChoice } from '@/lib/photoGallery';
import { VideoField } from '@/components/listing/VideoField';
import { ListingPinPicker, type Pin } from '@/components/listing/ListingPinPicker';
import { useVendor } from './vendorContext';
import { BTN_DANGER, BTN_GHOST, BTN_ORANGE, BTN_PRIMARY, Card, Field, FlagList, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { CategoryField, VendorListing } from '@/types/marketplace';
import { fieldApplies, pruneHidden, type AttrValue } from '@/lib/postFields';

function AttributeInputs({ fields, values, onChange }: { fields: CategoryField[]; values: Record<string, AttrValue>; onChange: (k: string, v: AttrValue | undefined) => void }) {
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      {/* Only the fields that apply to the chosen type (e.g. no BHK for a plot). */}
      {fields.filter((f) => fieldApplies(f, values)).map((f) => {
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
          <Field key={f.key} label={f.label + (f.unit ? ` (${f.unit})` : '') + (f.is_required ? ' *' : '')} htmlFor={id}>
            {f.type === 'select' ? (
              <select id={id} required={f.is_required} value={typeof val === 'string' ? val : ''} onChange={(e) => onChange(f.key, e.target.value || undefined)} className={INPUT}>
                <option value="">—</option>
                {(f.options ?? []).map((o) => <option key={o} value={o}>{o}</option>)}
              </select>
            ) : (
              <input id={id} type={f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text'} required={f.is_required} maxLength={f.type === 'text' ? 200 : undefined} value={val === undefined ? '' : String(val)}
                onChange={(e) => onChange(f.key, e.target.value === '' ? undefined : f.type === 'number' ? Number(e.target.value) : e.target.value)} className={INPUT} />
            )}
          </Field>
        );
      })}
    </div>
  );
}

type Done = (tone: 'green' | 'red', msg: string) => void;

function ListingForm({ vendorId, defaultCategory, existing, editingRevision = false, onDone, onCancel }: { vendorId: number; defaultCategory: string; existing?: VendorListing; editingRevision?: boolean; onDone: Done; onCancel: () => void }) {
  const qc = useQueryClient();
  const { locality: businessLocality, status: vendorStatus, plan_state: planState } = useVendor();
  const categories = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories });
  const localities = useQuery({ queryKey: ['localities'], queryFn: () => referenceApi.localities(), enabled: Boolean(businessLocality) });
  const initialLocalityId = existing ? existing.locality_id ?? undefined : businessLocality?.id;
  const [category, setCategory] = useState(existing?.category?.slug ?? defaultCategory);
  const [title, setTitle] = useState(existing?.title ?? '');
  const [summary, setSummary] = useState(existing?.summary ?? '');
  const [description, setDescription] = useState(existing?.description ?? '');
  const [localityId, setLocalityId] = useState(initialLocalityId);
  const initialPin: Pin | null = existing?.lat != null && existing?.lng != null ? { lat: Number(existing.lat), lng: Number(existing.lng) } : null;
  const [pin, setPin] = useState<Pin | null>(initialPin);
  const [attrs, setAttrs] = useState<Record<string, AttrValue>>((existing?.attributes as Record<string, AttrValue>) ?? {});
  const originalPhotos = existing?.photo_urls ?? (existing?.photo_url ? [existing.photo_url] : []);
  const [photos, setPhotos] = useState<GalleryItem[]>(() => galleryFrom(originalPhotos));
  const [photoErrors, setPhotoErrors] = useState<string[]>([]);
  const [video, setVideo] = useState<VideoChoice>(() => videoFrom(existing?.video_url));
  const videoRef = useRef(video);
  useEffect(() => { videoRef.current = video; }, [video]);
  useEffect(() => () => { if (videoRef.current.kind === 'new') URL.revokeObjectURL(videoRef.current.src); }, []);
  // Free the previews of picked files when the form closes.
  const photosRef = useRef(photos);
  useEffect(() => { photosRef.current = photos; }, [photos]);
  useEffect(() => () => revokePreviews(photosRef.current), []);
  const [error, setError] = useState<string | null>(null);

  const fields = useQuery({ queryKey: ['vendor', 'fields', category], queryFn: () => vendorApi.categoryFields(category), enabled: !!category });
  const cityId = localities.data?.find((item) => item.id === businessLocality?.id)?.city_id;
  const cityLocalities = cityId === undefined ? [] : (localities.data ?? []).filter((item) => item.city_id === cityId);
  const hasCurrentLocality = cityLocalities.some((item) => item.id === initialLocalityId);

  const save = useMutation({
    mutationFn: async ({ andSubmit }: { andSubmit: boolean }) => {
      const body = {
        title: title.trim(), summary: summary.trim() || null, description: description.trim() || null, attributes: pruneHidden(fields.data?.fields ?? [], attrs),
        ...(!existing || localityId !== initialLocalityId ? { locality_id: localityId } : {}),
        // Only send the pin when it changed, so a text-only edit never touches it.
        ...(pin && (pin.lat !== initialPin?.lat || pin.lng !== initialPin?.lng) ? { lat: pin.lat, lng: pin.lng } : {}),
        ...(!pin && initialPin ? { clear_location: true } : {}),
      };
      const gallery = galleryPayload(photos, originalPhotos.length);
      const res = existing
        ? await vendorApi.updateListing(vendorId, existing.id, body, { photos: gallery.files, keep: gallery.changed ? gallery.order : undefined, ...videoPayload(video, !!existing.video_url) })
        : await vendorApi.createListing(vendorId, { ...body, category }, { photos: gallery.files, ...videoPayload(video, false) });
      if (!andSubmit) return { res, submitError: null };
      try {
        await vendorApi.submitListing(vendorId, res.id);
        return { res, submitError: null };
      } catch (e) {
        // The draft itself is saved; only the submission failed (for example no free slot).
        return { res, submitError: errText(e) };
      }
    },
    onSuccess: async ({ res, submitError }, { andSubmit }) => {
      await qc.invalidateQueries({ queryKey: ['vendor'] });
      if (andSubmit) {
        onDone(submitError ? 'red' : 'green', submitError ? `Saved as a draft, but it could not be submitted: ${submitError}` : 'Saved and submitted for review. We will let you know once it is checked.');
        return;
      }
      onDone('green', 'revision_pending' in res && res.revision_pending ? 'Your change is waiting for review. The live listing is unchanged until it is approved.'
        : !existing ? 'Draft saved. Submit it when you are ready.'
        : existing.status === 'rejected' ? 'Saved as a draft. Submit it for review when you are ready.'
        : 'Saved.');
    },
    onError: (e) => setError(errText(e)),
  });

  const isLive = existing?.status === 'published';
  // A draft (new, draft or sent back) can be saved and submitted in one step once the business may publish.
  const canSubmitNow = vendorStatus === 'verified' && planState === 'active' && (!existing || existing.status === 'draft' || existing.status === 'rejected');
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
    <form onSubmit={(e) => {
      e.preventDefault();
      if (!canSave) return;
      setError(null);
      const submitter = (e.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null;
      save.mutate({ andSubmit: submitter?.value === 'submit' });
    }} className="space-y-4">
      {isLive && <Notice tone="amber">This service is live. Your changes are reviewed before they replace what customers see.</Notice>}
      {editingRevision && <Notice tone="navy">You are editing your change that is waiting for review. Saving replaces that change; the live listing stays as it is until staff approve.</Notice>}
      {existing?.status === 'rejected' && existing.review_reason && <Notice tone="red" title="Reviewer's note">{existing.review_reason}</Notice>}
      {existing?.status === 'paused' && <Notice tone="amber">This service is paused. If you change it now, it goes back for review when you resume it.</Notice>}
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
      {cityLocalities.length > 0 ? (
        <Field label="Locality" htmlFor="ls-locality">
          <select id="ls-locality" value={localityId ?? ''} onChange={(e) => setLocalityId(e.target.value ? Number(e.target.value) : undefined)} className={INPUT}>
            {!hasCurrentLocality && <option value={initialLocalityId ?? ''}>{localities.data?.find((item) => item.id === initialLocalityId)?.name ?? 'Keep current locality'}</option>}
            {cityLocalities.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select>
        </Field>
      ) : businessLocality && !existing && <p className="text-sm text-brand-charcoal">Locality: {businessLocality.name} (from your business profile)</p>}
      <ListingPinPicker value={pin} onChange={setPin} id="ls-pin"
        area={(() => { const l = localities.data?.find((item) => item.id === localityId); return l?.lat != null && l?.lng != null ? { lat: Number(l.lat), lng: Number(l.lng) } : null; })()} />
      <Field label="Short summary" htmlFor="ls-sum" hint="Up to 280 characters. No phone numbers, emails or links."><input id="ls-sum" maxLength={280} value={summary} onChange={(e) => setSummary(e.target.value)} className={INPUT} /></Field>
      <Field label="Description" htmlFor="ls-desc"><textarea id="ls-desc" rows={4} value={description} onChange={(e) => setDescription(e.target.value)} className={INPUT} /></Field>
      <PhotoGalleryField items={photos} onChange={setPhotos} errors={photoErrors} onErrors={setPhotoErrors} keepOne={isLive && originalPhotos.length > 0} />
      <VideoField value={video} onChange={setVideo} />
      {fields.isError ? <Notice tone="red">We could not load this category's fields. <button type="button" onClick={() => fields.refetch()} className="font-semibold text-brand-navy underline">Try again</button></Notice>
        : fields.isLoading ? <p className="text-sm text-brand-muted">Loading fields…</p> : fields.data && <AttributeInputs fields={fields.data.fields} values={attrs} onChange={(k, v) => setAttrs((a) => { const n = { ...a }; if (v === undefined) delete n[k]; else n[k] = v; return n; })} />}
      <div className="flex flex-wrap items-center gap-2">
        <button value="save" disabled={!canSave} aria-describedby={saveBlockedReason ? 'ls-save-blocked' : undefined} className={canSubmitNow ? BTN_GHOST : BTN_PRIMARY}>{save.isPending ? 'Saving…' : isLive ? 'Send change for review' : 'Save'}</button>
        {canSubmitNow && <button value="submit" disabled={!canSave} className={BTN_PRIMARY}>Save and submit for review</button>}
        <button type="button" onClick={onCancel} className={BTN_GHOST}>Cancel</button>
        {saveBlockedReason && <p id="ls-save-blocked" className="text-xs text-brand-muted">{saveBlockedReason}{categories.isError && ' Use Try again above.'}</p>}
      </div>
      {!isLive && !canSubmitNow && existing?.status !== 'paused' && <p className="text-xs text-brand-muted">Saving keeps this as a private draft. Publishing needs a verified business with an active plan.</p>}
    </form>
  );
}

/** A live listing with a change already waiting for review is edited from that change, so saving never silently drops it. */
function EditListing({ vendorId, defaultCategory, listing, onDone, onCancel }: { vendorId: number; defaultCategory: string; listing: VendorListing; onDone: Done; onCancel: () => void }) {
  const detail = useQuery({ queryKey: ['vendor', vendorId, 'listing', listing.id], queryFn: () => vendorApi.listing(vendorId, listing.id), enabled: !!listing.has_pending_revision });
  if (!listing.has_pending_revision) return <ListingForm vendorId={vendorId} defaultCategory={defaultCategory} existing={listing} onDone={onDone} onCancel={onCancel} />;
  if (detail.isLoading) return <SkeletonGrid count={1} />;
  if (detail.error || !detail.data) return <ErrorState error={detail.error} onRetry={() => detail.refetch()} />;
  const rev = detail.data.pending_revision;
  // The form edits the waiting change, photos included.
  const merged: VendorListing = rev ? { ...detail.data, ...rev.data, attributes: rev.data.attributes ?? detail.data.attributes, photo_urls: rev.photo_urls ?? detail.data.photo_urls, video_url: 'video_url' in rev ? rev.video_url : detail.data.video_url } : detail.data;
  return <ListingForm key={rev?.id ?? 'live'} vendorId={vendorId} defaultCategory={defaultCategory} existing={merged} editingRevision={!!rev} onDone={onDone} onCancel={onCancel} />;
}

export function VendorServices() {
  const vendor = useVendor();
  const qc = useQueryClient();
  const list = useQuery({ queryKey: ['vendor', vendor.id, 'listings'], queryFn: () => vendorApi.listings(vendor.id) });
  const [editing, setEditing] = useState<VendorListing | 'new' | null>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);
  const [confirmDelete, setConfirmDelete] = useState<number | null>(null);

  type Kind = 'submit' | 'archive' | 'restore' | 'resume' | 'delete';
  const DONE: Record<Kind, string> = {
    submit: 'Submitted for review. We will let you know once it is checked.',
    archive: 'Archived. It is hidden from customers and no longer uses a slot.',
    restore: 'Restored as a draft. Submit it again to publish.',
    resume: 'Done.',
    delete: 'Service deleted.',
  };
  const act = useMutation({
    mutationFn: ({ kind, id }: { kind: Kind; id: number }): Promise<VendorListing | { id: number; deleted: boolean }> =>
      kind === 'resume' ? vendorApi.resumeListing(vendor.id, id) : kind === 'submit' ? vendorApi.submitListing(vendor.id, id)
        : kind === 'archive' ? vendorApi.archiveListing(vendor.id, id) : kind === 'delete' ? vendorApi.deleteListing(vendor.id, id) : vendorApi.restoreListing(vendor.id, id),
    onSuccess: async (res, { kind }) => {
      setConfirmDelete(null);
      // Resume answers with its own message (live again, or sent back for review).
      setMsg({ tone: 'green', text: kind === 'resume' && 'status' in res ? (res.status === 'pending' ? 'You edited this listing while it was paused, so it was sent for review.' : 'Listing is live again.') : DONE[kind] });
      await qc.invalidateQueries({ queryKey: ['vendor'] });
    },
    onError: (e) => { setConfirmDelete(null); setMsg({ tone: 'red', text: errText(e) }); },
  });

  const suspended = vendor.status === 'suspended';
  const rows = useMemo(() => list.data ?? [], [list.data]);

  if (editing) {
    return (
      <Card title={editing === 'new' ? 'New service' : `Edit: ${editing.title}`}>
        {editing === 'new' ? (
          <ListingForm vendorId={vendor.id} defaultCategory={vendor.category?.slug ?? ''}
            onDone={(tone, t) => { setEditing(null); setMsg({ tone, text: t }); }} onCancel={() => setEditing(null)} />
        ) : (
          <EditListing vendorId={vendor.id} defaultCategory={vendor.category?.slug ?? ''} listing={editing}
            onDone={(tone, t) => { setEditing(null); setMsg({ tone, text: t }); }} onCancel={() => setEditing(null)} />
        )}
      </Card>
    );
  }

  return (
    <div className="space-y-4">
      {msg && <Notice tone={msg.tone}>{msg.text}</Notice>}
      <div className="flex items-center justify-between">
        <p className="text-sm text-brand-muted">Drafts do not use a slot. Services waiting for review count toward your plan's limit.</p>
        <button onClick={() => { setMsg(null); setEditing('new'); }} disabled={suspended} className={BTN_ORANGE}>+ New service</button>
      </div>

      {suspended && <Notice tone="red" title="This business is suspended">Your services are hidden from customers and can't be changed. Contact support.</Notice>}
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
                  <StatusBadge status={l.status} label={l.status === 'pending' ? 'Pending review' : l.status === 'rejected' ? 'Needs changes' : l.status === 'published' ? 'Live' : undefined} />
                </div>
              </div>
              {l.photo_url && (
                <div className="relative mt-2 w-36">
                  <AuthedImage key={l.photo_url} path={l.photo_url} alt={l.title} className="h-24 w-36 rounded-lg object-cover" />
                  {(l.photo_urls?.length ?? 0) > 1 && <span className="absolute bottom-1.5 right-1.5 rounded-md bg-black/70 px-1.5 py-0.5 text-xs font-semibold text-white">{l.photo_urls!.length} photos</span>}
                  {l.video_url && <span className="absolute left-1.5 top-1.5 rounded-md bg-black/70 px-1.5 py-0.5 text-xs font-semibold text-white">Video</span>}
                </div>
              )}
              {l.summary && <p className="mt-2 text-sm text-brand-charcoal-soft">{l.summary}</p>}
              {l.status === 'paused' && <p className="mt-2 text-sm text-brand-charcoal"><span className="font-bold">Paused by a plan change.</span> It is hidden from the public but you can still edit it. {l.paused?.edited ? 'You changed it while paused, so it goes back for review when you resume.' : 'Resume it when a slot is free.'}</p>}
              {l.review_reason && (l.status === 'rejected' || l.status === 'archived') && <p className="mt-2 text-sm text-brand-danger"><span className="font-bold">Reviewer:</span> {l.review_reason}</p>}
              {l.status === 'rejected' && <p className="mt-1 text-xs text-brand-muted">Edit it to fix this, then submit it again. It stays hidden from customers until approved.</p>}
              {l.status === 'draft' && <p className="mt-2 text-xs text-brand-muted">Private draft. Customers cannot see it until it is submitted and approved.</p>}
              {l.status === 'published' && l.revision_review_reason && <p className="mt-2 text-sm text-brand-danger"><span className="font-bold">Your last change was not approved:</span> {l.revision_review_reason} The live version is unchanged.</p>}
              <FlagList flags={l.flags} />
              <div className="mt-3 flex flex-wrap gap-2">
                {(l.status === 'draft' || l.status === 'rejected' || l.status === 'published' || l.status === 'paused') && <button onClick={() => { setMsg(null); setEditing(l); }} disabled={suspended} className={BTN_GHOST}>Edit</button>}
                {l.status === 'paused' && <button onClick={() => act.mutate({ kind: 'resume', id: l.id })} disabled={suspended || act.isPending} className={BTN_PRIMARY}>{l.paused?.edited ? 'Resume (needs review)' : 'Resume'}</button>}
                {l.status === 'draft' && <button onClick={() => act.mutate({ kind: 'submit', id: l.id })} disabled={suspended || act.isPending} className={BTN_PRIMARY}>Submit for review</button>}
                {l.status === 'pending' && <span className="text-xs text-brand-muted">Waiting for review — editing is locked.</span>}
                {l.status !== 'archived' && <button onClick={() => act.mutate({ kind: 'archive', id: l.id })} disabled={suspended || act.isPending} className={BTN_GHOST}>Archive</button>}
                {l.status === 'archived' && <button onClick={() => act.mutate({ kind: 'restore', id: l.id })} disabled={suspended || act.isPending} className={BTN_GHOST}>Restore as draft</button>}
                {(l.status === 'draft' || l.status === 'rejected' || l.status === 'archived') && (confirmDelete === l.id ? (
                  <span className="flex flex-wrap items-center gap-2 text-sm text-brand-charcoal">
                    Delete permanently?
                    <button onClick={() => act.mutate({ kind: 'delete', id: l.id })} disabled={act.isPending} className={BTN_DANGER}>Yes, delete</button>
                    <button onClick={() => setConfirmDelete(null)} className={BTN_GHOST}>Keep</button>
                  </span>
                ) : (
                  <button onClick={() => { setMsg(null); setConfirmDelete(l.id); }} disabled={suspended || act.isPending} className={BTN_DANGER}>Delete</button>
                ))}
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
