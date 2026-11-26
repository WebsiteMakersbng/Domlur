import {
  AirVent, Armchair, Bed, Bike, Briefcase, Building, Building2, Bug, Car, Clock, CookingPot, Cog, DoorClosed,
  Droplets, FileSignature, Flower2, GraduationCap, Hammer, House, LampDesk, LandPlot, PaintRoller, ShoppingBag, Sofa,
  SprayCan, Store, Truck, User, UserRound, Users, UtensilsCrossed, WashingMachine, Wrench, Zap, type LucideIcon,
} from 'lucide-react';

/**
 * What each header category chip shows on hover (desktop): the category's "type" choices, each linking to the
 * category page already filtered, with Rent / Buy / Lease shortcuts where the category has them. The choices come from
 * the category's own fields (so staff edits show up here); this file only adds friendlier labels, icons and the
 * promo card.
 */
export type MegaMenu = {
  /** Directory category whose fields fill the menu. */
  slug: string;
  heading: string;
  /** Only these values of the type field, in this order (all of them when absent). */
  only?: string[];
  /** Friendlier names for type values, e.g. Flat → Apartments & Flats. */
  names?: Record<string, string>;
  /** Hide the Rent / Buy / Lease shortcuts. */
  noIntent?: boolean;
  seeAll: { label: string; to: string };
  promo: { title: string; text: string; cta: string; to: string; icon: LucideIcon; photo: string };
};

/** Pictures in public/menu (sources in CREDITS.md there), named "<category slug>-<value in kebab case>". */
const MENU_PHOTOS = new Set([
  'home-furniture-bed',
  'home-furniture-chair',
  'home-furniture-decor',
  'home-furniture-dining-table',
  'home-furniture-kitchenware',
  'home-furniture-sofa',
  'home-furniture-study-table',
  'home-furniture-wardrobe',
  'home-services-ac-repair',
  'home-services-appliance-repair',
  'home-services-carpentry',
  'home-services-cleaning',
  'home-services-electrical',
  'home-services-painting',
  'home-services-pest-control',
  'home-services-plumbing',
  'jobs-contract',
  'jobs-full-time',
  'jobs-internship',
  'jobs-part-time',
  'pg-rentals-any',
  'pg-rentals-men',
  'pg-rentals-women',
  'real-estate-commercial',
  'real-estate-flat',
  'real-estate-office',
  'real-estate-plot',
  'real-estate-shop',
  'real-estate-villa',
  'vehicles-bicycle',
  'vehicles-bike',
  'vehicles-car',
  'vehicles-commercial',
  'vehicles-scooter',
  'vehicles-spare-parts',
]);

/** Plain photo crops; every other picture is a transparent cut-out shown on a soft circle. */
const FULL_PHOTOS = new Set<string>();

/** The picture for a type choice, or null when there is none (an option staff added later keeps its icon). */
export function optionPhoto(slug: string, value: string): { src: string; cutout: boolean } | null {
  const name = `${slug}-${value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')}`;
  return MENU_PHOTOS.has(name) ? { src: `/menu/${name}.webp`, cutout: !FULL_PHOTOS.has(name) } : null;
}

export const INTENT_LABEL: Record<string, string> = { Rent: 'Rent', Sale: 'Buy', Lease: 'Lease' };

/** Icons for one category's type choices where a value means something else elsewhere ("Commercial"). */
export const OPTION_ICON_IN: Record<string, Record<string, LucideIcon>> = {
  vehicles: { Commercial: Truck },
};

/** Icons for the type choices; anything not listed uses the chip's own icon. */
export const OPTION_ICON: Record<string, LucideIcon> = {
  Flat: Building2, Villa: House, Plot: LandPlot, Commercial: Store, Office: Building, Shop: ShoppingBag,
  Men: User, Women: UserRound, Any: Users,
  Plumbing: Droplets, Electrical: Zap, Cleaning: SprayCan, Carpentry: Hammer, Painting: PaintRoller,
  'Pest control': Bug, 'AC repair': AirVent, 'Appliance repair': WashingMachine,
  Car, Bike, Scooter: Bike, Bicycle: Bike, 'Spare parts': Cog,
  Sofa, Bed, Wardrobe: DoorClosed, 'Dining table': UtensilsCrossed, 'Study table': LampDesk, Chair: Armchair,
  Decor: Flower2, Kitchenware: CookingPot,
  'Full-time': Briefcase, 'Part-time': Clock, Contract: FileSignature, Internship: GraduationCap,
};

