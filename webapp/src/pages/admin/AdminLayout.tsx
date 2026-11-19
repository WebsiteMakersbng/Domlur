import { BarChart3, ClipboardList, History, House, MessageSquareText, Settings, Ticket, Users } from 'lucide-react';
import { SidebarLayout, type SidebarItem } from '@/components/layout/SidebarLayout';

const ITEMS: SidebarItem[] = [
  { to: '/admin/pm-applications', label: 'PM Applications', icon: ClipboardList },
  { to: '/admin/listings', label: 'Listings', icon: House },
  { to: '/admin/users', label: 'Users', icon: Users },
  { to: '/admin/reviews', label: 'Reviews', icon: MessageSquareText },
  { to: '/admin/coupons', label: 'Coupons', icon: Ticket },
  { to: '/admin/settings', label: 'Settings', icon: Settings },
  { to: '/admin/reports', label: 'Reports', icon: BarChart3 },
  { to: '/admin/audit-log', label: 'Audit Log', icon: History },
];

export function AdminLayout() {
  return <SidebarLayout title="Admin" items={ITEMS} />;
}
