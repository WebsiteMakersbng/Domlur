import { Link } from 'react-router-dom';
import { Facebook, Instagram, Linkedin, Mail, MapPin, MessageCircle, Phone, Youtube } from 'lucide-react';
import { BrandLogo } from '@/components/BrandLogo';

import { MARKETPLACE_ENABLED as MARKETPLACE } from '@/lib/flags';
import { SUPPORT_EMAIL, SUPPORT_PHONE, SUPPORT_PHONE_URL } from '@/lib/supportContact';

// Only links that lead somewhere real. Privacy and Terms pages do not exist yet, so they are not listed.
const COLUMNS: { title: string; links: { label: string; to: string }[] }[] = [
  {
    title: 'Explore',
    links: [
      { label: 'About Domlur', to: '/about' },
      { label: 'Listings', to: '/browse' },
      { label: 'Real Estate', to: MARKETPLACE ? '/directory/real-estate' : '/browse' },
      { label: 'Local Updates', to: '/#local-updates' },
      { label: 'Community', to: '/#community' },
      { label: 'Saved', to: '/saved' },
    ],
  },
  {
    title: 'For Businesses',
    links: [
      { label: 'List Your Business', to: MARKETPLACE ? '/vendor' : '/become-pm' },
      { label: 'List Your Property', to: '/become-pm' },
      { label: 'Property Manager', to: '/pm' },
      { label: 'Business Login', to: '/login' },
    ],
  },
  {
    title: 'Helpful Links',
    links: [
      { label: 'Log in', to: '/login' },
      { label: 'My Profile', to: '/profile' },
      { label: 'Messages', to: '/messages' },
      { label: 'Applications', to: '/applications' },
    ],
  },
];

export function Footer() {
  const year = new Date().getFullYear();

  return (
    // Not shown on phones (below 768 px): the bottom tab bar is the navigation there.
    <footer className="mt-16 hidden border-t-4 border-brand-amber-bright bg-brand-navy-dark text-white/80 md:block">
      <div className="mx-auto grid max-w-6xl grid-cols-2 gap-8 px-4 py-12 md:grid-cols-3 lg:grid-cols-5">
        <div className="col-span-2 md:col-span-1">
          <BrandLogo inverted compact />
          <p className="mt-4 text-sm leading-relaxed text-white/70">
            Your one-stop guide for everything in Domlur. Discover, connect and stay updated.
          </p>
          <div className="mt-4 flex gap-3">
            {[Facebook, Instagram, Youtube, MessageCircle, Linkedin].map((Icon, i) => (
              <span key={i} aria-hidden className="flex h-8 w-8 items-center justify-center rounded-full border border-white/40 text-white">
                <Icon className="h-4 w-4" />
              </span>
            ))}
          </div>
        </div>

        {COLUMNS.map((col) => (
          <div key={col.title}>
            <h3 className="text-sm font-bold text-white">{col.title}</h3>
            <ul className="mt-3 space-y-2 text-sm">
              {col.links.map((l) => (
                <li key={l.label}>
                  <Link to={l.to} className="inline-block transition duration-200 hover:translate-x-1 hover:text-white hover:underline">
                    {l.label}
                  </Link>
                </li>
              ))}
            </ul>
          </div>
        ))}

        <div className="col-span-2 md:col-span-1">
          <h3 className="text-sm font-bold text-white">Contact Us</h3>
          <ul className="mt-3 space-y-3 text-sm">
            <li>
              <a href={SUPPORT_PHONE_URL} className="flex items-center gap-2 transition-colors hover:text-white hover:underline">
                <Phone className="h-4 w-4 shrink-0" /> {SUPPORT_PHONE}
              </a>
            </li>
            <li>
              <a href={`mailto:${SUPPORT_EMAIL}`} className="flex items-center gap-2 transition-colors hover:text-white hover:underline">
                <Mail className="h-4 w-4 shrink-0" /> {SUPPORT_EMAIL}
              </a>
            </li>
            <li className="flex items-start gap-2">
              <MapPin className="mt-0.5 h-4 w-4 shrink-0" /> Domlur, Bengaluru – 560071
            </li>
          </ul>
        </div>
      </div>

      <div className="border-t border-white/10">
        <div className="mx-auto flex max-w-6xl flex-col items-center justify-between gap-2 px-4 py-4 text-xs text-white/60 sm:flex-row">
          <span>&copy; {year} Domlur.com. All Rights Reserved.</span>
          <span>
            Made with <span className="text-brand-amber-bright">♥</span> for Domlur
          </span>
        </div>
      </div>
    </footer>
  );
}
