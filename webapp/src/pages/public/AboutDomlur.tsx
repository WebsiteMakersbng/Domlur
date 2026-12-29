import { useEffect, useRef } from 'react';
import { Link, Navigate, useParams } from 'react-router-dom';
import {
  ArrowLeft, ArrowRight, Building2, BusFront, ChevronDown, Info, Landmark, MapPin, Route as RouteIcon, ScrollText, Shield, Star, Trees,
  type LucideIcon,
} from 'lucide-react';
import { ABOUT_CLOSING, ABOUT_DISCLAIMER, ABOUT_HERO, ABOUT_INTRO, ABOUT_SECTIONS, type AboutBlock } from '@/lib/aboutDomlur';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { PhotoCredit } from '@/components/PhotoCredit';

const ICONS: Record<string, LucideIcon> = {
  overview: Info,
  history: Landmark,
  inscriptions: ScrollText,
  'domlur-today': MapPin,
  'it-and-corporate': Building2,
  defence: Shield,
  'road-connectivity': RouteIcon,
  'public-transport': BusFront,
  'places-to-visit': Trees,
  'why-domlur': Star,
};

const pathOf = (index: number) => (index === 0 ? '/about' : `/about/${ABOUT_SECTIONS[index].slug}`);
const focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';

function Block({ block }: { block: AboutBlock }) {
  if (typeof block === 'string') return <p>{block}</p>;
  switch (block.type) {
    case 'heading':
      return <h3 className="pt-4 text-lg font-extrabold text-brand-ink sm:text-xl">{block.text}</h3>;
    case 'photo':
      return (
        <figure>
          <img src={block.photo.src} alt={block.photo.alt} width={1200} height={750} loading="lazy" className="aspect-[16/10] w-full rounded-xl bg-brand-canvas object-cover" />
          <figcaption className="mt-2 text-xs text-brand-charcoal-soft">
            {block.photo.caption}. <PhotoCredit credit={block.photo.credit} />
          </figcaption>
        </figure>
      );
    case 'facts':
      return (
        <dl className="divide-y divide-brand-hairline rounded-xl border border-brand-hairline bg-brand-canvas px-4">
          {block.items.map(([term, detail]) => (
            <div key={term} className="grid gap-x-4 gap-y-1 py-3 sm:grid-cols-[13rem_minmax(0,1fr)]">
              <dt className="font-bold text-brand-ink">{term}</dt>
              <dd>{detail}</dd>
            </div>
          ))}
        </dl>
      );
    case 'list':
      return <ul className="list-disc space-y-2 pl-5 marker:text-brand-amber">{block.items.map((item) => <li key={item}>{item}</li>)}</ul>;
    case 'chips':
      return (
        <ul className="flex flex-wrap gap-2">
          {block.items.map((item) => <li key={item} className="rounded-full bg-brand-navy-soft px-3.5 py-1.5 text-sm font-bold text-brand-navy">{item}</li>)}
        </ul>
      );
    case 'timeline':
      return (
        <ol className="ml-2 space-y-8 border-l-2 border-brand-hairline pl-6">
          {block.items.map((item) => (
            <li key={item.title} className="relative space-y-3">
              <span aria-hidden className="absolute -left-[33px] top-1.5 h-4 w-4 rounded-full border-4 border-brand-surface bg-brand-amber" />
              <h4 className="font-extrabold text-brand-ink">
                {item.title}{item.period && <span className="font-semibold text-brand-amber"> ({item.period})</span>}
              </h4>
              {item.body.map((text) => <p key={text}>{text}</p>)}
            </li>
          ))}
        </ol>
      );
    case 'cards': {
      const List = block.numbered ? 'ol' : 'ul';
      return (
        <List className="grid gap-3 sm:grid-cols-2">
          {block.items.map((item, i) => (
            <li key={item.title} className="rounded-xl border border-brand-hairline p-4">
              <h4 className="font-extrabold text-brand-ink">{block.numbered && `${i + 1}. `}{item.title}</h4>
              <p className="mt-1">{item.body}</p>
            </li>
          ))}
        </List>
      );
    }
    case 'place':
      return (
        <section className="space-y-4 border-t border-brand-hairline pt-6">
          <h3 className="text-lg font-extrabold text-brand-ink sm:text-xl">{block.title}</h3>
          {block.blocks.map((b, i) => <Block key={i} block={b} />)}
        </section>
      );
  }
}

