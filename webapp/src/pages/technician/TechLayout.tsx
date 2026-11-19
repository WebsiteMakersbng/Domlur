import { Link, Outlet, useNavigate } from 'react-router-dom';
import { useTechAuth } from '@/auth/TechAuthContext';
import { BrandName } from '@/components/BrandName';

/**
 * A technician's whole job with this app is "see my assigned work, update
 * it" — the consumer Layout's Browse/Saved/Interested/Applications/"List a
 * property" nav is pure noise for them. This is its own minimal shell, not a
 * variant of Layout, so nothing here can drift back toward that clutter.
 */
export function TechLayout() {
  const { technician, logout } = useTechAuth();
  const navigate = useNavigate();

  async function handleLogout() {
    await logout();
    navigate('/tech/login');
  }

  return (
    <div className="flex min-h-screen flex-col bg-brand-canvas">
      <header className="sticky top-0 z-40 border-b border-brand-hairline bg-brand-surface/95 backdrop-blur">
        <div className="mx-auto flex h-16 max-w-3xl items-center justify-between px-4">
          <Link to="/tech" className="font-extrabold">
            <BrandName /> <span className="text-brand-muted">Technician</span>
          </Link>
          <div className="flex items-center gap-3">
            {technician?.name && <span className="hidden text-sm font-semibold text-brand-ink sm:inline">{technician.name}</span>}
            <button
              onClick={handleLogout}
              className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm font-semibold text-brand-charcoal hover:bg-brand-canvas"
            >
              Log out
            </button>
          </div>
        </div>
      </header>
      <main className="flex-1">
        <Outlet />
      </main>
    </div>
  );
}
