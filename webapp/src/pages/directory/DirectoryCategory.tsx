import { useParams } from 'react-router-dom';
import { CategoryResults } from './CategoryResults';

export function DirectoryCategory() {
  const { categorySlug = '' } = useParams();
  // Every category uses the photo-card results layout (filters, compare, save) that was built first for PGs.
  return <CategoryResults key={categorySlug} slug={categorySlug} />;
}