/** The About Domlur article: one tab per section. Each tab has its own address, so it can be shared and Back works. */
export function AboutDomlur() {
  const { section: slug } = useParams();
  const index = slug ? ABOUT_SECTIONS.findIndex((s) => s.slug === slug) : 0;
  const section = ABOUT_SECTIONS[index];
  const tabs = useRef<HTMLElement>(null);
  const shown = useRef<number | null>(null);

  useEffect(() => {
    if (!section) return;
    const before = document.title;
    document.title = `${index === 0 ? 'About Domlur' : `${section.tab} | About Domlur`} | Domlur.com`;
    return () => { document.title = before; };
  }, [index, section]);

  useEffect(() => {
    const nav = tabs.current;
    if (!nav) return;
    // Arriving from a link further down another page (the footer) would otherwise open this one at the bottom.
    if (shown.current === null) window.scrollTo(0, 0);
    // From the Previous / Next links at the end of a section: go back up to the start of the new one.
    else if (shown.current !== index && nav.getBoundingClientRect().top < 0) nav.scrollIntoView();
    shown.current = index;
    // Phones: the tabs scroll sideways, so keep the open one in sight.
    const row = nav.firstElementChild as HTMLElement | null;
    const active = nav.querySelector<HTMLElement>('[aria-current="page"]');
    if (row && active) row.scrollLeft = active.offsetLeft - (row.clientWidth - active.offsetWidth) / 2;
  }, [index]);

  if (!section || (index === 0 && slug)) return <Navigate to="/about" replace />;

  const previous = index > 0 ? index - 1 : null;
  const next = index < ABOUT_SECTIONS.length - 1 ? index + 1 : null;
  const stepClass = `inline-flex min-h-11 items-center gap-2 rounded-lg border border-brand-hairline px-4 py-2 text-sm font-bold text-brand-navy hover:border-brand-navy/40 ${focusRing}`;

  return (
    <div className="pb-12">
      <section className="relative isolate overflow-hidden bg-brand-navy-dark text-white">
        <img src={ABOUT_HERO.src} alt="" className="absolute inset-0 -z-20 h-full w-full object-cover" />
        <div className="absolute inset-0 -z-10 bg-slate-950/65" />
        <div className="mx-auto max-w-6xl px-4 py-10 sm:py-14">
          <h1 className="text-3xl font-extrabold tracking-tight sm:text-5xl">About <span className="text-orange-400">Domlur</span></h1>
          <p className="mt-3 max-w-2xl text-base text-white/90 sm:text-lg">{ABOUT_INTRO}</p>
          <p className="mt-6 text-[11px]"><PhotoCredit credit={ABOUT_HERO.credit} className="rounded bg-slate-950/80 px-2 py-1" /></p>
        </div>
      </section>

      <nav ref={tabs} aria-label="About Domlur sections" className="scroll-mt-36 border-b border-brand-hairline bg-brand-surface">
        <ul className="relative mx-auto flex max-w-6xl gap-2 overflow-x-auto px-4 py-3 [scrollbar-width:none] lg:flex-wrap [&::-webkit-scrollbar]:hidden">
          {ABOUT_SECTIONS.map((s, i) => {
            const Icon = ICONS[s.slug];
            return (
              <li key={s.slug} className="shrink-0">
                <Link to={pathOf(i)} aria-current={i === index ? 'page' : undefined}
                  className={`inline-flex min-h-11 items-center gap-2 rounded-lg px-3.5 text-sm font-bold ${focusRing} ${i === index ? 'bg-brand-navy text-white' : 'text-brand-charcoal hover:bg-brand-navy-soft hover:text-brand-navy'}`}>
                  <Icon size={17} aria-hidden /> {s.tab}
                </Link>
              </li>
            );
          })}
        </ul>
      </nav>

      <div className="mx-auto max-w-4xl px-4 pt-6 sm:pt-8">
        <article className="rounded-2xl border border-brand-hairline bg-brand-surface p-5 shadow-sm sm:p-8">
          <h2 className="text-2xl font-extrabold leading-tight text-brand-ink sm:text-3xl">{section.title}</h2>
          <div className="mt-5 space-y-4 leading-relaxed text-brand-charcoal">
            {section.blocks.map((block, i) => <Block key={`${section.slug}-${i}`} block={block} />)}
          </div>
          <div className="mt-8 flex flex-wrap justify-between gap-3 border-t border-brand-hairline pt-5">
            {previous !== null && <Link to={pathOf(previous)} className={stepClass}><ArrowLeft size={16} aria-hidden /> <span className="sr-only">Previous: </span>{ABOUT_SECTIONS[previous].tab}</Link>}
            {next !== null && <Link to={pathOf(next)} className={`${stepClass} ml-auto`}><span className="sr-only">Next: </span>{ABOUT_SECTIONS[next].tab} <ArrowRight size={16} aria-hidden /></Link>}
          </div>
        </article>

        <section className="mt-6 rounded-2xl bg-brand-navy-soft p-5 text-brand-charcoal sm:p-8">
          <h2 className="text-xl font-extrabold text-brand-ink">{ABOUT_CLOSING.title}</h2>
          <p className="mt-1 font-bold text-brand-navy">{ABOUT_CLOSING.lead}</p>
          {ABOUT_CLOSING.body.map((text) => <p key={text} className="mt-3 leading-relaxed">{text}</p>)}
          <p className="mt-3 font-bold text-brand-ink">{ABOUT_CLOSING.tagline}</p>
          <div className="mt-5 flex flex-wrap gap-3">
            <Link to={MARKETPLACE_ENABLED ? '/directory' : '/browse'} className={`rounded-lg bg-brand-navy px-5 py-3 text-sm font-bold text-white hover:bg-brand-navy-dark ${focusRing}`}>
              {MARKETPLACE_ENABLED ? 'Explore local businesses' : 'Explore homes'}
            </Link>
            {MARKETPLACE_ENABLED && <Link to="/browse" className={`rounded-lg border border-brand-navy bg-white px-5 py-3 text-sm font-bold text-brand-navy hover:bg-brand-canvas ${focusRing}`}>Find a home</Link>}
          </div>
        </section>

        <details className="group mt-6 rounded-xl border border-brand-hairline bg-brand-surface text-sm text-brand-charcoal-soft">
          <summary className={`flex cursor-pointer list-none items-center justify-between gap-3 rounded-xl p-4 font-bold text-brand-charcoal [&::-webkit-details-marker]:hidden ${focusRing}`}>
            {ABOUT_DISCLAIMER.title} <ChevronDown size={18} aria-hidden className="shrink-0 group-open:rotate-180" />
          </summary>
          <div className="space-y-3 px-4 pb-4 leading-relaxed">{ABOUT_DISCLAIMER.body.map((text) => <p key={text}>{text}</p>)}</div>
        </details>
      </div>
    </div>
  );
}
