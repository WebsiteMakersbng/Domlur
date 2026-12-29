/**
 * The "About Domlur" article (client copy, "About DOMLUR.docx"), split into one tab per titled section.
 * The wording is the client's; only heading capitals, section numbers and the photo placeholders were changed.
 */

export type AboutPhoto = {
  src: string; alt: string; caption: string;
  /** Shown under the photo; CC BY-SA licences require the author, licence and a link. See public/about-photos/credits.json. */
  credit: { artist: string; license: string; licenseUrl: string; page: string };
};

/** A plain string is a paragraph. */
export type AboutBlock =
  | string
  | { type: 'heading'; text: string }
  | { type: 'photo'; photo: AboutPhoto }
  | { type: 'facts'; items: [term: string, detail: string][] }
  | { type: 'list'; items: string[] }
  | { type: 'chips'; items: string[] }
  | { type: 'timeline'; items: { title: string; period?: string; body: string[] }[] }
  | { type: 'cards'; numbered?: boolean; items: { title: string; body: string }[] }
  | { type: 'place'; title: string; blocks: AboutBlock[] };

export type AboutSection = { slug: string; tab: string; title: string; blocks: AboutBlock[] };

const CC0 = { license: 'CC0', licenseUrl: 'https://creativecommons.org/publicdomain/zero/1.0/' };

export const ABOUT_HERO: AboutPhoto = {
  src: '/about-photos/domlur-flyover.webp',
  alt: '',
  caption: 'View from the Domlur Flyover',
  credit: { artist: 'Veera.sj', ...CC0, page: 'https://commons.wikimedia.org/wiki/File:Domlur_Bridge_Panorama.JPG' },
};

export const ROAD_PHOTO: AboutPhoto = {
  src: '/about-photos/old-airport-road-signs.webp',
  alt: 'Overhead road sign in Domlur pointing to MG Road, Whitefield and Indiranagar, above an auto-rickshaw and traffic',
  caption: 'Road signs near the Domlur Flyover',
  credit: { artist: 'Adarshkrishna22290', ...CC0, page: 'https://commons.wikimedia.org/wiki/File:Domlur_flyover.jpg' },
};

export const TTMC_PHOTO: AboutPhoto = {
  src: '/about-photos/domlur-ttmc.webp',
  alt: 'The blue glass Domlur TTMC building with bus bays between yellow pillars at street level',
  caption: 'Domlur TTMC',
  credit: { artist: 'Praveen Grao', license: 'CC BY-SA 3.0', licenseUrl: 'https://creativecommons.org/licenses/by-sa/3.0/', page: 'https://commons.wikimedia.org/wiki/File:Domlur_BusDepot.JPG' },
};

export const SHOPPING_PHOTO: AboutPhoto = {
  src: '/about-photos/100-feet-road.webp',
  alt: 'Lit shopfronts and parked cars on 100 Feet Road, Indiranagar, at night',
  caption: '100 Feet Road, Indiranagar, at night',
  credit: { artist: 'Indiranagar Seller', license: 'CC BY-SA 4.0', licenseUrl: 'https://creativecommons.org/licenses/by-sa/4.0/', page: 'https://commons.wikimedia.org/wiki/File:Indiranagar_Shopping_Hundred_Feet_Road,_Indiranagar_Bangalore_by_night.JPG' },
};

export const ABOUT_INTRO = "Discover the history, culture, landmarks, business hubs and lifestyle of one of East Bengaluru's most established neighbourhoods.";

