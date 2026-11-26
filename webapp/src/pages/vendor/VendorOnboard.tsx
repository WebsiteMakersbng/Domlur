import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { marketplaceApi } from '@/api/marketplace';
import { referenceApi } from '@/api/reference';
import { BTN_ORANGE, Field, INPUT, Notice } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';

export function VendorOnboard() {
  const navigate = useNavigate();
  const qc = useQueryClient();
  const existing = useQuery({ queryKey: ['vendor', 'businesses'], queryFn: vendorApi.businesses });
  const categories = useQuery({ queryKey: ['marketplace', 'categories'], queryFn: marketplaceApi.categories });
  const localities = useQuery({ queryKey: ['localities', 'onboard'], queryFn: () => referenceApi.localities() });

  const [form, setForm] = useState({ name: '', category: '', locality_id: '', description: '', phone: '', email: '', consent: false });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof form, v: string | boolean) => setForm((f) => ({ ...f, [k]: v }));

  if (existing.data && existing.data.length > 0) return <Navigate to="/vendor" replace />;

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    if (!form.phone.trim() && !form.email.trim()) {
      setError('Add a phone number or an email so we can verify and reach you.');
      return;
    }
    setBusy(true);
    try {
      await vendorApi.onboard({
        name: form.name.trim(), category: form.category, locality_id: Number(form.locality_id),
        description: form.description.trim() || undefined, phone: form.phone.trim() || undefined,
        email: form.email.trim() || undefined, consent: form.consent,
      });
      await qc.invalidateQueries({ queryKey: ['vendor'] });
      navigate('/vendor', { replace: true }); // the overview's checklist shows what to do next
    } catch (err) {
      setError(errText(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="mx-auto max-w-2xl px-4 py-8">
      <h1 className="text-2xl font-extrabold text-brand-ink">List your business</h1>
      <p className="mt-1 text-sm text-brand-muted">Tell us about your business. We verify every business before it can publish, so start with accurate details.</p>

      <form onSubmit={submit} className="mt-6 space-y-4 rounded-xl border border-brand-hairline bg-brand-surface p-5">
        {error && <Notice tone="red">{error}</Notice>}
        {(categories.isError || localities.isError) && (
          <Notice tone="red" title="We could not load the form options.">
            Categories and localities are needed to create a business.{' '}
            <button type="button" onClick={() => { void categories.refetch(); void localities.refetch(); }} className="font-semibold text-brand-navy underline">Try again</button>
          </Notice>
        )}

        <Field label="Business name" htmlFor="ob-name">
          <input id="ob-name" required minLength={2} maxLength={150} value={form.name} onChange={(e) => set('name', e.target.value)} className={INPUT} />
        </Field>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Main category" htmlFor="ob-cat">
            <select id="ob-cat" required value={form.category} onChange={(e) => set('category', e.target.value)} className={INPUT}>
              <option value="">{categories.isLoading ? 'Loading…' : 'Choose…'}</option>
              {categories.data?.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}
            </select>
          </Field>
          <Field label="Locality" htmlFor="ob-loc">
            <select id="ob-loc" required value={form.locality_id} onChange={(e) => set('locality_id', e.target.value)} className={INPUT}>
              <option value="">{localities.isLoading ? 'Loading…' : 'Choose…'}</option>
              {localities.data?.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
            </select>
          </Field>
        </div>
        <Field label="About your business" htmlFor="ob-desc" hint="Do not put phone numbers or emails here — contact details go in the private fields below.">
          <textarea id="ob-desc" rows={3} maxLength={2000} value={form.description} onChange={(e) => set('description', e.target.value)} className={INPUT} />
        </Field>

        <fieldset className="space-y-3 rounded-lg bg-brand-canvas p-4">
          <legend className="px-1 text-xs font-bold text-brand-charcoal">Private business contact (needed to verify you)</legend>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Phone" htmlFor="ob-phone">
              <input id="ob-phone" inputMode="tel" value={form.phone} onChange={(e) => set('phone', e.target.value)} className={INPUT} />
            </Field>
            <Field label="Email" htmlFor="ob-email">
              <input id="ob-email" type="email" maxLength={150} value={form.email} onChange={(e) => set('email', e.target.value)} className={INPUT} />
            </Field>
          </div>
          <p className="text-xs text-brand-muted">Add at least one. It is never shown publicly. Paying customers may be shown it later, only with your consent.</p>
          <label className="flex items-start gap-2 text-sm text-brand-charcoal">
            <input type="checkbox" checked={form.consent} onChange={(e) => set('consent', e.target.checked)} className="mt-1 h-4 w-4 accent-brand-navy" required />
            I confirm this is my business and I consent to these contact details being shown to paying customers.
          </label>
        </fieldset>

        <button disabled={busy} className={BTN_ORANGE}>{busy ? 'Creating…' : 'Create business'}</button>
      </form>
    </div>
  );
}
