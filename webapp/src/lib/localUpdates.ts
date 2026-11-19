// Local Updates shown on the homepage.
// SAMPLE HEADLINES — there is no news/updates API yet. Replace these entries
// (or swap this for an API call) before going live.
//
// Photos are real Bengaluru photos from Wikimedia Commons, stored in
// public/updates/. Licences require the credit shown under the section; the
// full details are in public/updates/credits.json.
export type LocalUpdate = {
  id: number;
  tag: 'Traffic' | 'Civic' | 'Opening' | 'Metro' | 'Event';
  title: string;
  timeAgo: string;
  image: string;
  imageAlt: string;
  credit: string;
};

export const LOCAL_UPDATES: LocalUpdate[] = [
  {
    id: 1,
    tag: 'Traffic',
    title: 'Traffic advisory for Old Airport Road during peak hours',
    timeAgo: '2 hours ago',
    image: '/updates/traffic.jpg',
    imageAlt: 'Busy Bengaluru street at night with light trails from traffic',
    credit: 'Amit, CC BY-SA 2.0',
  },
  {
    id: 2,
    tag: 'Civic',
    title: 'Garbage collection schedule for Domlur wards this week',
    timeAgo: '5 hours ago',
    image: '/updates/civic.jpg',
    imageAlt: 'Waste worker sorting wet waste at a ward-level composting unit in Bengaluru',
    credit: 'CDD India, CC BY-SA 4.0',
  },
  {
    id: 3,
    tag: 'Opening',
    title: 'New café opens near Domlur Flyover',
    timeAgo: '1 day ago',
    image: '/updates/opening.jpg',
    imageAlt: 'Dining area of a café in Bengaluru',
    credit: 'Prof tpms, CC0',
  },
  {
    id: 4,
    tag: 'Metro',
    title: 'Metro work update for the Indiranagar stretch',
    timeAgo: '1 day ago',
    image: '/updates/metro.jpg',
    imageAlt: 'Namma Metro Purple Line train at a platform',
    credit: 'Fly2Blue, CC0',
  },
];
