import { Navigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { BarChart3, Bell, Building2, CreditCard, LayoutDashboard, LifeBuoy, Megaphone, Store, Inbox } from 'lucide-react';
import { vendorApi } from '@/api/vendor';
import { SidebarLayout, type SidebarItem } from '@/components/layout/SidebarLayout';
import { ErrorState, SkeletonGrid } from '@/components/directory/states';
import { VendorContext } from './vendorContext';

const ITEMS: SidebarItem[] = [
  { to: '/vendor', label: 'Overview', icon: LayoutDashboard, end: true },
  { to: '/vendor/profile', label: 'Business Profile', icon: Building2 },
  { to: '/vendor/services', label: 'My Services', icon: Store },
  { to: '/vendor/enquiries', label: 'Enquiries', icon: Inbox },
  { to: '/vendor/performance', label: 'Performance', icon: BarChart3 },
  { to: '/vendor/banners', label: 'Banner Ads', icon: Megaphone },
  { to: '/vendor/billing', label: 'Billing', icon: CreditCard },
  { to: '/vendor/notifications', label: 'Notifications', icon: Bell },
  { to: '/vendor/support', label: 'Support', icon: LifeBuoy },
];

export function VendorShell() {
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ['vendor', 'businesses'], queryFn: vendorApi.businesses });

  if (isLoading) return <div className="mx-auto max-w-7xl px-4 py-8"><SkeletonGrid count={3} /></div>;
  if (error) return <div className="mx-auto max-w-3xl px-4 py-8"><ErrorState error={error} onRetry={() => refetch()} /></div>;
  if (!data || data.length === 0) return <Navigate to="/vendor/onboard" replace />;

  // One business per account is the normal case; the portal shows the first when there are several.
  const vendor = data[0];

  return (
    <VendorContext.Provider value={vendor}>
      <SidebarLayout title={vendor.name} items={ITEMS} />
    </VendorContext.Provider>
  );
}
