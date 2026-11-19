import { api } from './client';

export interface DocumentRecord {
  id: number;
  category: string;
  original_name: string;
  uploaded_by: string | null;
  download_url: string;
  created_at: string;
}

const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'flatxhub_token';

export const documentsApi = {
  listingList: (listingId: number) => api.get<DocumentRecord[]>(`/listings/${listingId}/documents`),
  listingUpload: (listingId: number, file: File, category: string) => {
    const form = new FormData();
    form.append('file', file);
    form.append('category', category);
    return api.post<DocumentRecord>(`/listings/${listingId}/documents`, form);
  },
  leaseList: (leaseId: number) => api.get<DocumentRecord[]>(`/leases/${leaseId}/documents`),
  leaseUpload: (leaseId: number, file: File, category: string) => {
    const form = new FormData();
    form.append('file', file);
    form.append('category', category);
    return api.post<DocumentRecord>(`/leases/${leaseId}/documents`, form);
  },
  remove: (id: number) => api.delete<{ deleted: boolean }>(`/documents/${id}`),

  /** Documents live on the private disk, so a plain <a href> can't carry the bearer token — fetch as a blob instead. */
  async download(document: DocumentRecord) {
    const token = localStorage.getItem(TOKEN_KEY);
    const res = await fetch(`${API_BASE}${document.download_url}`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    });
    if (!res.ok) throw new Error('Could not download the document.');
    const blob = await res.blob();
    const url = URL.createObjectURL(blob);
    const link = window.document.createElement('a');
    link.href = url;
    link.download = document.original_name;
    link.click();
    URL.revokeObjectURL(url);
  },
};
