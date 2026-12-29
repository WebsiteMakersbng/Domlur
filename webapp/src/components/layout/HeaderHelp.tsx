import { useRef, useState, type ReactNode } from 'react';
import { ChevronDown, Clock, Headset, Lightbulb, Mail, MapPin, MessageCircle, Phone, X, type LucideIcon } from 'lucide-react';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { SUPPORT_AREA, SUPPORT_EMAIL, SUPPORT_HOURS, SUPPORT_PHONE, SUPPORT_PHONE_URL, SUPPORT_WHATSAPP_URL, supportIsOpen } from '@/lib/supportContact';

const CONTACTS: { label: string; value: string; href: string; icon: LucideIcon; look: string; newTab?: boolean }[] = [
  { label: 'Call support', value: SUPPORT_PHONE, href: SUPPORT_PHONE_URL, icon: Phone, look: 'bg-brand-navy-soft text-brand-navy group-hover:bg-brand-navy' },
  { label: 'WhatsApp us', value: 'Start a chat', href: SUPPORT_WHATSAPP_URL, icon: MessageCircle, look: 'bg-emerald-50 text-emerald-700 group-hover:bg-emerald-700', newTab: true },
  { label: 'Email support', value: SUPPORT_EMAIL, href: `mailto:${SUPPORT_EMAIL}`, icon: Mail, look: 'bg-brand-amber-soft text-brand-amber group-hover:bg-brand-amber' },
];

const QUESTIONS: { question: string; answer: ReactNode }[] = [
  { question: 'How do I reset my password?', answer: <>On the login page, choose <strong>Forgot password?</strong> and enter the email address you used to sign up.</> },
  {
    question: 'How do I post a listing?',
    answer: MARKETPLACE_ENABLED
      ? 'Sign in, then choose Post Property on desktop or Post Ad on mobile. If prompted, add your business first. Pick a category, fill in the details and submit for review.'
      : 'Choose List Your Property and sign in to apply as a property manager. Once approved, open your dashboard to create a listing.',
  },
  ...(MARKETPLACE_ENABLED ? [
    { question: 'How do I report a directory listing?', answer: <>Sign in, open the listing, and choose <strong>Report this listing</strong>. Choose a reason and send it for review.</> },
    { question: 'How do I contact an owner or apply for a job?', answer: 'Open the listing and use the buttons on it (Call, Message, Send enquiry, or Apply for jobs). Some contact details need an active contact pass; viewing listings is always free.' },
    { question: 'How do I advertise my business?', answer: <>Email <a href={`mailto:${SUPPORT_EMAIL}`} className="font-semibold text-brand-navy underline">{SUPPORT_EMAIL}</a> with your business name and the category you want to appear in, and we will get back to you.</> },
  ] : []),
];

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';

