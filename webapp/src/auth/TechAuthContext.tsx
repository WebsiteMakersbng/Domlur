import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { techAuthApi, type Technician } from '@/api/techAuth';
import { isTechSignedIn, setTechToken } from '@/api/techClient';

/**
 * A completely separate auth context from the consumer AuthContext — own
 * state, own token, own /technician-auth/me. A technician session and a
 * PM/tenant/admin session in the same browser tab never interact: logging
 * out of one never touches the other, unlike when they shared localStorage
 * key + React context.
 */
interface TechAuthState {
  technician: Technician | null;
  loading: boolean;
  isAuthenticated: boolean;
  loginWithToken: (token: string, technician: Technician) => void;
  logout: () => Promise<void>;
  refresh: () => Promise<void>;
}

const TechAuthContext = createContext<TechAuthState | null>(null);

export function TechAuthProvider({ children }: { children: ReactNode }) {
  const [technician, setTechnician] = useState<Technician | null>(null);
  const [loading, setLoading] = useState(true);

  const refresh = useCallback(async () => {
    if (!isTechSignedIn()) {
      setTechnician(null);
      setLoading(false);
      return;
    }
    try {
      const me = await techAuthApi.me();
      setTechnician(me);
    } catch {
      setTechToken(null);
      setTechnician(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    refresh();
  }, [refresh]);

  const loginWithToken = useCallback((token: string, loggedInTechnician: Technician) => {
    setTechToken(token);
    setTechnician(loggedInTechnician);
  }, []);

  const logout = useCallback(async () => {
    try {
      await techAuthApi.logout();
    } catch {
      // Token may already be invalid server-side — clearing it locally is what matters.
    }
    setTechToken(null);
    setTechnician(null);
  }, []);

  return (
    <TechAuthContext.Provider value={{ technician, loading, isAuthenticated: technician !== null, loginWithToken, logout, refresh }}>
      {children}
    </TechAuthContext.Provider>
  );
}

export function useTechAuth(): TechAuthState {
  const ctx = useContext(TechAuthContext);
  if (!ctx) throw new Error('useTechAuth must be used within a TechAuthProvider');
  return ctx;
}
