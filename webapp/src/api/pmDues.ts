import { api, ApiException } from './client';

export interface DuesSummary {
  total_listings: number;
  total_tenants: number;
  total_units: number;
  occupied_units: number;
  total_rent_roll: number;
  total_collected_this_month: number;
  total_collected_all_time: number;
  total_outstanding: number;
  total_overdue: number;
  overdue_tenant_count: number;
  upcoming_dues_7d: number;
  upcoming_dues_30d: number;
}

export interface DuesPaymentRow {
  id: number;
  period_month: string;
  due_date: string | null;
  amount: number;
  status: 'due' | 'overdue' | 'paid';
  paid_at: string | null;
  payment_method: 'Online' | 'Manual';
}

export interface DuesUnitRow {
  room: { id: number; name: string } | null;
  lease_id: number;
  tenant: { name: string | null; phone: string | null };
  rent_amount: number;
  total_paid: number;
  total_due: number;
  overdue_count: number;
  next_due_date: string | null;
  payments: DuesPaymentRow[];
}

export interface DuesListingRow {
  listing_id: number;
  title: string;
  type: string;
  total_units: number;
  occupied_units: number;
  available_units: number;
  units: DuesUnitRow[];
}

export interface DuesReport {
  summary: DuesSummary;
  listings: DuesListingRow[];
}

export interface DuesReportFilters {
  listing_id?: number;
  search?: string;
  only_with_dues?: boolean;
  page?: number;
  per_page?: number;
}

const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'flatxhub_token';

/** Binary responses (xlsx/pdf) can't go through client.ts's shared `api` object — it
 *  unconditionally parses every response as JSON. Mirrors documentsApi.download()'s pattern. */
async function downloadBlob(path: string, query: Record<string, string | number | undefined>, filename: string) {
  const token = localStorage.getItem(TOKEN_KEY);
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined) params.set(key, String(value));
  }
  const qs = params.toString() ? `?${params.toString()}` : '';

  const res = await fetch(`${API_BASE}${path}${qs}`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) {
    throw new ApiException('download_failed', 'Could not download the file.', res.status);
  }
  const blob = await res.blob();
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}

export const pmDuesApi = {
  report: (filters: DuesReportFilters = {}) =>
    api.getWithMeta<DuesReport>('/pm/reports/dues', { ...filters }),
  exportExcel: (filters: DuesReportFilters = {}) =>
    downloadBlob(
      '/pm/reports/dues/export',
      { listing_id: filters.listing_id, search: filters.search, only_with_dues: filters.only_with_dues ? '1' : undefined },
      `dues-report-${new Date().toISOString().slice(0, 10)}.xlsx`
    ),
};

export const rentReceiptApi = {
  download: (paymentId: number) => downloadBlob(`/rent-payments/${paymentId}/receipt`, {}, `receipt-${paymentId}.pdf`),
};