/** "Need Help?" in the top bar: a centred panel on larger screens, a bottom sheet on phones. */
export function HeaderHelp() {
  const dialog = useRef<HTMLDialogElement>(null);
  const title = useRef<HTMLHeadingElement>(null);
  const [isOpenNow, setIsOpenNow] = useState(false);

  const show = () => {
    setIsOpenNow(supportIsOpen());
    dialog.current?.showModal();
    // Start on the title, so opening it with a mouse does not draw a focus ring around the close button.
    title.current?.focus();
  };

  return (
    <>
      <button type="button" aria-haspopup="dialog" aria-controls="header-help" onClick={show} className="topbar-link group inline-flex items-center gap-1.5">
        <Phone size={14} aria-hidden className="text-orange-400 group-hover:animate-ring group-focus-visible:animate-ring" /> Need Help?
        <ChevronDown size={13} aria-hidden className="transition-transform duration-300 ease-soft group-hover:translate-y-0.5" />
      </button>
      {/* The dialog itself has no padding, so a click that lands on it (not on its content) is a click outside. */}
      <dialog ref={dialog} id="header-help" aria-labelledby="header-help-title" onClick={(e) => { if (e.target === e.currentTarget) e.currentTarget.close(); }}
        className="dialog-motion m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-2xl flex-col overflow-hidden rounded-3xl bg-brand-surface text-brand-ink shadow-2xl backdrop:bg-brand-navy-dark/60 backdrop:backdrop-blur-sm open:flex max-sm:mb-0 max-sm:w-full max-sm:max-w-none max-sm:rounded-b-none">
        <div className="relative isolate flex shrink-0 items-center gap-4 overflow-hidden bg-gradient-to-br from-brand-navy to-brand-navy-dark p-5 text-white sm:p-6">
          <span aria-hidden className="absolute -right-10 -top-16 -z-10 h-44 w-44 rounded-full bg-white/5" />
          <span aria-hidden className="absolute -bottom-20 right-16 -z-10 h-40 w-40 rounded-full bg-brand-amber-bright/15" />
          <span aria-hidden className="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-white/15 text-orange-300 ring-1 ring-white/25 sm:h-14 sm:w-14"><Headset className="h-6 w-6 sm:h-7 sm:w-7" /></span>
          <div className="min-w-0 flex-1">
            <h2 ref={title} tabIndex={-1} id="header-help-title" className="text-xl font-extrabold tracking-tight outline-none sm:text-2xl">Need help?</h2>
            <p className="mt-0.5 text-sm text-white/90">Contact Domlur.com for help with your account or a listing.</p>
          </div>
          <form method="dialog" className="self-start">
            <button type="submit" aria-label="Close help" className="group grid size-10 place-items-center rounded-full bg-white/10 transition-colors hover:bg-white hover:text-brand-navy active:scale-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
              <X size={20} aria-hidden className="transition-transform duration-300 ease-soft group-hover:rotate-90" />
            </button>
          </form>
        </div>

        <div className="min-h-0 overflow-y-auto overscroll-contain p-4 sm:p-6">
          <div className="grid gap-2.5 sm:grid-cols-3 sm:gap-3">
            {CONTACTS.map(({ label, value, href, icon: Icon, look, newTab }) => (
              <a key={label} href={href} {...(newTab ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
                className={`group flex min-w-0 items-center gap-3.5 rounded-2xl border border-brand-hairline p-3 transition duration-300 ease-soft hover:-translate-y-0.5 hover:border-brand-navy/30 hover:shadow-lg active:scale-[0.98] sm:flex-col sm:gap-2.5 sm:px-2 sm:py-5 sm:text-center ${focusRing}`}>
                <span aria-hidden className={`grid h-11 w-11 shrink-0 place-items-center rounded-full transition duration-300 ease-soft group-hover:scale-110 group-hover:text-white sm:h-12 sm:w-12 ${look}`}><Icon size={20} /></span>
                <span className="min-w-0">
                  <span className="block text-xs text-brand-charcoal">{label}{newTab && <span className="sr-only"> (opens in a new tab)</span>}</span>
                  <span className="block break-words text-sm font-bold text-brand-ink transition-colors group-hover:text-brand-navy">{value}</span>
                </span>
              </a>
            ))}
          </div>

          <ul className="mt-3 grid overflow-hidden rounded-2xl border border-brand-hairline bg-brand-canvas text-sm max-sm:divide-y sm:grid-cols-2 sm:divide-x divide-brand-hairline">
            <li className="flex items-start gap-3 p-4">
              <span aria-hidden className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-white text-brand-navy shadow-sm"><Clock size={17} /></span>
              <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 text-xs text-brand-charcoal">
                  Support hours
                  <span className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-bold ${isOpenNow ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700'}`}>
                    <span aria-hidden className="relative h-1.5 w-1.5">
                      {isOpenNow && <span className="absolute -inset-1 animate-radar rounded-full bg-emerald-500/60" />}
                      <span className={`absolute inset-0 rounded-full ${isOpenNow ? 'bg-emerald-600' : 'bg-slate-500'}`} />
                    </span>
                    {isOpenNow ? 'Open now' : 'Closed now'}
                  </span>
                </div>
                <p className="mt-0.5 font-bold text-brand-ink">{SUPPORT_HOURS}</p>
              </div>
            </li>
            <li className="flex items-start gap-3 p-4">
              <span aria-hidden className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-white text-brand-navy shadow-sm"><MapPin size={17} /></span>
              <div className="min-w-0">
                <div className="py-0.5 text-xs text-brand-charcoal">Serving</div>
                <p className="mt-0.5 font-bold text-brand-ink">{SUPPORT_AREA}</p>
              </div>
            </li>
          </ul>
          <p className="mt-3 flex items-start gap-2.5 rounded-xl border-l-4 border-brand-amber-bright bg-brand-amber-soft px-3.5 py-3 text-sm text-brand-charcoal">
            <Lightbulb size={17} aria-hidden className="mt-0.5 shrink-0 text-brand-amber" />
            <span className="text-pretty"><strong className="text-brand-ink">Asking about a listing?</strong> Include its link and a short description of the issue.</span>
          </p>

          <h3 className="mt-6 text-base font-extrabold">Common questions</h3>
          <div className="mt-3 grid gap-2 text-sm">
            {QUESTIONS.map(({ question, answer }) => (
              // One shared name: opening a question closes the one before it.
              <details key={question} name="header-help" className="details-motion group rounded-xl border border-brand-hairline transition-colors open:border-brand-navy/30 open:bg-brand-navy-soft/50 hover:border-brand-navy/30">
                <summary className={`flex cursor-pointer list-none items-center justify-between gap-3 rounded-xl px-4 py-3 font-semibold transition-colors hover:text-brand-navy group-open:text-brand-navy [&::-webkit-details-marker]:hidden ${focusRing}`}>
                  {question}
                  <span aria-hidden className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand-canvas text-brand-navy transition duration-300 ease-soft group-open:rotate-180 group-open:bg-brand-navy group-open:text-white"><ChevronDown size={16} /></span>
                </summary>
                <p className="px-4 pb-4 leading-relaxed text-brand-charcoal">{answer}</p>
              </details>
            ))}
          </div>
        </div>
      </dialog>
    </>
  );
}
