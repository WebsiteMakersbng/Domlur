import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { listingsApi } from '@/api/listings';
import { propertyApplicationsApi } from '@/api/propertyApplications';
import { maintenanceTicketsApi } from '@/api/maintenanceTickets';
import { pmLeasesApi } from '@/api/pmLeases';

function StatCard({ label, value, to }: { label: string; value: number | string; to: string }) {
  return (
    <Link to={to} className="rounded-2xl border border-brand-hairline bg-brand-surface p-5 hover:shadow-md">
      <p className="text-sm text-brand-muted">{label}</p>
      <p className="mt-1 text-3xl font-extrabold text-brand-ink">{value}</p>
    </Link>
  );
}

export function PmOverview() {
  const { data: listings } = useQuery({ queryKey: ['pm-listings'], queryFn: () => listingsApi.mine() });
  const { data: applications } = useQuery({ queryKey: ['property-applications'], queryFn: propertyApplicationsApi.list });
  const { data: tickets } = useQuery({ queryKey: ['maintenance-tickets'], queryFn: maintenanceTicketsApi.list });
  const { data: leases } = useQuery({ queryKey: ['pm-leases'], queryFn: pmLeasesApi.list });

  const pendingApplications = applications?.filter((a) => ['applied', 'under_review', 'shortlisted'].includes(a.status)).length ?? 0;
  const openTickets = tickets?.filter((t) => !['completed', 'closed'].includes(t.status)).length ?? 0;
  const activeLeases = leases?.filter((l) => l.status === 'active').length ?? 0;

  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <StatCard label="Listings" value={listings?.length ?? 0} to="/pm/listings" />
      <StatCard label="Pending applications" value={pendingApplications} to="/pm/applications" />
      <StatCard label="Active tenants" value={activeLeases} to="/pm/tenants" />
      <StatCard label="Open maintenance tickets" value={openTickets} to="/pm/maintenance" />
    </div>
  );
}
