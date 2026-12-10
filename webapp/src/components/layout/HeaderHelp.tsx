import { useRef } from 'react';
import { ChevronDown, Clock, Mail, MapPin, MessageCircle, Phone, X } from 'lucide-react';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { SUPPORT_AREA, SUPPORT_EMAIL, SUPPORT_HOURS, SUPPORT_PHONE, SUPPORT_PHONE_URL, SUPPORT_WHATSAPP_URL } from '@/lib/supportContact';

export function HeaderHelp() {
  const dialog = useRef<HTMLDialogElement>(null);
  const contactClass = 'flex min-w-0 items-start gap-3 rounded-xl border border-brand-hairline p-3 hover:bg-brand-navy-soft focus-visible:outline-2 focus-visible:outline-brand-navy';

  return (
    <>
      <button type="button" aria-haspopup="dialog" aria-controls="header-help"
        onClick={() => dialog.current?.showModal()} className="inline-flex items-center gap-1.5 hover:underline">
        <Phone size={14} aria-hidden /> Need Help?<ChevronDown size={13} aria-hidden />
      </button>
      <dialog ref={dialog} id="header-help" aria-labelledby="header-help-title"
        className="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-xl overscroll-contain rounded-2xl border border-brand-hairline bg-brand-surface p-5 text-brand-ink shadow-xl backdrop:bg-slate-950/50 sm:p-6">
        <div className="flex items-start justify-between gap-3">
          <div>
            <h2 id="header-help-title" className="text-xl font-extrabold sm:text-2xl">Need help?</h2>
            <p className="mt-1 text-sm text-brand-charcoal">Contact Domlur.com for help with your account or a listing.</p>
          </div>
          <form method="dialog">
            <button type="submit" aria-label="Close help" className="grid size-10 place-items-center rounded-lg hover:bg-brand-canvas">
              <X size={20} aria-hidden />
            </button>
          </form>
        </div>

        <div className="mt-5 grid gap-2 sm:grid-cols-2">
          <a href={SUPPORT_PHONE_URL} className={contactClass}>
            <Phone size={18} aria-hidden className="mt-0.5 shrink-0 text-brand-navy" />
            <span><span className="block text-xs text-brand-charcoal">Call support</span><span className="font-bold text-brand-navy">{SUPPORT_PHONE}</span></span>
          </a>
          <a href={SUPPORT_WHATSAPP_URL} target="_blank" rel="noopener noreferrer" className={contactClass}>
            <MessageCircle size={18} aria-hidden className="mt-0.5 shrink-0 text-emerald-600" />
            <span><span className="block text-xs text-brand-charcoal">WhatsApp us (opens in a new tab)</span><span className="font-bold text-brand-navy">Chat on WhatsApp</span></span>
          </a>
          <a href={`mailto:${SUPPORT_EMAIL}`} className={`${contactClass} sm:col-span-2`}>
            <Mail size={18} aria-hidden className="mt-0.5 shrink-0 text-brand-navy" />
            <span className="min-w-0"><span className="block text-xs text-brand-charcoal">Email support</span><span className="break-words font-bold text-brand-navy">{SUPPORT_EMAIL}</span></span>
          </a>
        </div>
        <ul className="mt-3 grid gap-1.5 text-sm text-brand-charcoal">
          <li className="flex items-start gap-2"><Clock size={16} aria-hidden className="mt-0.5 shrink-0 text-brand-muted" /><span><strong className="text-brand-ink">Support hours:</strong> {SUPPORT_HOURS}</span></li>
          <li className="flex items-start gap-2"><MapPin size={16} aria-hidden className="mt-0.5 shrink-0 text-brand-muted" /><span><strong className="text-brand-ink">Serving:</strong> {SUPPORT_AREA}</span></li>
        </ul>
        <p className="mt-3 text-sm text-brand-charcoal">When contacting us about a listing, include its link and a short description of the issue.</p>

        <h3 className="mt-5 text-sm font-bold">Common questions</h3>
        <div className="mt-2 divide-y divide-brand-hairline border-y border-brand-hairline text-sm">
          <details>
            <summary className="cursor-pointer py-3 font-semibold">How do I reset my password?</summary>
            <p className="pb-3 text-brand-charcoal">On the login page, choose <strong>Forgot password?</strong> and enter the email address you used to sign up.</p>
          </details>
          <details>
            <summary className="cursor-pointer py-3 font-semibold">How do I post a listing?</summary>
            <p className="pb-3 text-brand-charcoal">
              {MARKETPLACE_ENABLED
                ? 'Sign in, then choose Post Property on desktop or Post Ad on mobile. If prompted, add your business first. Pick a category, fill in the details and submit for review.'
                : 'Choose List Your Property and sign in to apply as a property manager. Once approved, open your dashboard to create a listing.'}
            </p>
          </details>
          {MARKETPLACE_ENABLED && (
            <details>
              <summary className="cursor-pointer py-3 font-semibold">How do I report a directory listing?</summary>
              <p className="pb-3 text-brand-charcoal">Sign in, open the listing, and choose <strong>Report this listing</strong>. Choose a reason and send it for review.</p>
            </details>
          )}
          {MARKETPLACE_ENABLED && (
            <details>
              <summary className="cursor-pointer py-3 font-semibold">How do I contact an owner or apply for a job?</summary>
              <p className="pb-3 text-brand-charcoal">Open the listing and use the buttons on it (Call, Message, Send enquiry, or Apply for jobs). Some contact details need an active contact pass; viewing listings is always free.</p>
            </details>
          )}
          {MARKETPLACE_ENABLED && (
            <details>
              <summary className="cursor-pointer py-3 font-semibold">How do I advertise my business?</summary>
              <p className="pb-3 text-brand-charcoal">Email <a href={`mailto:${SUPPORT_EMAIL}`} className="font-semibold text-brand-navy hover:underline">{SUPPORT_EMAIL}</a> with your business name and the category you want to appear in, and we will get back to you.</p>
            </details>
          )}
        </div>
      </dialog>
    </>
  );
}
