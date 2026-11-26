import {
  Briefcase,
  Building2,
  Car,
  GraduationCap,
  PawPrint,
  Shirt,
  Smartphone,
  Sofa,
  Sprout,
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
  smartphone: Smartphone,
  car: Car,
  sofa: Sofa,
  briefcase: Briefcase,
  shirt: Shirt,
  'paw-print': PawPrint,
  sprout: Sprout,
  'graduation-cap': GraduationCap,
};

export function categoryIcon(key: string | null | undefined): LucideIcon {
  return (key && ICONS[key]) || LayoutGrid;
}
