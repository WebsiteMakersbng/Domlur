import { Link } from 'react-router-dom';

export function NotFound() {
  return (
    <div className="mx-auto max-w-md px-4 py-24 text-center">
      <h1 className="text-3xl font-extrabold text-brand-ink">404</h1>
      <p className="mt-2 text-brand-muted">That page doesn't exist.</p>
      <Link to="/" className="mt-4 inline-block font-semibold text-brand-amber-dark hover:underline">
        Back to home
      </Link>
    </div>
  );
}
