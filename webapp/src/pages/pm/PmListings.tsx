import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { listingsApi } from '@/api/listings';
import { referenceApi } from '@/api/reference';
import { formatRupees, isVideoUrl } from '@/lib/format';
import { PropertyPhoto } from '@/components/listing/PropertyPhoto';
import { ApiException } from '@/api/client';
import { LocationPicker } from '@/components/LocationPicker';
import { DocumentList } from '@/components/DocumentList';
import { RoomManagerPanel } from '@/components/RoomManagerPanel';
import type { Listing, PgSharingOption } from '@/types/models';

const BENGALURU_CENTER = { lat: 12.9716, lng: 77.5946 };

function showsOccupancyFields(type: string) {
  return type === 'room' || type === 'flatmate' || type === 'pg';
}

const STATUS_COLORS: Record<string, string> = {
  pending: 'bg-brand-amber-soft text-brand-amber-dark',
  approved: 'bg-brand-success/10 text-brand-success',
  rejected: 'bg-brand-danger/10 text-brand-danger',
};

const EMPTY_FORM = {
  type: 'flat',
  locality_id: '',
  title: '',
  description: '',
  rent: '',
  deposit: '',
  bhk: '',
  furnishing: 'semi_furnished',
  meals_included: false,
  gender_preference: 'any',
  spots: '',
  available_from: '',
};

