import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { contactApi } from '@/api/marketplace';
import { billingApi } from '@/api/billing';
import { ApiException } from '@/api/client';
import { useAuth } from '@/auth/AuthContext';
import type { RevealedContact } from '@/types/marketplace';

const code = (e: unknown) => (e instanceof ApiException ? e.code : null);

/**
 * The one reveal flow for a listing's private contact, shared by the owner card and the Call button so both always agree.
 * Nothing contact-related is fetched for a signed-out visitor, opening the page never spends an unlock (only reveal() does),
 * and the revealed contact lives in the query cache in memory only (gcTime 0).
 */
export function useContactUnlock(slug: string, listingPath: string) {
  const { isAuthenticated } = useAuth();
  const qc = useQueryClient();

  // Free re-open of a contact already unlocked this period. 409 not_revealed / 402 plan_required just mean "locked".
  const reopened = useQuery({
    queryKey: ['marketplace', 'contact', slug],
    queryFn: () => contactApi.reopen(slug),
    enabled: isAuthenticated,
    retry: false,
    gcTime: 0,
    staleTime: 0,
  });
  const pass = useQuery({ queryKey: ['pass'], queryFn: billingApi.customer, enabled: isAuthenticated, retry: false });

  const reveal = useMutation({
    mutationFn: () => contactApi.reveal(slug),
    onSuccess: (c) => {
      qc.setQueryData<RevealedContact>(['marketplace', 'contact', slug], c);
      void qc.invalidateQueries({ queryKey: ['pass'] });
    },
  });

  const err = reveal.error ?? null;
  const contact = reveal.data ?? reopened.data ?? null;
  const access = pass.data?.access;
  const noPass = code(reopened.error) === 'plan_required' || code(err) === 'plan_required';

  return {
    isAuthenticated,
    contact,
    access,
    loginState: { from: listingPath },
    passHref: `/pass?return=${encodeURIComponent(listingPath)}`,
    checking: isAuthenticated && reopened.isLoading,
    noPass,
    expired: access?.state === 'expired',
    exhausted: code(err) === 'reveal_quota_exceeded',
    gone: code(reopened.error) === 'listing_not_found' || code(err) === 'listing_not_found',
    unavailable: code(err) === 'contact_unavailable',
    error: err,
    revealing: reveal.isPending,
    /** Spends one unlock (free if already unlocked this period). Resolves to null on failure; the state above explains why. */
    reveal: () => reveal.mutateAsync().catch(() => null),
    /** Like reveal(), but rejects with the API error so a caller can say exactly what went wrong. */
    revealOrThrow: () => reveal.mutateAsync(),
  };
}

export type ContactUnlock = ReturnType<typeof useContactUnlock>;
