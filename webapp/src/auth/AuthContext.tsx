import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { authApi } from '@/api/auth';
import { ApiException, isSignedIn, setToken } from '@/api/client';
import type { User } from '@/types/models';

interface AuthState {
  user: User | null;
  loading: boolean;
  isAuthenticated: boolean;
  hasRole: (...roles: string[]) => boolean;
  loginWithToken: (token: string, user: User) => void;
  logout: () => Promise<void>;
  refresh: () => Promise<void>;
}

const AuthContext = createContext<AuthState | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);

  const refresh = useCallback(async () => {
    if (!isSignedIn()) {
      setUser(null);
      setLoading(false);
      return;
    }
    try {
      const me = await authApi.me();
      setUser(me);
    } catch (err) {
      // Only a rejected token ends the session. A network blip or a server error at page load must not sign the user out.
      if (err instanceof ApiException && (err.status === 401 || err.status === 403)) {
        setToken(null);
      }
      setUser(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    refresh();
  }, [refresh]);

  const loginWithToken = useCallback((token: string, loggedInUser: User) => {
    setToken(token);
    setUser(loggedInUser);
  }, []);

  const logout = useCallback(async () => {
    try {
      await authApi.logout();
    } catch {
      // Token may already be invalid server-side — clearing it locally is what matters.
    }
    setToken(null);
    setUser(null);
  }, []);

  const hasRole = useCallback((...roles: string[]) => Boolean(user?.roles.some((r) => roles.includes(r))), [user]);

  return (
    <AuthContext.Provider value={{ user, loading, isAuthenticated: user !== null, hasRole, loginWithToken, logout, refresh }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within an AuthProvider');
  return ctx;
}
