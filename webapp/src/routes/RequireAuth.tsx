import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '@/auth/AuthContext';

export function RequireAuth() {
  const { isAuthenticated, loading } = useAuth();
  const location = useLocation();

  if (loading) return null;
  if (!isAuthenticated) return <Navigate to="/login" state={{ from: location }} replace />;

  return <Outlet />;
}

export function RequireRole({ roles }: { roles: string[] }) {
  const { hasRole, loading } = useAuth();

  if (loading) return null;
  if (!hasRole(...roles)) return <Navigate to="/" replace />;

  return <Outlet />;
}

/** Allows staff holding ANY of the given marketplace permissions (server enforces the same check). */
export function RequirePermission({ permissions }: { permissions: string[] }) {
  const { user, loading } = useAuth();

  if (loading) return null;
  if (!permissions.some((p) => user?.permissions?.includes(p))) return <Navigate to="/" replace />;

  return <Outlet />;
}
