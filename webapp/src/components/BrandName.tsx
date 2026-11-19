// Renders "Domlur.com" inline with the logo's color split (Domlur in navy,
// ".com" in orange) so the name matches the logo wherever it appears as text.
export function BrandName({ className = '' }: { className?: string }) {
  return (
    <span className={className}>
      <span className="text-brand-navy">Domlur</span>
      <span className="text-brand-amber-dark">.com</span>
    </span>
  );
}
