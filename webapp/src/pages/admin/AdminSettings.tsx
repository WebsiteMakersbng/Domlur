import { useEffect, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { adminApi } from '@/api/admin';

export function AdminSettings() {
  const { data } = useQuery({ queryKey: ['admin-settings'], queryFn: adminApi.settings });
  const [form, setForm] = useState({ hero_title: '', hero_subtitle: '', announcement_text: '', announcement_active: false });
  const [saved, setSaved] = useState(false);

  useEffect(() => {
    if (data) {
      setForm({
        hero_title: data.hero_title ?? '',
        hero_subtitle: data.hero_subtitle ?? '',
        announcement_text: data.announcement_text ?? '',
        announcement_active: data.announcement_active === '1',
      });
    }
  }, [data]);

  const save = useMutation({
    mutationFn: () => adminApi.updateSettings(form),
    onSuccess: () => setSaved(true),
  });

  return (
    <div className="max-w-xl">
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Site settings</h2>
      <form
        onSubmit={(e) => {
          e.preventDefault();
          setSaved(false);
          save.mutate();
        }}
        className="space-y-3"
      >
        <label className="block">
          <span className="mb-1 block text-sm font-semibold text-brand-charcoal-soft">Hero title</span>
          <input
            value={form.hero_title}
            onChange={(e) => setForm((f) => ({ ...f, hero_title: e.target.value }))}
            className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
        </label>
        <label className="block">
          <span className="mb-1 block text-sm font-semibold text-brand-charcoal-soft">Hero subtitle</span>
          <input
            value={form.hero_subtitle}
            onChange={(e) => setForm((f) => ({ ...f, hero_subtitle: e.target.value }))}
            className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
        </label>
        <label className="block">
          <span className="mb-1 block text-sm font-semibold text-brand-charcoal-soft">Site-wide announcement</span>
          <textarea
            value={form.announcement_text}
            onChange={(e) => setForm((f) => ({ ...f, announcement_text: e.target.value }))}
            rows={2}
            className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
        </label>
        <label className="flex items-center gap-2 text-sm text-brand-charcoal-soft">
          <input
            type="checkbox"
            checked={form.announcement_active}
            onChange={(e) => setForm((f) => ({ ...f, announcement_active: e.target.checked }))}
            className="accent-brand-amber"
          />
          Show announcement banner
        </label>
        <button disabled={save.isPending} className="rounded-lg bg-brand-amber px-6 py-2.5 text-sm font-bold text-white disabled:opacity-50">
          Save settings
        </button>
        {saved && <p className="text-sm text-brand-success">Saved.</p>}
      </form>
    </div>
  );
}
