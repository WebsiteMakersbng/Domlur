/** Directory marketplace feature flag. Off unless VITE_MARKETPLACE_ENABLED=true (API has a matching MARKETPLACE_ENABLED). */
export const MARKETPLACE_ENABLED = import.meta.env.VITE_MARKETPLACE_ENABLED === 'true';
