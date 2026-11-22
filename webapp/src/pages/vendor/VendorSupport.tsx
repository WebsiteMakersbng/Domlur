import { Card } from '@/components/marketplace/ui';

export function VendorSupport() {
  return (
    <div className="space-y-5">
      <Card title="Need help?">
        <p className="text-sm text-brand-charcoal">Our team can help with verification, plans and content reviews.</p>
        <p className="mt-3 text-sm"><a href="mailto:hello@domlur.com" className="font-semibold text-brand-navy hover:underline">hello@domlur.com</a></p>
      </Card>
      <Card title="Why was my content not approved?">
        <ul className="list-disc space-y-1 pl-5 text-sm text-brand-charcoal">
          <li>Phone numbers, emails and messaging links in titles, descriptions or banners — contact details are shared only through the platform.</li>
          <li>Banner links must be a public https:// website. Links to chat or messaging services are not allowed.</li>
          <li>Banners need meaningful alt text, a wide strip image (about 970×90), and a schedule of at most 90 days.</li>
        </ul>
      </Card>
    </div>
  );
}
