import { Navigate } from 'react-router-dom';
import { BarChart3, Building2, ClipboardCheck, ClipboardList, CreditCard, Flag, History, House, Image, List, MessageSquareText, Settings, Tags, Ticket, Users } from 'lucide-react';
import { useAuth } from '@/auth/AuthContext';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { ROLES } from '@/types/models';
import { SidebarLayout, type SidebarItem } from '@/components/layout/SidebarLayout';
import { AdminPmApplications } from './AdminPmApplications';

// The original property-admin area: super admins and moderators only (unchanged).
const LEGACY: SidebarItem[] = [
  { to: '/admin/pm-applications', label: 'PM Applications', icon: ClipboardList },
  { to: '/admin/listings', label: 'Listings', icon: House },
  { to: '/admin/users', label: 'Users', icon: Users },
  { to: '/admin/reviews', label: 'Reviews', icon: MessageSquareText },
  { to: '/admin/listing-reports', label: 'Reported Ads', icon: Flag },
  { to: '/admin/coupons', label: 'Coupons', icon: Ticket },
  { to: '/admin/settings', label: 'Settings', icon: Settings },
  { to: '/admin/reports', label: 'Reports', icon: BarChart3 },
  { to: '/admin/audit-log', label: 'Audit Log', icon: History },
];

// Marketplace sections, each shown only to staff holding the matching permission.
const MARKET: (SidebarItem & { perm: string })[] = [
  { to: '/admin/vendors', label: 'Marketplace Vendors', icon: Building2, perm: 'marketplace.vendors.view' },
  { to: '/admin/listing-review', label: 'Listing Review', icon: ClipboardCheck, perm: 'marketplace.content.review' },
  { to: '/admin/services', label: 'All Services', icon: List, perm: 'marketplace.content.review' },
  { to: '/admin/banner-review', label: 'Banner Review', icon: Image, perm: 'marketplace.content.review' },
  { to: '/admin/marketplace-reports', label: 'Marketplace Reports', icon: Flag, perm: 'marketplace.reports.handle' },
  { to: '/admin/marketplace-orders', label: 'Subscriptions', icon: CreditCard, perm: 'marketplace.billing.view' },
  { to: '/admin/marketplace-plans', label: 'Plans', icon: Tags, perm: 'marketplace.plans.manage' },
];

function useAdminItems(): SidebarItem[] {
  const { user, hasRole } = useAuth();
  const perms = user?.permissions ?? [];
  return [
    ...(hasRole(ROLES.SUPER_ADMIN, ROLES.MODERATOR) ? LEGACY : []),
    ...(MARKETPLACE_ENABLED ? MARKET.filter((m) => perms.includes(m.perm)) : []),
  ];
}

export function AdminLayout() {
  return <SidebarLayout title="Admin" items={useAdminItems()} />;
}

/** /admin lands on the first section the signed-in staff member may use. */
export function AdminIndex() {
  const { hasRole } = useAuth();
  const items = useAdminItems();
  if (hasRole(ROLES.SUPER_ADMIN, ROLES.MODERATOR)) return <AdminPmApplications />;
  return items.length > 0 ? <Navigate to={items[0].to} replace /> : <Navigate to="/" replace />;
}
