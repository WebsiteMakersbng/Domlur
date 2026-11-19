import { useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { documentsApi } from '@/api/documents';
import { ApiException } from '@/api/client';

const CATEGORY_LABELS: Record<string, string> = {
  property_document: 'Property document',
  lease_agreement: 'Lease agreement',
  id_proof: 'ID proof',
  other: 'Other',
};

export function DocumentList({ kind, id }: { kind: 'listing' | 'lease'; id: number }) {
  const queryClient = useQueryClient();
  const fileInput = useRef<HTMLInputElement>(null);
  const [category, setCategory] = useState('other');
  const [error, setError] = useState<string | null>(null);
  const queryKey = ['documents', kind, id];

  const { data, isLoading } = useQuery({
    queryKey,
    queryFn: () => (kind === 'listing' ? documentsApi.listingList(id) : documentsApi.leaseList(id)),
  });

  const upload = useMutation({
    mutationFn: (file: File) =>
      kind === 'listing' ? documentsApi.listingUpload(id, file, category) : documentsApi.leaseUpload(id, file, category),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey });
      if (fileInput.current) fileInput.current.value = '';
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Upload failed.'),
  });

  const remove = useMutation({
    mutationFn: (documentId: number) => documentsApi.remove(documentId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey }),
  });

  return (
    <div className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
      <h4 className="mb-3 text-sm font-bold text-brand-ink">Documents</h4>
      {error && <p className="mb-2 rounded-lg bg-brand-danger/10 p-2 text-xs text-brand-danger">{error}</p>}

      <div className="mb-3 flex flex-wrap items-center gap-2">
        <select
          value={category}
          onChange={(e) => setCategory(e.target.value)}
          className="rounded-lg border border-brand-hairline px-2 py-1.5 text-xs"
        >
          {Object.entries(CATEGORY_LABELS).map(([value, label]) => (
            <option key={value} value={value}>
              {label}
            </option>
          ))}
        </select>
        <input
          ref={fileInput}
          type="file"
          accept=".jpg,.jpeg,.png,.pdf,.doc,.docx"
          onChange={(e) => {
            setError(null);
            const file = e.target.files?.[0];
            if (file) upload.mutate(file);
          }}
          className="text-xs text-brand-muted"
        />
        {upload.isPending && <span className="text-xs text-brand-muted">Uploading…</span>}
      </div>

      {isLoading && <p className="text-xs text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-xs text-brand-muted">No documents uploaded yet.</p>}
      <ul className="space-y-1.5">
        {data?.map((doc) => (
          <li key={doc.id} className="flex items-center justify-between rounded-lg bg-brand-canvas px-3 py-2 text-xs">
            <button
              onClick={() => documentsApi.download(doc)}
              className="truncate text-left font-semibold text-brand-ink hover:underline"
              title={doc.original_name}
            >
              {doc.original_name}
            </button>
            <div className="flex shrink-0 items-center gap-2 text-brand-muted">
              <span>{CATEGORY_LABELS[doc.category] ?? doc.category}</span>
              <button onClick={() => remove.mutate(doc.id)} className="font-semibold text-brand-danger hover:underline">
                Remove
              </button>
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}