/** The first section is the page's landing tab (/about); every other one lives at /about/<slug>. */
export const ABOUT_SECTIONS: AboutSection[] = [
  {
    slug: 'overview',
    tab: 'Overview',
    title: 'Domlur, Bengaluru – A Historic Neighbourhood with a Modern Identity',
    blocks: [
      "Domlur is one of Bengaluru's historically significant and strategically located neighbourhoods. Situated in the eastern part of the city, it has evolved from an old settlement into a thriving residential, commercial and technology hub.",
      'With a history dating back several centuries, Domlur reflects the architectural and cultural influences of different South Indian dynasties, including the Cholas, Hoysalas and Vijayanagara rulers. Today, its character is defined by a unique combination of heritage temples, established residential communities, defence establishments, multinational companies, shopping destinations and modern urban infrastructure.',
      "Conveniently positioned between Indiranagar, Old Airport Road and the Inner Ring Road, Domlur continues to play an important role in Bengaluru's development.",
    ],
  },
  {
    slug: 'history',
    tab: 'History',
    title: 'The History of Domlur – A Journey Through the Centuries',
    blocks: [
      'Domlur has a rich historical background that connects present-day Bengaluru with its medieval past. Ancient inscriptions discovered in the area provide valuable evidence of its importance during the reign of several South Indian kingdoms.',
      { type: 'heading', text: 'The Origin of the Name Domlur' },
      'The name Domlur is believed to have evolved from its earlier historical names.',
      { type: 'facts', items: [
        ['Tombalur, Thommalur and Deshimanikya Pattana', 'Historical inscriptions refer to the settlement by names such as Tombalur and Thommalur. Another historical reference associates the area with the name Deshimanikya Pattana.'],
      ] },
      'One local interpretation suggests that the name may have originated from the Tumbi flower, traditionally associated with the worship of Lord Shiva.',
      { type: 'facts', items: [
        ['A Popular Local Interpretation', "Another explanation connects the name Domlur with the Telugu word 'Domalu', meaning mosquitoes. However, this remains a local interpretation rather than an established historical explanation."],
      ] },
      { type: 'heading', text: 'Historical Milestones of Domlur' },
      { type: 'timeline', items: [
        { title: 'The Chola Dynasty', period: '10th–12th Century', body: [
          "The Chola period represents one of the most important chapters in Domlur's history. The famous Chokkanathaswamy Temple is believed to have been established during the Chola period and is among the area's most significant historical landmarks.",
          'Tamil inscriptions discovered at the temple provide evidence of religious donations, temple administration and the cultural influence of the Chola rulers.',
        ] },
        { title: 'The Hoysala Period', period: '13th–14th Century', body: [
          'Following the Chola period, the region came under Hoysala influence.',
          'An inscription dated 1302 CE, associated with Hoysala ruler Veera Ballala III, records details of land revenue and tax allocations towards the maintenance of temple worship and religious activities.',
          'These records highlight the importance of Domlur as a religious and administrative settlement during this period.',
        ] },
        { title: 'The Vijayanagara Empire', period: '15th Century', body: [
          'Domlur also witnessed the influence of the Vijayanagara Empire.',
          'Historical accounts associate King Deva Raya II with donations of houses, wells and agricultural land to the Chokkanathaswamy Temple.',
          "The temple's Navaranga Mandapa reflects architectural features associated with the Vijayanagara period, adding another dimension to its historical significance.",
        ] },
        { title: 'British Administration and the Development of Modern Bengaluru', body: [
          'During British rule, Domlur formed part of the Bengaluru Civil and Military Station, which was administered under the Madras Presidency.',
          "Following India's independence, the Civil and Military Station was transferred to Mysore State in 1949.",
          'Over the following decades, Bengaluru expanded rapidly, and Domlur gradually developed into an important residential, commercial and technology-oriented neighbourhood.',
        ] },
      ] },
    ],
  },
  {
    slug: 'inscriptions',
    tab: 'Inscriptions',
    title: 'Ancient Inscriptions and Hero Stones of Domlur',
    blocks: [
      "Domlur's historical importance is further supported by its collection of ancient stone inscriptions and hero stones.",
      { type: 'heading', text: 'Approximately 18 Historical Inscriptions' },
      'Historical records document approximately 18 inscriptions from the region, dating broadly between 1200 CE and 1440 CE.',
      'These inscriptions are primarily in Kannada and Tamil and provide insights into the political, social, religious and economic activities of the period.',
      'They also offer valuable information about land grants, temple donations, taxation and community life.',
      { type: 'heading', text: 'Archaeological Conservation' },
      'In 1911, the Mysore Archaeological Department undertook work relating to the documentation and conservation of historical remains in the area. Restoration work was also carried out at the Chokkanathaswamy Temple, which had deteriorated over time.',
      "These heritage structures and inscriptions remain important reminders of Domlur's contribution to Bengaluru's cultural and historical identity.",
    ],
  },
  {
    slug: 'domlur-today',
    tab: 'Domlur Today',
    title: 'Domlur Today – Location, Connectivity and Neighbourhood Character',
    blocks: [
      'Domlur is a well-established neighbourhood in East Bengaluru, Karnataka, with the postal PIN code 560071.',
      "Its strategic location provides convenient access to some of the city's major residential, commercial and employment destinations.",
      { type: 'heading', text: 'Location and Civic Administration' },
      { type: 'facts', items: [
        ['City', 'Bengaluru'],
        ['District', 'Bengaluru Urban'],
        ['State', 'Karnataka'],
        ['PIN Code', '560071'],
        ['Nearby neighbourhoods', 'Indiranagar, HAL, Jeevan Bima Nagar, Koramangala and Old Airport Road.'],
      ] },
      'Ward boundaries, assembly constituencies and parliamentary constituency classifications are subject to changes following official delimitation and administrative restructuring.',
      { type: 'heading', text: 'The Character of Domlur' },
      'Domlur has developed into a diverse urban neighbourhood where traditional Bengaluru meets modern city life.',
      'Its surroundings include:',
      { type: 'list', items: [
        'Established residential streets and older village settlements.',
        'Independent houses and low-rise residential buildings.',
        'Modern apartment communities.',
        'Defence-related establishments.',
        'Corporate offices and technology companies.',
        'Restaurants, cafés, retail outlets and commercial establishments.',
      ] },
      'This combination makes Domlur an attractive location for residents, professionals, business owners and visitors.',
    ],
  },
  {
    slug: 'it-and-corporate',
    tab: 'IT & Corporate',
    title: 'Domlur – A Prominent IT and Corporate Destination',
    blocks: [
      "One of the biggest transformations in Domlur's development has been its emergence as an important business and technology destination.",
      'The presence of multinational companies, technology firms and corporate offices in and around the neighbourhood has contributed significantly to its economic growth.',
      { type: 'heading', text: 'Embassy GolfLinks Business Park' },
      'Embassy GolfLinks (EGL) is one of the most prominent commercial developments in the Domlur area.',
      'The business park houses offices of several international companies and technology organisations, attracting professionals from different parts of Bengaluru.',
      'Companies and organisations associated with the business ecosystem in and around Domlur include:',
      { type: 'chips', items: ['McAfee', 'NetApp', 'Dell', 'IBM', 'Microsoft', 'ANZ', 'Sasken', 'Target', 'Mistral Solutions'] },
      "The concentration of corporate establishments has helped strengthen Domlur's position as an important employment and business destination in East Bengaluru.",
      'Its proximity to Indiranagar, Koramangala and the Old Airport Road business corridor further enhances its commercial importance.',
    ],
  },
  {
    slug: 'defence',
    tab: 'Defence',
    title: 'Defence Establishments and Military Heritage',
    blocks: [
      "Domlur has a notable connection with Bengaluru's defence infrastructure.",
      'The neighbourhood and its surrounding areas have historically been associated with important military and defence-related organisations.',
      'Some of the major establishments in this region include:',
      { type: 'list', items: [
        'Indian Air Force facilities.',
        'Army Service Corps (ASC).',
        'Electrical and Mechanical Engineering (EME) Workshop and related military facilities.',
      ] },
      "The presence of these establishments reflects Bengaluru's long-standing association with India's defence and military infrastructure.",
      "The nearby HAL and Old Airport Road areas further contribute to the region's aviation and defence-related identity.",
    ],
  },
  {
    slug: 'road-connectivity',
    tab: 'Roads',
    title: 'Excellent Road Connectivity – Connecting Domlur to Bengaluru',
    blocks: [
      "One of Domlur's biggest advantages is its excellent road connectivity.",
      'The neighbourhood is positioned at the intersection of important transport corridors, making travel to several major parts of Bengaluru convenient.',
      { type: 'heading', text: 'Three Important Roads Connecting Domlur' },
      { type: 'cards', numbered: true, items: [
        { title: 'Old Airport Road', body: 'Old Airport Road is one of the major arterial roads serving Domlur. It connects the neighbourhood with HAL, Marathahalli and other important eastern Bengaluru destinations.' },
        { title: '100 Feet Road, Indiranagar', body: "The popular 100 Feet Road provides direct access towards Indiranagar, one of Bengaluru's best-known residential, shopping and entertainment destinations." },
        { title: 'Inner Ring Road (IRR)', body: 'The Inner Ring Road connects Domlur with important business and residential areas, including Koramangala, Ejipura and surrounding neighbourhoods.' },
      ] },
      { type: 'heading', text: 'The Domlur Flyover – A Major Landmark' },
      { type: 'photo', photo: ROAD_PHOTO },
      'The Airport Road Flyover, popularly known as the Domlur Flyover, is one of the most recognisable landmarks in the locality.',
      'Located around the junction of Old Airport Road, 100 Feet Road and the Inner Ring Road, the flyover plays an important role in managing traffic movement across these busy corridors.',
    ],
  },
  {
    slug: 'public-transport',
    tab: 'Public Transport',
    title: 'Public Transport and Domlur TTMC',
    blocks: [
      'Public transportation is another important advantage of living or working in Domlur.',
      'Bengaluru Metropolitan Transport Corporation (BMTC) operates bus services connecting Domlur with several parts of the city.',
      { type: 'heading', text: 'Domlur TTMC (Traffic and Transit Management Centre)' },
      { type: 'photo', photo: TTMC_PHOTO },
      'Domlur TTMC, situated along Old Airport Road, is an important public transport facility in the neighbourhood.',
      'The facility provides bus-related infrastructure and designated parking arrangements for vehicles and two-wheelers.',
      'Its location makes it a useful transport point for residents, office commuters and visitors travelling through this part of Bengaluru.',
      "The availability of BMTC services, combined with the area's road network, makes Domlur a well-connected urban destination.",
    ],
  },
  {
    slug: 'places-to-visit',
    tab: 'Places to Visit',
    title: 'Top Places to Visit and Things to Do in Domlur',
    blocks: [
      'Beyond its residential and commercial importance, Domlur offers several interesting places to explore.',
      'From traditional temples and peaceful green spaces to shopping streets and international dining experiences, the neighbourhood has something for residents and visitors alike.',
      // The client's document asks for a photo of the temple and of the park too. Add a { type: 'photo' } block at the top
      // of each once licensed pictures are supplied.
      { type: 'place', title: 'Visit the Famous Sree Surya Narayana Swamy Temple', blocks: [
        "One of Domlur's most recognised religious landmarks is the Sree Surya Narayana Swamy Temple, dedicated to Lord Surya, the Hindu Sun God.",
        'The temple is particularly significant because dedicated Sun temples are relatively uncommon in India.',
        'Its architecture features traditional South Indian influences, with craftsmanship inspired by the Chola architectural tradition.',
        'Devotees visit the temple to offer prayers and seek the blessings of Lord Surya.',
        'The temple is also an important cultural and spiritual destination for the local community.',
        "If you are exploring Domlur, a visit to this temple is an excellent way to experience the neighbourhood's religious heritage.",
      ] },
      { type: 'place', title: 'Enjoy a Morning Walk at Kanakadasa Park', blocks: [
        'For those who enjoy outdoor activities and peaceful surroundings, Kanakadasa Park is a popular green space in Domlur.',
        'The park provides an opportunity for residents to enjoy morning walks, jogging, light exercise and relaxation away from busy city roads.',
        'Managed by the Bruhat Bengaluru Mahanagara Palike (BBMP), the park includes walking areas and designated sections featuring acupressure-style flooring.',
        'Senior citizens, fitness enthusiasts and neighbourhood residents regularly visit the park.',
        'It also serves as a pleasant meeting place where people can spend time with friends, neighbours and fellow walkers.',
        'Whether you are looking for a morning fitness routine or simply a quiet place to relax, Kanakadasa Park is worth visiting.',
      ] },
      { type: 'place', title: 'Explore Shopping and Dining on 100 Feet Road, Indiranagar', blocks: [
        { type: 'photo', photo: SHOPPING_PHOTO },
        "Just a short distance from Domlur, Indiranagar's famous 100 Feet Road is one of Bengaluru's popular shopping, dining and entertainment destinations.",
        'The street is known for its premium retail outlets, fashion brands, lifestyle stores, restaurants, cafés and nightlife.',
        'Visitors can explore a wide variety of shopping options, including well-known brands such as:',
        { type: 'chips', items: ['Van Heusen', "Levi's", 'Allen Solly', 'Lenskart', 'Casio', 'Hamleys'] },
        'The area is equally popular for its diverse food scene.',
        'From traditional South Indian cafés and popular local eateries to Italian restaurants, Korean cuisine, international dining outlets and contemporary pubs, there are plenty of options to explore.',
        'Whether you are planning a shopping trip, a casual coffee outing, a family dinner or an evening with friends, 100 Feet Road offers an exciting urban experience close to Domlur.',
      ] },
    ],
  },
  {
    slug: 'why-domlur',
    tab: 'Why Domlur',
    title: 'Why Domlur Is an Important Part of East Bengaluru',
    blocks: [
      "Domlur's development is closely connected to Bengaluru's growth as a major technology, business and residential destination.",
      "Its location, infrastructure and established neighbourhood character make it an important part of the city's urban landscape.",
      { type: 'heading', text: 'Key Advantages of Domlur' },
      { type: 'cards', items: [
        { title: 'Strategic Location', body: 'Convenient access to Indiranagar, HAL, Old Airport Road and Koramangala.' },
        { title: 'Corporate Presence', body: 'Close to major employment centres, including Embassy GolfLinks.' },
        { title: 'Transport Connectivity', body: 'Access to important roads and BMTC bus services.' },
        { title: 'Residential Convenience', body: 'A combination of established homes, apartments and essential neighbourhood services.' },
        { title: 'Cultural Heritage', body: 'Home to historically significant temples and archaeological remains.' },
        { title: 'Shopping and Entertainment', body: "Close to Indiranagar's retail, restaurant and lifestyle destinations." },
        { title: 'Green Spaces', body: 'Access to neighbourhood parks and recreational areas.' },
      ] },
      "Domlur represents a distinctive combination of Bengaluru's historical identity and its modern urban lifestyle.",
      "From its ancient inscriptions and heritage temples to its corporate offices, residential communities and commercial corridors, the neighbourhood continues to evolve while retaining its connection to the city's past.",
    ],
  },
];

