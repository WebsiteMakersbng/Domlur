# Domlur marketplace redesign

**Status**: Proposed

## Summary

Help residents find a property or a local business quickly on a phone or desktop. Keep the two destinations clear since property enquiries and the marketplace contact pass serve different purposes.

## Requirements

- Show property search, area selection, and directory categories near the top of the homepage.
- Use the existing Domlur brand, actual listing prices, listing photos and published category counts. Label sponsored placements and collapse unused placements.
- Preserve property enquiries, contact protection, payment flows, vendor permissions and feature flags.
- Verify keyboard focus and navigation, touch targets, text contrast, and no horizontal document overflow at 390px and 1440px.

## Decision

Keep React, Vite, Tailwind and the Laravel APIs. Start with discovery since the existing property search and category routes already provide usable destinations. Use the compact search and category visibility found on OLX, the grouped category browsing of Flipkart, and the explicit property intent filters on NoBroker. Use Amazon India’s retail material as a reference for grouping offers by category and price. The Amazon storefront itself returned a verification screen.

## Build plan

1. Refresh the homepage with a compact property search, direct business directory link, category tiles and an approved sponsor strip below discovery.
2. Bring the same card hierarchy to browse results and directory categories. Make filters visible on desktop and easy to reach on a phone. Show active filters and keep them in browser history.
3. Improve property and service detail pages around their respective enquiry and contact actions.
4. Carry the same patterns into saved listings, account screens, and vendor and staff workspaces after the public journey is verified.

## References

[OLX India](https://www.olx.in/) · [Flipkart](https://www.flipkart.com/) · [Amazon India retail newsroom](https://www.aboutamazon.in/news/retail) · [NoBroker](https://www.nobroker.in/)
