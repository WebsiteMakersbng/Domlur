import { useEffect, useRef } from 'react';
import { Outlet, useLocation, useNavigationType } from 'react-router-dom';
import { Header } from './Header';
import { Footer } from './Footer';
import { PhoneRequiredGate } from './PhoneRequiredGate';
import { useAuth } from '@/auth/AuthContext';

export function Layout() {
  const { user } = useAuth();
  const { pathname, hash } = useLocation();
  const navigation = useNavigationType();
  const lastPath = useRef(pathname);

  // Client-side navigation does not move keyboard focus by itself: it would be left on a removed
  // element (<body>), so the next Tab restarts at the top of the header. Move it to the page content.
  // Compares against the previous path (not a "first render" flag) so React StrictMode's double-run
  // of effects in development cannot steal focus on the initial page load.
  useEffect(() => {
    if (lastPath.current === pathname) return;
    lastPath.current = pathname;
    document.getElementById('main-content')?.focus({ preventScroll: true });
  }, [pathname]);

  // A new page opens at its top, and /#section links go to their section. Back and Forward (POP) keep the browser's own
  // position. The About Domlur tabs are one page with several addresses and look after their own position.
  const scrolledFor = useRef(pathname);
  useEffect(() => {
    const from = scrolledFor.current;
    scrolledFor.current = pathname;
    if (hash) {
      document.getElementById(decodeURIComponent(hash.slice(1)))?.scrollIntoView();
      return;
    }
    if (navigation === 'POP' || from === pathname) return;
    if (from.startsWith('/about') && pathname.startsWith('/about')) return;
    window.scrollTo(0, 0);
  }, [pathname, hash, navigation]);

  return (
    <div className="flex min-h-screen flex-col bg-brand-canvas pb-16 lg:pb-0">
      {/* Keyboard users can jump past the header menus (whose dropdowns open on focus). */}
      <a
        href="#main-content"
        onClick={(e) => {
          e.preventDefault();
          const main = document.getElementById('main-content');
          main?.focus();
          main?.scrollIntoView();
        }}
        className="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[200] focus:rounded-lg focus:bg-brand-navy focus:px-4 focus:py-2 focus:text-sm focus:font-bold focus:text-white focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-brand-amber"
      >
        Skip to main content
      </a>
      <Header />
      <main id="main-content" tabIndex={-1} className="flex-1 outline-none">
        <Outlet />
      </main>
      <Footer />
      {user?.phone_required && <PhoneRequiredGate />}
    </div>
  );
}
