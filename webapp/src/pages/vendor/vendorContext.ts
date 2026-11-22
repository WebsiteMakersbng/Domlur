import { createContext, useContext } from 'react';
import type { VendorSummary } from '@/types/marketplace';

export const VendorContext = createContext<VendorSummary | null>(null);

/** The business the portal is currently showing (always one of the signed-in user's own). */
export function useVendor(): VendorSummary {
  const v = useContext(VendorContext);
  if (!v) throw new Error('useVendor must be used inside <VendorShell>');
  return v;
}
