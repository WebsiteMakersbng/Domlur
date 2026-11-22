import { useEffect, useRef } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { ApiException } from '@/api/client';
import { billingApi, type SandboxOutcome } from '@/api/billing';
import type { BillingOrder } from '@/types/marketplace';
import { BTN_GHOST, BTN_PRIMARY, Notice } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';

const FAILURE_TEXT: Record<string, string> = {
  sandbox_declined: 'The sandbox payment was declined.',
  card_declined: 'The card was declined.',
};

/**
 * One sandbox payment. The status shown is ALWAYS what the server reports for the order: the buttons only ask the
 * sandbox simulator to send a signed event, and "confirmed" appears only after the server has verified it and granted access.
 */
export function CheckoutPanel({
  order,
  fetchOrder,
  onConfirmed,
  onChanged,
  onStatus,
}: {
  order: BillingOrder;
  fetchOrder: (id: string) => Promise<BillingOrder>;
  onConfirmed: (order: BillingOrder) => void;
  onChanged?: () => void;
  /** Called with the latest server-reported order whenever its status changes, so the page can enable Renew again. */
  onStatus?: (order: BillingOrder) => void;
}) {
  const { data = order, refetch } = useQuery({
    queryKey: ['billing-order', order.id],
    queryFn: () => fetchOrder(order.id),
    initialData: order,
    // Keep checking while the payment can still change on its own.
    refetchInterval: (q) => (q.state.data?.status === 'created' || q.state.data?.status === 'pending' ? 3000 : false),
  });

  const confirmedOnce = useRef(false);
  useEffect(() => {
    if (data.status === 'paid' && data.access_granted && !confirmedOnce.current) {
      confirmedOnce.current = true;
      onConfirmed(data);
    }
  }, [data, onConfirmed]);

  useEffect(() => {
    onStatus?.(data);
  }, [data, onStatus]);

  const simulate = useMutation({
    mutationFn: (outcome: SandboxOutcome) => billingApi.simulate(order.id, outcome),
    onSuccess: () => {
      void refetch();
      onChanged?.();
    },
  });
  const simulatorOff = simulate.error instanceof ApiException && simulate.error.status === 404;
  const busy = simulate.isPending;

  return (
    <section aria-label="Payment" className="space-y-3 rounded-xl border border-brand-hairline bg-brand-surface p-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="font-bold text-brand-ink">Sandbox payment · {data.amount}</h3>
        <span className="rounded bg-brand-hairline px-2 py-0.5 text-xs font-bold text-brand-charcoal-soft">TEST MODE · no real money</span>
      </div>

      <div aria-live="polite" data-testid="payment-status" data-status={data.status}>
        {data.status === 'paid' && data.access_granted && (
          <Notice tone="green" title="Payment confirmed">Your plan is active{data.paid_at ? ` (paid ${fmtDate(data.paid_at)})` : ''}.</Notice>
        )}
        {data.status === 'paid' && !data.access_granted && <Notice tone="navy" title="Payment received">Activating your plan…</Notice>}
        {data.status === 'pending' && (
          <Notice tone="amber" title="Payment pending">We are waiting for the payment to be confirmed. Nothing is unlocked until it is, and this page updates by itself.</Notice>
        )}
        {data.status === 'failed' && (
          <Notice tone="red" title="Payment failed">
            {FAILURE_TEXT[data.failure_code ?? ''] ?? 'The payment did not go through.'} You have not been charged and nothing was unlocked. You can try the payment again.
          </Notice>
        )}
        {data.status === 'created' && <Notice tone="navy" title="Waiting for payment">Choose a sandbox outcome below. Access is added only after the server verifies the payment.</Notice>}
      </div>

      {simulatorOff && (
        <Notice tone="amber" title="Sandbox payments are switched off">The test payment simulator is not enabled on this server, so this order cannot be paid here.</Notice>
      )}
      {simulate.error && !simulatorOff && <Notice tone="red">{errText(simulate.error)}</Notice>}

      {data.status !== 'paid' && !simulatorOff && (
        <div className="flex flex-wrap gap-2">
          <button type="button" className={BTN_PRIMARY} disabled={busy} onClick={() => simulate.mutate('paid')}>
            {data.status === 'failed' ? 'Try payment again (sandbox)' : `Pay ${data.amount} (sandbox)`}
          </button>
          {data.status === 'created' && (
            <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => simulate.mutate('pending')}>Simulate pending</button>
          )}
          {data.status !== 'failed' && (
            <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => simulate.mutate('failed')}>Simulate failure</button>
          )}
        </div>
      )}
    </section>
  );
}