const dir = (slug: string) => `/directory/${slug}`;

/** Keyed by the chip's label in the header. */
export const MEGA_MENUS: Record<string, MegaMenu> = {
  'House/Flat': {
    slug: 'real-estate', heading: 'Homes', only: ['Flat', 'Villa', 'Plot'],
    names: { Flat: 'Apartments & Flats', Villa: 'Houses & Villas', Plot: 'Plots & Land' },
    seeAll: { label: 'See all in Real Estate', to: dir('real-estate') },
    promo: { title: 'Zero brokerage homes', text: 'Flats, villas and plots straight from owners in and around Domlur.', cta: 'Browse homes', to: '/browse?type=flat', icon: House, photo: '/menu/promo-homes.webp' },
  },
  'PG & Hostels': {
    slug: 'pg-rentals', heading: 'PG & Hostels', names: { Men: 'PG for Men', Women: 'PG for Women', Any: 'Co-living' }, noIntent: true,
    seeAll: { label: 'See all PGs & Hostels', to: dir('pg-rentals') },
    promo: { title: 'Move-in ready stays', text: 'Meals, Wi-Fi and housekeeping included. Compare and visit before you book.', cta: 'Find a PG', to: dir('pg-rentals'), icon: Bed, photo: '/menu/promo-pg.webp' },
  },
  Commercial: {
    slug: 'real-estate', heading: 'Commercial', only: ['Commercial', 'Office', 'Shop'],
    names: { Commercial: 'Commercial Spaces', Office: 'Offices', Shop: 'Shops' },
    seeAll: { label: 'See all commercial', to: `${dir('real-estate')}?a.property_type=Commercial` },
    promo: { title: 'Space for your business', text: 'Offices, shops and showrooms on Domlur\'s main roads.', cta: 'Post your space', to: '/post', icon: Store, photo: '/menu/promo-commercial.webp' },
  },
  Services: {
    slug: 'home-services', heading: 'Home services', noIntent: true,
    seeAll: { label: 'See all home services', to: dir('home-services') },
    promo: { title: 'Trusted local pros', text: 'Plumbers, electricians and cleaners near you, with real reviews.', cta: 'Find a pro', to: dir('home-services'), icon: Wrench, photo: '/menu/promo-services.webp' },
  },
  Vehicles: {
    slug: 'vehicles', heading: 'Vehicles', names: { Bike: 'Motorcycles', Scooter: 'Scooters', Bicycle: 'Bicycles', Car: 'Cars', Commercial: 'Commercial Vehicles' },
    seeAll: { label: 'See all in Vehicles', to: dir('vehicles') },
    promo: { title: 'Buy and sell vehicles', text: 'Cars, bikes and scooters from people near you.', cta: 'Post ad', to: '/post', icon: Car, photo: '/menu/promo-vehicles.webp' },
  },
  Furniture: {
    slug: 'home-furniture', heading: 'Home & Furniture',
    seeAll: { label: 'See all in Furniture', to: dir('home-furniture') },
    promo: { title: 'Furnish for less', text: 'Pre-loved sofas, beds and wardrobes, or rent what you need.', cta: 'Browse furniture', to: dir('home-furniture'), icon: Sofa, photo: '/menu/promo-furniture.webp' },
  },
  Jobs: {
    slug: 'jobs', heading: 'Jobs', noIntent: true, names: { Contract: 'Contract jobs', Internship: 'Internships' },
    seeAll: { label: 'See all jobs', to: dir('jobs') },
    promo: { title: 'Hiring nearby?', text: 'Reach people who live and work around Domlur.', cta: 'Post a job', to: '/post', icon: Briefcase, photo: '/menu/promo-jobs.webp' },
  },
};
