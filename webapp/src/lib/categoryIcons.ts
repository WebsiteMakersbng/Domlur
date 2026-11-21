import {
  Building2,
  Dumbbell,
  House,
  LayoutGrid,
  Scissors,
  ShoppingCart,
  Stethoscope,
  Utensils,
  Wrench,
  type LucideIcon,
} from 'lucide-react';

/** Maps the category `icon` key (stored in the DB, editable by staff) to a lucide icon; unknown keys fall back to a generic grid. */
const ICONS: Record<string, LucideIcon> = {
  utensils: Utensils,
  house: House,
  'building-2': Building2,
  stethoscope: Stethoscope,
  dumbbell: Dumbbell,
  'shopping-cart': ShoppingCart,
  scissors: Scissors,
  wrench: Wrench,
};

export function categoryIcon(key: string | null | undefined): LucideIcon {
  return (key && ICONS[key]) || LayoutGrid;
}
