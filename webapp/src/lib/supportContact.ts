export const SUPPORT_PHONE = '+91 73862 58844';
export const SUPPORT_PHONE_URL = 'tel:+917386258844';
export const SUPPORT_EMAIL = 'hello@domlur.com';
export const SUPPORT_WHATSAPP_URL = 'https://wa.me/917386258844';
// Shown in the Need Help panel. Change here if the real hours or office differ.
export const SUPPORT_HOURS = 'Mon–Sat, 9:00 AM – 7:00 PM IST';
export const SUPPORT_AREA = 'Domlur, Bengaluru, Karnataka';

/** Whether support is open right now, in Bengaluru time. Keep in step with SUPPORT_HOURS above. */
export function supportIsOpen(now = new Date()): boolean {
  const ist = new Date(now.getTime() + 5.5 * 60 * 60 * 1000);
  const hour = ist.getUTCHours();
  return ist.getUTCDay() !== 0 && hour >= 9 && hour < 19;
}
