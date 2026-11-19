import { Navigate, Outlet } from 'react-router-dom';
import { useTechAuth } from '@/auth/TechAuthContext';

/** The technician equivalent of RequireAuth/RequireRole, combined — there's
 *  only one role in this branch of the app, so no separate role check needed. */
export function RequireTechAuth() {
  const { isAuthenticated, loading } = useTechAuth();

  if (loading) return null;
  if (!isAuthenticated) return <Navigate to="/tech/login" replace />;

  return <Outlet />;
}
