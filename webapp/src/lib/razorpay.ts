import type { RazorpayOrder } from '@/api/leases';

declare global {
  interface Window {
    Razorpay: new (options: Record<string, unknown>) => { open: () => void };
  }
}

const SCRIPT_SRC = 'https://checkout.razorpay.com/v1/checkout.js';

/** Loaded lazily, only when a tenant actually opens the payment sheet — not on every page load. */
function loadRazorpayScript(): Promise<void> {
  if (window.Razorpay) return Promise.resolve();

  return new Promise((resolve, reject) => {
    const existing = document.querySelector(`script[src="${SCRIPT_SRC}"]`);
    if (existing) {
      existing.addEventListener('load', () => resolve());
      existing.addEventListener('error', () => reject(new Error('Could not load the payment provider.')));
      return;
    }
    const script = document.createElement('script');
    script.src = SCRIPT_SRC;
    script.onload = () => resolve();
    script.onerror = () => reject(new Error('Could not load the payment provider.'));
    document.body.appendChild(script);
  });
}

/**
 * Opens Razorpay's hosted Checkout for one order. The `handler` callback firing is
 * just a UI hint — the payment is only actually confirmed server-side once Razorpay's
 * webhook hits RentPaymentController::handleWebhook(), never trusted from the client alone.
 */
export async function payWithRazorpay(
  order: RazorpayOrder,
  tenantName: string,
  onDismiss: () => void
): Promise<void> {
  await loadRazorpayScript();

  const razorpay = new window.Razorpay({
    key: order.key_id,
    order_id: order.order_id,
    amount: order.amount,
    currency: order.currency,
    name: 'RentHub360',
    description: 'Rent payment',
    prefill: { name: tenantName },
    theme: { color: '#F5A623' },
    modal: { ondismiss: onDismiss },
    handler: onDismiss,
  });
  razorpay.open();
}