export const ABOUT_CLOSING = {
  title: 'Discover More About Domlur',
  lead: 'Domlur.com – Your Local Guide to Domlur and East Bengaluru',
  body: [
    'Explore local businesses, restaurants, shopping destinations, neighbourhood updates, property opportunities, community activities and useful information about Domlur.',
    'Whether you live here, work nearby or are planning to explore this part of Bengaluru, Domlur.com aims to bring the neighbourhood closer to you.',
  ],
  tagline: 'Discover. Connect. Explore Domlur.',
};

export const ABOUT_DISCLAIMER = {
  title: 'Editorial, Copyright and Information Disclaimer',
  body: [
    'This article has been independently written and editorially compiled for Domlur.com using historical references, publicly available information and general descriptions of the neighbourhood.',
    'The content has been expressed in original wording and structure. Historical events, dates, place names, architectural descriptions and geographical information are included for general informational and educational purposes.',
    'While reasonable care has been taken to present the information accurately, Domlur.com does not guarantee that every historical interpretation, administrative detail, business association, facility description or location reference is complete or current.',
    'Historical interpretations, particularly the origin of the name Domlur, may differ between sources. Readers are encouraged to consult recognised historical records, archaeological publications and official government sources for academic, legal or research purposes.',
    'The names of companies, institutions, commercial establishments and trademarks mentioned in this article remain the property of their respective owners. Their mention does not imply sponsorship, endorsement, partnership or affiliation with Domlur.com.',
    'Photographs, logos, maps and other third-party visual materials, if used, may be subject to separate copyright and licensing restrictions. Appropriate permission or licensing should be obtained before publication.',
    'This article is intended for general public awareness and neighbourhood information. It should not be treated as an official historical record, legal document or government publication.',
    '© Domlur.com – All Rights Reserved.',
  ],
};
