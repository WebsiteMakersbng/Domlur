import { Link } from 'react-router-dom';
import { Facebook, Instagram, Mail, MapPin, MessageCircle, Phone, Youtube } from 'lucide-react';
import { BrandLogo } from '@/components/BrandLogo';

const COLUMNS: { title: string; links: { label: string; to: string }[] }[] = [
  {
    title: 'Explore',
    links: [
      { label: 'Listings', to: '/browse' },
      { label: 'Real Estate', to: '/browse' },
      { label: 'Saved', to: '/saved' },
      { label: 'Messages', to: '/messages' },
    ],
  },
  {
    title: 'For Owners',
    links: [
      { label: 'List Your Property', to: '/become-pm' },
      { label: 'Property Manager', to: '/pm' },
      { label: 'Tenant Portal', to: '/tenant' },
      { label: 'Admin Panel', to: '/admin/pm-applications' },
    ],
  },
  {
    title: 'Helpful Links',
    links: [
      { label: 'Log in', to: '/login' },
      { label: 'My Profile', to: '/profile' },
      { label: 'Applications', to: '/applications' },
    ],
  },
];

export function Footer() {
  const year = new Date().getFullYear();

  return (
    <footer className="mt-16 bg-brand-navy-dark text-white/80">
      <div className="mx-auto grid max-w-6xl grid-cols-2 gap-8 px-4 py-12 md:grid-cols-5">
        <div className="col-span-2 md:col-span-1">
          <BrandLogo inverted compact />
          <p className="mt-4 text-sm leading-relaxed text-white/70">
            Your one-stop guide for everything in Domlur. Discover, connect and stay updated.
          </p>
          <div className="mt-4 flex gap-3">
            {[Facebook, Instagram, MessageCircle, Youtube].map((Icon, i) => (
              <span key={i} className="flex h-8 w-8 items-center justify-center rounded-full bg-white/10 text-white">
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
                  <Link to={l.to} className="hover:text-brand-amber">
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
              <a href="tel:+917386258844" className="flex items-center gap-2 hover:text-brand-amber">
                <Phone className="h-4 w-4 shrink-0" /> +91 73862 58844
              </a>
            </li>
            <li>
              <a href="mailto:hello@domlur.com" className="flex items-center gap-2 hover:text-brand-amber">
                <Mail className="h-4 w-4 shrink-0" /> hello@domlur.com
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
            Made with <span className="text-brand-amber">♥</span> for Domlur
          </span>
        </div>
      </div>
    </footer>
  );
}