export function PmListings() {
  const queryClient = useQueryClient();
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState(EMPTY_FORM);
  const [photos, setPhotos] = useState<FileList | null>(null);
  const [location, setLocation] = useState<{ lat: number; lng: number } | null>(null);
  const [showArchived, setShowArchived] = useState(false);
  // PG sharing tiers, keyed by sharing count (1–6) — mirrors mobile's
  // post_listing_screen.dart _pgSharingTiers. Only toggled-on levels are present.
  const [pgSharingTiers, setPgSharingTiers] = useState<Record<number, { rent: string; deposit: string }>>({});
  const [managingPhotosFor, setManagingPhotosFor] = useState<number | null>(null);
  const [managingDocsFor, setManagingDocsFor] = useState<number | null>(null);
  const [managingRoomsFor, setManagingRoomsFor] = useState<number | null>(null);
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
  const [bulkError, setBulkError] = useState<string | null>(null);
  const perPage = 20;

  const { data: listingsPage, isLoading } = useQuery({
    queryKey: ['pm-listings', showArchived, search, page],
    queryFn: () => listingsApi.minePaged({ archived: showArchived, search: search || undefined, page, per_page: perPage }),
  });
  const listings = listingsPage?.data;
  const meta = listingsPage?.meta as { total_pages?: number; total?: number } | undefined;
  const { data: localities } = useQuery({ queryKey: ['localities'], queryFn: () => referenceApi.localities() });
  const { data: managedPhotos } = useQuery({
    queryKey: ['listing-photos', managingPhotosFor],
    queryFn: () => listingsApi.photos(managingPhotosFor!),
    enabled: managingPhotosFor !== null,
  });

  const restore = useMutation({
    mutationFn: (id: number) => listingsApi.restore(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-listings'] }),
    onError: (err) => {
      setError(err instanceof ApiException ? err.message : 'Could not restore this listing.');
      queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
    },
  });

  const listMutation = useMutation({
    mutationFn: (id: number) => listingsApi.publish(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-listings'] }),
    onError: (err) => {
      setError(err instanceof ApiException ? err.message : 'Could not list this listing.');
      queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
    },
  });

  const unlistMutation = useMutation({
    mutationFn: (id: number) => listingsApi.unpublish(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-listings'] }),
    onError: (err) => {
      setError(err instanceof ApiException ? err.message : 'Could not unlist this listing.');
      queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
    },
  });

  const addPhoto = useMutation({
    mutationFn: ({ id, file }: { id: number; file: File }) => {
      const fd = new FormData();
      fd.append('photo', file);
      return listingsApi.addPhoto(id, fd);
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['listing-photos', managingPhotosFor] }),
  });

  const removePhoto = useMutation({
    mutationFn: (photoId: number) => listingsApi.removePhoto(photoId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['listing-photos', managingPhotosFor] }),
  });

  const save = useMutation({
    mutationFn: () => {
      const isPg = form.type === 'pg';
      const isBuilding = form.type === 'building';
      // Neither PG nor Building submit rent/deposit/bhk directly — PG derives its
      // canonical `rent` from the cheapest sharing tier, Building from its cheapest
      // room (syncRentFromRooms() on the backend, once rooms are added post-creation).
      const skipCoreFields = isPg || isBuilding;
      // Server derives the canonical `rent` from the cheapest tier — same
      // reasoning as post_listing_screen.dart's _pgSharingTiers submit.
      const pgSharing = isPg
        ? Object.entries(pgSharingTiers).map(([sharing, tier]) => ({
            sharing: Number(sharing),
            rent: Number(tier.rent),
            deposit: tier.deposit ? Number(tier.deposit) : undefined,
          }))
        : null;

      if (editingId) {
        return listingsApi.update(editingId, {
          type: form.type,
          locality_id: Number(form.locality_id),
          title: form.title || undefined,
          description: form.description || null,
          rent: skipCoreFields ? undefined : Number(form.rent),
          deposit: skipCoreFields ? undefined : form.deposit ? Number(form.deposit) : null,
          bhk: skipCoreFields ? undefined : form.bhk ? Number(form.bhk) : null,
          furnishing: form.furnishing,
          meals_included: isPg ? form.meals_included : undefined,
          gender_preference: showsOccupancyFields(form.type) ? form.gender_preference : undefined,
          spots: showsOccupancyFields(form.type) && form.spots ? Number(form.spots) : undefined,
          available_from: form.available_from || null,
          lat: location?.lat,
          lng: location?.lng,
          pg_sharing: pgSharing && pgSharing.length > 0 ? pgSharing : undefined,
        });
      }
      const fd = new FormData();
      Object.entries(form).forEach(([k, v]) => {
        if (k === 'rent' || k === 'deposit' || k === 'bhk') {
          if (!skipCoreFields && v) fd.append(k, v as string);
          return;
        }
        if (k === 'meals_included') {
          if (isPg && v) fd.append(k, String(v));
          return;
        }
        if (k === 'gender_preference' || k === 'spots') {
          if (showsOccupancyFields(form.type) && v) fd.append(k, v as string);
          return;
        }
        if (v) fd.append(k, v as string);
      });
      if (isPg && pgSharing) {
        pgSharing.forEach((tier, i) => {
          fd.append(`pg_sharing[${i}][sharing]`, String(tier.sharing));
          fd.append(`pg_sharing[${i}][rent]`, String(tier.rent));
          if (tier.deposit) fd.append(`pg_sharing[${i}][deposit]`, String(tier.deposit));
        });
      }
      if (location) {
        fd.append('lat', String(location.lat));
        fd.append('lng', String(location.lng));
      }
      if (photos) Array.from(photos).forEach((f) => fd.append('photos[]', f));
      return listingsApi.create(fd);
    },
    onSuccess: () => {
      closeForm();
      queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const remove = useMutation({
    mutationFn: (id: number) => listingsApi.delete(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-listings'] }),
    onError: (err) => {
      setError(err instanceof ApiException ? err.message : 'Could not delete this listing.');
      queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
    },
  });

  const bulkArchive = useMutation({
    mutationFn: (ids: number[]) => listingsApi.bulkDelete(ids),
    onSuccess: () => {
      setSelectedIds(new Set());
      setBulkError(null);
      queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
    },
    onError: (err) => setBulkError(err instanceof ApiException ? err.message : 'Could not archive the selected listings.'),
  });

  function toggleSelected(id: number) {
    setSelectedIds((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  function toggleSelectAllOnPage() {
    const pageIds = listings?.map((l) => l.id) ?? [];
    const allSelected = pageIds.length > 0 && pageIds.every((id) => selectedIds.has(id));
    setSelectedIds(allSelected ? new Set() : new Set(pageIds));
  }

  function closeForm() {
    setShowForm(false);
    setEditingId(null);
    setForm(EMPTY_FORM);
    setPgSharingTiers({});
    setPhotos(null);
    setLocation(null);
    setError(null);
  }

  function startEdit(l: Listing) {
    setEditingId(l.id);
    setForm({
      type: l.type,
      locality_id: String(l.locality_id),
      title: l.title ?? '',
      description: l.description ?? '',
      rent: String(l.rent),
      deposit: l.deposit != null ? String(l.deposit) : '',
      bhk: l.bhk != null ? String(l.bhk) : '',
      furnishing: l.furnishing,
      meals_included: l.meals_included ?? false,
      gender_preference: l.gender_preference ?? 'any',
      spots: l.spots != null ? String(l.spots) : '',
      available_from: l.available_from ?? '',
    });
    setPgSharingTiers(
      l.type === 'pg'
        ? Object.fromEntries(
            l.pg_sharing_options.map((opt: PgSharingOption) => [
              opt.sharing,
              { rent: String(opt.rent), deposit: opt.deposit != null ? String(opt.deposit) : '' },
            ])
          )
        : {}
    );
    setLocation(l.lat != null && l.lng != null ? { lat: l.lat, lng: l.lng } : null);
    setError(null);
    setShowForm(true);
  }

  function togglePgSharing(sharing: number) {
    setPgSharingTiers((tiers) => {
      if (sharing in tiers) {
        const next = { ...tiers };
        delete next[sharing];
        return next;
      }
      return { ...tiers, [sharing]: { rent: '', deposit: '' } };
    });
  }

  function selectLocality(localityId: string) {
    setForm((f) => ({ ...f, locality_id: localityId }));
    if (!location) {
      const locality = localities?.find((loc) => String(loc.id) === localityId);
      setLocation(
        locality?.lat != null && locality?.lng != null ? { lat: locality.lat, lng: locality.lng } : BENGALURU_CENTER
      );
    }
  }

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <h2 className="text-lg font-bold text-brand-ink">{showArchived ? 'Archived listings' : 'My listings'}</h2>
          <button
            onClick={() => {
              setShowArchived((s) => !s);
              setPage(1);
              setSelectedIds(new Set());
            }}
            className="text-sm font-semibold text-brand-amber-dark hover:underline"
          >
            {showArchived ? 'Back to active' : 'View archived'}
          </button>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <input
            placeholder="Search by title or locality…"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
              setSelectedIds(new Set());
            }}
            className="w-56 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          {!showArchived && (
            <button
              onClick={() => (showForm ? closeForm() : setShowForm(true))}
              className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white hover:bg-brand-amber-dark"
            >
              {showForm ? 'Cancel' : '+ New listing'}
            </button>
          )}
        </div>
      </div>

      {!showArchived && selectedIds.size > 0 && (
        <div className="mb-3 flex items-center justify-between rounded-lg border border-brand-amber bg-brand-amber-soft px-4 py-2.5">
          <span className="text-sm font-semibold text-brand-charcoal">{selectedIds.size} selected</span>
          <div className="flex items-center gap-3">
            {bulkError && <span className="text-sm text-brand-danger">{bulkError}</span>}
            <button onClick={() => setSelectedIds(new Set())} className="text-sm font-semibold text-brand-charcoal-soft hover:underline">
              Clear
            </button>
            <button
              onClick={() => bulkArchive.mutate(Array.from(selectedIds))}
              disabled={bulkArchive.isPending}
              className="rounded-lg bg-brand-danger px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
            >
              {bulkArchive.isPending ? 'Archiving…' : `Archive ${selectedIds.size} listing(s)`}
            </button>
          </div>
        </div>
      )}

      {showForm && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setError(null);
            if (form.type === 'pg') {
              const tiers = Object.values(pgSharingTiers);
              if (tiers.length === 0) {
                setError('Add at least one sharing option with rent.');
                return;
              }
              if (tiers.some((t) => !t.rent || Number(t.rent) <= 0)) {
                setError('Enter a valid rent for every sharing option you added.');
                return;
              }
            }
            save.mutate();
          }}
          className="mb-6 grid grid-cols-1 gap-3 rounded-2xl border border-brand-hairline bg-brand-surface p-5 sm:grid-cols-2"
        >
          {editingId && <p className="text-sm font-semibold text-brand-charcoal-soft sm:col-span-2">Editing listing</p>}
          {error && <p className="rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger sm:col-span-2">{error}</p>}
          <select
            value={form.type}
            onChange={(e) => setForm((f) => ({ ...f, type: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          >
            <option value="flat">Flat</option>
            <option value="room">Room</option>
            <option value="flatmate">Flatmate</option>
            <option value="pg">PG</option>
            <option value="building">Building</option>
          </select>
          <select
            required
            value={form.locality_id}
            onChange={(e) => selectLocality(e.target.value)}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          >
            <option value="">Select locality</option>
            {localities?.map((l) => (
              <option key={l.id} value={l.id}>
                {l.name}
              </option>
            ))}
          </select>
          <input
            placeholder="Title (optional — auto-generated if left blank)"
            value={form.title}
            onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm sm:col-span-2"
          />
          <textarea
            placeholder="Description"
            value={form.description}
            onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))}
            rows={3}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm sm:col-span-2"
          />
          {form.type === 'building' && (
            <p className="rounded-lg bg-brand-canvas p-3 text-xs text-brand-charcoal-soft sm:col-span-2">
              A building has no rent of its own — add its rooms (each with its own rent) from the
              "Rooms" panel once this listing is created. No limit on how many rooms you can add.
            </p>
          )}
          {form.type !== 'pg' && form.type !== 'building' && (
            <>
              <input
                required
                type="number"
                placeholder="Rent (₹/month)"
                value={form.rent}
                onChange={(e) => setForm((f) => ({ ...f, rent: e.target.value }))}
                className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
              />
              <input
                type="number"
                placeholder="Deposit (₹)"
                value={form.deposit}
                onChange={(e) => setForm((f) => ({ ...f, deposit: e.target.value }))}
                className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
              />
            </>
          )}
          {form.type === 'pg' && (
            <div className="sm:col-span-2">
              <span className="mb-1 block text-xs font-semibold text-brand-charcoal-soft">Sharing options & pricing</span>
              <p className="mb-2 text-xs text-brand-muted">
                Tap a sharing level to add it. Enter rent (required) and deposit (optional) for each.
              </p>
              <div className="flex flex-wrap gap-2">
                {[1, 2, 3, 4, 5, 6].map((n) => {
                  const active = n in pgSharingTiers;
                  return (
                    <button
                      type="button"
                      key={n}
                      onClick={() => togglePgSharing(n)}
                      className={`rounded-lg border px-3 py-1.5 text-xs font-semibold ${
                        active
                          ? 'border-brand-amber bg-brand-amber-soft text-brand-charcoal'
                          : 'border-brand-hairline text-brand-charcoal-soft hover:bg-brand-canvas'
                      }`}
                    >
                      {active && '✓ '}
                      {n === 1 ? '1 (Private)' : `${n} Sharing`}
                    </button>
                  );
                })}
              </div>
              {Object.keys(pgSharingTiers)
                .map(Number)
                .sort((a, b) => a - b)
                .map((n) => (
                  <div key={n} className="mt-3 flex items-start gap-2">
                    <span className="mt-2.5 w-20 shrink-0 text-xs font-bold text-brand-charcoal-soft">
                      {n === 1 ? '1 (Private)' : `${n} Sharing`}
                    </span>
                    <input
                      type="number"
                      placeholder="Rent *"
                      value={pgSharingTiers[n].rent}
                      onChange={(e) =>
                        setPgSharingTiers((tiers) => ({ ...tiers, [n]: { ...tiers[n], rent: e.target.value } }))
                      }
                      className="w-full min-w-0 flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                    />
                    <input
                      type="number"
                      placeholder="Deposit"
                      value={pgSharingTiers[n].deposit}
                      onChange={(e) =>
                        setPgSharingTiers((tiers) => ({ ...tiers, [n]: { ...tiers[n], deposit: e.target.value } }))
                      }
                      className="w-full min-w-0 flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                    />
                  </div>
                ))}
            </div>
          )}
          {form.type !== 'pg' && form.type !== 'building' && (
            <input
              type="number"
              placeholder="BHK"
              value={form.bhk}
              onChange={(e) => setForm((f) => ({ ...f, bhk: e.target.value }))}
              className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
            />
          )}
          {form.type === 'pg' && (
            <label className="flex items-center gap-2 rounded-lg border border-brand-hairline px-3 py-2 text-sm">
              <input
                type="checkbox"
                checked={form.meals_included}
                onChange={(e) => setForm((f) => ({ ...f, meals_included: e.target.checked }))}
              />
              Meals included
            </label>
          )}
          {showsOccupancyFields(form.type) && (
            <input
              type="number"
              min={1}
              max={6}
              placeholder="Spots (occupants)"
              value={form.spots}
              onChange={(e) => setForm((f) => ({ ...f, spots: e.target.value }))}
              className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
            />
          )}
          {showsOccupancyFields(form.type) && (
            <select
              value={form.gender_preference}
              onChange={(e) => setForm((f) => ({ ...f, gender_preference: e.target.value }))}
              className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
            >
              <option value="any">Any gender</option>
              <option value="male">Male only</option>
              <option value="female">Female only</option>
            </select>
          )}
          <select
            value={form.furnishing}
            onChange={(e) => setForm((f) => ({ ...f, furnishing: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          >
            <option value="unfurnished">Unfurnished</option>
            <option value="semi_furnished">Semi Furnished</option>
            <option value="furnished">Furnished</option>
          </select>
          <label className="block">
            <span className="mb-1 block text-xs font-semibold text-brand-charcoal-soft">Available from</span>
            <input
              type="date"
              value={form.available_from}
              onChange={(e) => setForm((f) => ({ ...f, available_from: e.target.value }))}
              className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
            />
          </label>

          {location && (
            <div className="sm:col-span-2">
              <span className="mb-1 block text-xs font-semibold text-brand-charcoal-soft">Location</span>
              <LocationPicker lat={location.lat} lng={location.lng} onChange={(lat, lng) => setLocation({ lat, lng })} />
            </div>
          )}

          {!editingId && (
            <div className="sm:col-span-2">
              <input
                type="file"
                multiple
                accept="image/*,video/*"
                onChange={(e) => setPhotos(e.target.files)}
                className="text-sm"
              />
              <p className="mt-1 text-xs text-brand-muted">Photos or short video clips, up to 12 files.</p>
            </div>
          )}
          <button
            disabled={save.isPending}
            className="rounded-lg bg-brand-charcoal py-2.5 text-sm font-bold text-white disabled:opacity-50 sm:col-span-2"
          >
            {editingId ? 'Save changes' : 'Submit for review'}
          </button>
        </form>
      )}

      {!showForm && error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {!showArchived && listings && listings.length > 0 && (
        <label className="mb-2 flex items-center gap-2 text-xs font-semibold text-brand-charcoal-soft">
          <input
            type="checkbox"
            checked={listings.every((l) => selectedIds.has(l.id))}
            onChange={toggleSelectAllOnPage}
          />
          Select all on this page
        </label>
      )}
      <div className="space-y-3">
        {listings?.map((l) => (
          <div key={l.id} className="flex items-start gap-3 rounded-xl border border-brand-hairline bg-brand-surface p-4">
            {!showArchived && (
              <input
                type="checkbox"
                className="mt-1.5 h-4 w-4 shrink-0"
                checked={selectedIds.has(l.id)}
                onChange={() => toggleSelected(l.id)}
              />
            )}
            <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <Link to={`/listings/${l.id}`} className="font-semibold text-brand-ink hover:underline">
                  {l.title}
                </Link>
                <p className="text-sm text-brand-muted">
                  {l.locality} · {l.type === 'pg' && l.pg_sharing_options.length > 0 ? 'From ' : ''}
                  {formatRupees(l.rent)}/month
                  {l.type === 'pg' && l.pg_sharing_options.length > 1 ? ` (${l.pg_sharing_options.length} sharing options)` : ''}
                  {' · '}
                  {l.views} views
                  {l.available_from ? ` · Available ${new Date(l.available_from).toLocaleDateString()}` : ''}
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                {!showArchived && (
                  <span className={`rounded-full px-3 py-1 text-xs font-bold capitalize ${STATUS_COLORS[l.status]}`}>{l.status}</span>
                )}
                {!showArchived && l.status === 'approved' && l.is_rented && (
                  <span className="rounded-full px-3 py-1 text-xs font-bold capitalize bg-brand-success/10 text-brand-success">
                    Rented
                  </span>
                )}
                {showArchived ? (
                  <button
                    onClick={() => restore.mutate(l.id)}
                    disabled={restore.isPending}
                    className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                  >
                    Restore
                  </button>
                ) : (
                  <>
                    {l.status === 'approved' && (
                      l.is_listed ? (
                        <button
                          onClick={() => unlistMutation.mutate(l.id)}
                          disabled={unlistMutation.isPending}
                          className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas disabled:opacity-50"
                        >
                          Unlist
                        </button>
                      ) : (
                        <button
                          onClick={() => listMutation.mutate(l.id)}
                          disabled={listMutation.isPending}
                          className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                        >
                          List
                        </button>
                      )
                    )}
                    <button onClick={() => startEdit(l)} className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas">
                      Edit
                    </button>
                    <button
                      onClick={() => setManagingPhotosFor(managingPhotosFor === l.id ? null : l.id)}
                      className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas"
                    >
                      Photos
                    </button>
                    <button
                      onClick={() => setManagingDocsFor(managingDocsFor === l.id ? null : l.id)}
                      className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas"
                    >
                      Documents
                    </button>
                    {(l.type === 'building' || l.type === 'pg') && (
                      <button
                        onClick={() => setManagingRoomsFor(managingRoomsFor === l.id ? null : l.id)}
                        className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas"
                      >
                        Rooms
                      </button>
                    )}
                    <button
                      onClick={() => remove.mutate(l.id)}
                      className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm text-brand-danger hover:bg-brand-danger/5"
                    >
                      Delete
                    </button>
                  </>
                )}
              </div>
            </div>

            {managingPhotosFor === l.id && (
              <div className="mt-3 border-t border-brand-hairline pt-3">
                <div className="flex flex-wrap gap-2">
                  {managedPhotos?.map((p) => (
                    <div key={p.id} className="relative">
                      {isVideoUrl(p.path) ? (
                        <video src={p.path} muted playsInline preload="metadata" className="h-20 w-20 rounded-lg object-cover" />
                      ) : (
                        <PropertyPhoto src={p.path} alt="" protectedPreview={l.status !== 'approved'} className="h-20 w-20 rounded-lg object-cover" />
                      )}
                      <button
                        onClick={() => removePhoto.mutate(p.id)}
                        className="absolute -right-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-brand-danger text-xs font-bold text-white"
                      >
                        &times;
                      </button>
                    </div>
                  ))}
                </div>
                <input
                  type="file"
                  accept="image/*,video/*"
                  className="mt-2 text-sm"
                  onChange={(e) => e.target.files?.[0] && addPhoto.mutate({ id: l.id, file: e.target.files[0] })}
                />
              </div>
            )}

            {managingDocsFor === l.id && (
              <div className="mt-3 border-t border-brand-hairline pt-3">
                <DocumentList kind="listing" id={l.id} />
              </div>
            )}

            {managingRoomsFor === l.id && (
              <div className="mt-3 border-t border-brand-hairline pt-3">
                <RoomManagerPanel listingId={l.id} listingType={l.type} pgSharingOptions={l.pg_sharing_options} />
              </div>
            )}
            </div>
          </div>
        ))}
        {listings?.length === 0 && (
          <p className="text-brand-muted">
            {search ? 'No listings match your search.' : showArchived ? 'No archived listings.' : 'No listings yet.'}
          </p>
        )}
      </div>

      {meta && (meta.total_pages ?? 1) > 1 && (
        <div className="mt-4 flex items-center justify-between text-sm">
          <span className="text-brand-muted">
            Page {page} of {meta.total_pages} ({meta.total} listings)
          </span>
          <div className="flex gap-2">
            <button
              onClick={() => setPage((p) => Math.max(1, p - 1))}
              disabled={page <= 1}
              className="rounded-lg border border-brand-hairline px-3 py-1.5 font-semibold hover:bg-brand-canvas disabled:cursor-not-allowed disabled:opacity-40"
            >
              Previous
            </button>
            <button
              onClick={() => setPage((p) => Math.min(meta.total_pages ?? p, p + 1))}
              disabled={page >= (meta.total_pages ?? 1)}
              className="rounded-lg border border-brand-hairline px-3 py-1.5 font-semibold hover:bg-brand-canvas disabled:cursor-not-allowed disabled:opacity-40"
            >
              Next
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
