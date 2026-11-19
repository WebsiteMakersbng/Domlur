import { Outlet } from 'react-router-dom';
import { Header } from './Header';
import { Footer } from './Footer';
import { PhoneRequiredGate } from './PhoneRequiredGate';
import { useAuth } from '@/auth/AuthContext';

export function Layout() {
  const { user } = useAuth();

  return (
    <div className="flex min-h-screen flex-col bg-brand-canvas">
      <Header />
      <main className="flex-1">
        <Outlet />
      </main>
      <Footer />
      {user?.phone_required && <PhoneRequiredGate />}
    </div>
  );
}
