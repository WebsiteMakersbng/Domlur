import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import type { Vendor as VendorType } from '@/types/marketplace';
import { referenceApi } from '@/api/reference';
import { useVendor } from './vendorContext';
import { BTN_ORANGE, BTN_PRIMARY, Card, Field, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';
import { ErrorState, SkeletonGrid } from '@/components/directory/states';

export function VendorProfile() {
  const vendor = useVendor();
  const detail = useQuery({ queryKey: ['vendor', vendor.id, 'detail'], queryFn: () => vendorApi.show(vendor.id) });

  if (detail.isLoading) return <SkeletonGrid count={2} />;
  if (detail.error || !detail.data) return <ErrorState error={detail.error} onRetry={() => detail.refetch()} />;

  // The form is created only once the profile has loaded, so its fields start from real values.
  return <ProfileForm key={detail.data.vendor.id} vendorId={vendor.id} v={detail.data.vendor} isOwner={vendor.role === 'owner'} />;
}

function ProfileForm({ vendorId, v, isOwner }: { vendorId: number; v: VendorType; isOwner: boolean }) {
  const qc = useQueryClient();
  const localities = useQuery({ queryKey: ['localities', 'profile'], queryFn: () => referenceApi.localities() });
  // A staged (not yet approved) name or description is what the owner last wrote, so the form starts from it;
  // saving the approved text again withdraws the staged change.
  const pending = v.pending_profile ?? {};
  const [form, setForm] = useState({
    name: pending.name ?? v.name,
    description: (pending.description !== undefined ? pending.description : v.description) ?? '',
    locality_id: String(v.locality?.id ?? ''), phone: v.contact?.phone ?? '', email: v.contact?.email ?? '',
  });
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);
  const [submitMsg, setSubmitMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const refresh = () => qc.invalidateQueries({ queryKey: ['vendor'] });
  const save = useMutation({
    mutationFn: () => vendorApi.update(vendorId, { name: form.name.trim(), description: form.description.trim() || null, locality_id: Number(form.locality_id), phone: form.phone.trim() || null, email: form.email.trim() || null }),
    onSuccess: async (data) => {
      const staged = !!data.vendor.pending_profile;
      setMsg({ tone: 'green', text: staged ? 'Saved. Your new name or description is waiting for review; the public keeps the approved version until then.' : 'Profile saved.' });
      await refresh();
    },
    onError: (e) => setMsg({ tone: 'red', text: errText(e) }),
  });
  const submit = useMutation({
    mutationFn: () => vendorApi.submit(vendorId),
    onSuccess: async () => { setSubmitMsg({ tone: 'green', text: 'Submitted. Our team will review your business.' }); await refresh(); },
    onError: (e) => setSubmitMsg({ tone: 'red', text: errText(e) }),
  });

  const locked = v.status === 'suspended' || !isOwner;
  const set = (k: keyof typeof form, val: string) => setForm((f) => ({ ...f, [k]: val }));

  return (
    <div className="space-y-5">
      <Card title="Verification" action={<StatusBadge status={v.status} />}>
        {submitMsg && <div className="mb-3"><Notice tone={submitMsg.tone}>{submitMsg.text}</Notice></div>}
        {v.status === 'rejected' && <Notice tone="red" title="Not approved">{v.status_reason} Fix the profile below, save it, then resubmit.</Notice>}
        {v.status === 'suspended' && <Notice tone="red" title="Suspended">{v.status_reason}</Notice>}
        {v.status === 'draft' && <p className="text-sm text-brand-charcoal">Finish your profile, then submit it for verification. Publishing needs a verified business.</p>}
        {v.status === 'submitted' && <p className="text-sm text-brand-charcoal">Submitted and waiting for review.</p>}
        {v.status === 'verified' && <p className="text-sm text-brand-charcoal">Your business is verified.</p>}
        {v.pending_profile && (
          <Notice tone="amber" title="Change waiting for review">
            {v.pending_profile.name !== undefined && <>New name: <strong>{v.pending_profile.name}</strong>. </>}
            {v.pending_profile.description !== undefined && <>A new description is pending. </>}
            The public keeps seeing the approved version until staff approve it.
          </Notice>
        )}
        {(v.status === 'draft' || v.status === 'rejected') && (
          <button onClick={() => { setSubmitMsg(null); submit.mutate(); }} disabled={submit.isPending || !isOwner} className={`${BTN_ORANGE} mt-3`}>{submit.isPending ? 'Submitting…' : v.status === 'rejected' ? 'Resubmit for verification' : 'Submit for verification'}</button>
        )}
      </Card>

      <Card title="Business profile">
        <form onSubmit={(e) => {
          e.preventDefault();
          setMsg(null);
          if (!form.phone.trim() && !form.email.trim()) {
            setMsg({ tone: 'red', text: 'Add a phone number or an email so we can verify and reach you.' });
            return;
          }
          save.mutate();
        }} className="space-y-4">
          {msg && <Notice tone={msg.tone}>{msg.text}</Notice>}
          {!isOwner && <Notice tone="navy">Only the business owner can change the profile.</Notice>}
          <Field label="Business name" htmlFor="vp-name"><input id="vp-name" required minLength={2} maxLength={150} value={form.name} onChange={(e) => set('name', e.target.value)} disabled={locked} className={INPUT} /></Field>
          <Field label="Locality" htmlFor="vp-loc">
            <select id="vp-loc" value={form.locality_id} onChange={(e) => set('locality_id', e.target.value)} disabled={locked} className={INPUT}>
              {localities.data?.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
            </select>
          </Field>
          <Field label="About" htmlFor="vp-desc" hint="Public text. Do not include phone numbers, emails or links."><textarea id="vp-desc" rows={3} maxLength={2000} value={form.description} onChange={(e) => set('description', e.target.value)} disabled={locked} className={INPUT} /></Field>
          <fieldset className="space-y-3 rounded-lg bg-brand-canvas p-4">
            <legend className="px-1 text-xs font-bold text-brand-charcoal">Private contact (never shown publicly)</legend>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Phone" htmlFor="vp-phone"><input id="vp-phone" inputMode="tel" value={form.phone} onChange={(e) => set('phone', e.target.value)} disabled={locked} className={INPUT} /></Field>
              <Field label="Email" htmlFor="vp-email"><input id="vp-email" type="email" maxLength={150} value={form.email} onChange={(e) => set('email', e.target.value)} disabled={locked} className={INPUT} /></Field>
            </div>
          </fieldset>
          <button disabled={save.isPending || locked} className={BTN_PRIMARY}>{save.isPending ? 'Saving…' : 'Save profile'}</button>
        </form>
      </Card>
    </div>
  );
}
