import {
  BarChart3,
  CalendarCheck,
  ClipboardList,
  CreditCard,
  House,
  LayoutDashboard,
  Megaphone,
  MessageSquareText,
  ShieldCheck,
  Target,
  Users,
  Wrench,
  HardHat,
} from 'lucide-react';
import { SidebarLayout, type SidebarItem } from '@/components/layout/SidebarLayout';

const ITEMS: SidebarItem[] = [
  { to: '/pm', label: 'Overview', icon: LayoutDashboard, end: true },
  { to: '/pm/listings', label: 'Listings', icon: House },
  { to: '/pm/leads', label: 'Leads', icon: Target },
  { to: '/pm/applications', label: 'Applications', icon: ClipboardList },
  { to: '/pm/tenants', label: 'Tenants', icon: Users },
  { to: '/pm/dues', label: 'Dues', icon: CreditCard },
  { to: '/pm/kyc', label: 'KYC', icon: ShieldCheck },
  { to: '/pm/reviews', label: 'Reviews', icon: MessageSquareText },
  { to: '/pm/technicians', label: 'Technicians', icon: HardHat },
  { to: '/pm/maintenance', label: 'Maintenance', icon: Wrench },
  { to: '/pm/announcements', label: 'Announcements', icon: Megaphone },
  { to: '/pm/visits', label: 'Visits', icon: CalendarCheck },
  { to: '/pm/reports', label: 'Reports', icon: BarChart3 },
];

export function PmLayout() {
  return <SidebarLayout title="Property Manager" items={ITEMS} />;
}
