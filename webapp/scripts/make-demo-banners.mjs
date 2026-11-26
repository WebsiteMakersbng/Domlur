// Renders the fictional demo ad banners (3 per placement) used by api/database/seeders/BannerShowcaseSeeder.php.
// Run from webapp/:  node scripts/make-demo-banners.mjs
// Each banner is 1900x380 (950x190 at 2x, 5:1, the same shape as the home page carousel), within the marketplace
// banner rules (ratio 5-12, width <= 2000, < 1 MB).
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { chromium } from '@playwright/test';
import {
  BedDouble, Briefcase, Building2, Car, Dumbbell, House, PawPrint, Scissors, Shirt, ShoppingCart, Smartphone, Sofa,
  Sprout, Stethoscope, Utensils, Wrench,
} from 'lucide-react';

const OUT = resolve(dirname(fileURLToPath(import.meta.url)), '../../api/database/seeders/data/demo-banners');
mkdirSync(OUT, { recursive: true });

// [placement file key, icon, [[headline, subline, cta, from, to] x3]]
const SETS = [
  ['browse-top', House, [
    ['Find your next home in Domlur', 'Verified flats and rooms · Zero brokerage', 'Browse homes', '#0b3d91', '#2f6fed'],
    ['Move-in ready 2 BHKs near the flyover', 'Semi-furnished · Family friendly', 'View flats', '#0f766e', '#14b8a6'],
    ['Moving house? Book packers in 2 minutes', 'Insured moves across Bengaluru', 'Get a quote', '#b8480a', '#f59e0b'],
  ]],
  ['cat-pg-rentals', BedDouble, [
    ['PGs with meals from ₹8,000', 'Twin and triple sharing · Domlur and Indiranagar', 'See PGs', '#0b3d91', '#3b82f6'],
    ['Ladies hostel, 5 minutes from the metro', 'CCTV · Warden on site · Laundry', 'Book a visit', '#9d174d', '#ec4899'],
    ['Co-living that feels like home', 'Wi-Fi, housekeeping and community events', 'Explore', '#0f766e', '#22c55e'],
  ]],
  ['cat-real-estate', Building2, [
    ['Own a home in Domlur', '2 and 3 BHK apartments · Ready to move', 'View homes', '#1e3a8a', '#6366f1'],
    ['Office space for growing teams', 'Furnished · 24x7 access · Parking', 'See offices', '#334155', '#0ea5e9'],
    ['Plots with clear titles', 'Documentation support included', 'Enquire', '#14532d', '#65a30d'],
  ]],
  ['cat-restaurants', Utensils, [
    ['Unlimited South Indian meals', 'Fresh every day · From ₹199', 'See menu', '#9a3412', '#f97316'],
    ['Weekend brunch with family tables', 'Reserve a table in Domlur', 'Reserve', '#7f1d1d', '#ef4444'],
    ['Order in with no delivery fee', 'On your first 3 orders', 'Order now', '#78350f', '#eab308'],
  ]],
  ['cat-clinics-hospitals', Stethoscope, [
    ['Family doctor, same-day visits', 'Book a slot online in seconds', 'Book now', '#0e7490', '#22d3ee'],
    ['A healthy smile this month', 'Dental check-up and cleaning from ₹499', 'Book a check-up', '#1d4ed8', '#60a5fa'],
    ['24x7 emergency care nearby', 'Ambulance and ICU on call', 'Call us', '#991b1b', '#f43f5e'],
  ]],
  ['cat-gyms-fitness', Dumbbell, [
    ['Join this month, get a free trial week', 'Strength, cardio and trainers', 'Claim trial', '#111827', '#4f46e5'],
    ['Morning yoga, evening calm', 'Batches for every level', 'See batches', '#065f46', '#34d399'],
    ['Dance, Zumba and HIIT classes', 'Try your first class free', 'Join a class', '#86198f', '#e879f9'],
  ]],
  ['cat-grocery-stores', ShoppingCart, [
    ['Fresh fruits and vegetables at your door', 'Delivery within 60 minutes', 'Order now', '#166534', '#4ade80'],
    ['Organic staples, honest prices', 'Pulses, millets and cold-pressed oils', 'Shop organic', '#365314', '#a3e635'],
    ['Monthly grocery plan, save up to 15%', 'Free home delivery', 'Start a plan', '#9a3412', '#fb923c'],
  ]],
  ['cat-salons-spas', Scissors, [
    ['Haircut and styling combo', 'Walk-ins welcome · ₹399', 'Book a chair', '#831843', '#f472b6'],
    ['Relax with a 60-minute massage', 'Book a spa session this week', 'Book a spa', '#4c1d95', '#a78bfa'],
    ['Bridal and party makeup', 'Free consultation with a stylist', 'Consult now', '#9f1239', '#fb7185'],
  ]],
  ['cat-home-services', Wrench, [
    ['Home deep cleaning from ₹1,499', 'Trained, background-checked staff', 'Book cleaning', '#075985', '#38bdf8'],
    ['AC service and repair', 'Same-day visits · 30-day warranty', 'Book a visit', '#0f766e', '#2dd4bf'],
    ['Plumber or electrician in 60 minutes', 'Clear pricing before work starts', 'Call a pro', '#b8480a', '#fbbf24'],
  ]],
  ['cat-mobiles-electronics', Smartphone, [
    ['Sell your old phone for the best price', 'Instant quote · Free pickup', 'Get a quote', '#1e1b4b', '#6366f1'],
    ['Refurbished laptops with warranty', 'Tested and covered for 6 months', 'Shop laptops', '#0c4a6e', '#0ea5e9'],
    ['Rent a TV or washing machine', 'Monthly plans · Free installation', 'See plans', '#134e4a', '#14b8a6'],
  ]],
  ['cat-vehicles', Car, [
    ['Certified pre-owned cars', 'Inspected · Easy paperwork', 'See cars', '#1f2937', '#ef4444'],
    ['Electric scooters, low running cost', 'Book a test ride this weekend', 'Test ride', '#065f46', '#10b981'],
    ['Rent a bike by the month', 'Helmet included · Flexible plans', 'Rent now', '#9a3412', '#f59e0b'],
  ]],
  ['cat-home-furniture', Sofa, [
    ['Furnish your flat from ₹9,999', 'Beds, sofas and wardrobes', 'Shop now', '#7c2d12', '#fb923c'],
    ['Rent furniture, move freely', 'Monthly plans · Free delivery', 'See plans', '#312e81', '#818cf8'],
    ['Pre-loved furniture in great condition', 'Buy and sell locally', 'Browse', '#14532d', '#84cc16'],
  ]],
  ['cat-jobs', Briefcase, [
    ['Hiring near you, apply in minutes', 'Full-time and part-time roles', 'See jobs', '#1e3a8a', '#3b82f6'],
    ['Delivery partners wanted', 'Weekly payouts · Flexible shifts', 'Apply now', '#9a3412', '#f97316'],
    ['Post a job for free', 'Reach local candidates today', 'Post a job', '#064e3b', '#10b981'],
  ]],
  ['cat-fashion-beauty', Shirt, [
    ['The festive collection is here', 'Sarees, kurtas and more', 'Shop now', '#9f1239', '#f43f5e'],
    ['Footwear and bags, up to 30% off', 'This week only', 'See offers', '#3730a3', '#a78bfa'],
    ['Grooming essentials', 'Skin, hair and beard care', 'Explore', '#0f766e', '#5eead4'],
  ]],
  ['cat-pets', PawPrint, [
    ['Adopt, don’t shop', 'Meet kittens and puppies near you', 'Meet them', '#92400e', '#fbbf24'],
    ['Home grooming for dogs and cats', 'Book a visit in Domlur', 'Book grooming', '#0e7490', '#67e8f9'],
    ['Vet care and boarding', 'Trusted by Domlur pet parents', 'Book a vet', '#4c1d95', '#c084fc'],
  ]],
  ['cat-agriculture-farming', Sprout, [
    ['Weekly organic vegetable box', 'From farms around Bengaluru', 'Subscribe', '#14532d', '#22c55e'],
    ['Start a terrace garden', 'Grow bags, soil and drip kits', 'Get started', '#365314', '#84cc16'],
    ['Plants and seeds, delivered', 'Easy-care picks for beginners', 'Shop plants', '#0f766e', '#4ade80'],
  ]],
];

// Where each set appears and who the fictional sponsor is. "browse_top" is the property results page; "cat:<slug>" a category page.
const SPONSOR = {
  'home-hero': ['home_hero', 'Home Page'],
  'browse-top': ['browse_top', 'Properties'], 'cat-pg-rentals': ['cat:pg-rentals', 'PGs and Hostels'], 'cat-real-estate': ['cat:real-estate', 'Real Estate'],
  'cat-restaurants': ['cat:restaurants', 'Restaurants'], 'cat-clinics-hospitals': ['cat:clinics-hospitals', 'Clinics and Hospitals'],
  'cat-gyms-fitness': ['cat:gyms-fitness', 'Gyms and Fitness'], 'cat-grocery-stores': ['cat:grocery-stores', 'Grocery Stores'],
  'cat-salons-spas': ['cat:salons-spas', 'Salons and Spas'], 'cat-home-services': ['cat:home-services', 'Home Services'],
  'cat-mobiles-electronics': ['cat:mobiles-electronics', 'Mobiles and Electronics'], 'cat-vehicles': ['cat:vehicles', 'Vehicles'],
  'cat-home-furniture': ['cat:home-furniture', 'Home and Furniture'], 'cat-jobs': ['cat:jobs', 'Jobs'], 'cat-fashion-beauty': ['cat:fashion-beauty', 'Fashion and Beauty'],
  'cat-pets': ['cat:pets', 'Pets'], 'cat-agriculture-farming': ['cat:agriculture-farming', 'Agriculture and Farming'],
};

// The home page carousel: a larger card (1900x380, 5:1) with a photo on the right. Uses the illustrative room images in public/demo.
const HERO = [
  ['pg-room.webp', 'Explore furnished stays in', 'Domlur', 'Well-located, move-in ready homes for professionals.'],
  ['pg-room-blue.webp', 'Verified owners, zero brokerage in', 'Domlur', 'Find flats and PGs and talk to owners directly.'],
  ['pg-room-ochre.webp', 'Co-living that feels like home in', 'Domlur', 'Meals, Wi-Fi and housekeeping, all included.'],
];
const publicDir = resolve(dirname(fileURLToPath(import.meta.url)), '../public/demo');
function heroHtml([image, lead, accent, sub]) {
  const data = `data:image/webp;base64,${readFileSync(`${publicDir}/${image}`).toString('base64')}`;
  return `<!doctype html><meta charset="utf-8"><style>
    *{box-sizing:border-box;margin:0}
    body{width:950px;height:190px;overflow:hidden;font-family:"Inter","Segoe UI","Helvetica Neue",Arial,sans-serif;-webkit-font-smoothing:antialiased}
    .b{position:relative;width:950px;height:190px;background:linear-gradient(100deg,#fdeedc 0%,#fff6ea 55%,#fff 100%);overflow:hidden}
    .ph{position:absolute;right:0;top:0;width:48%;height:100%;object-fit:cover;-webkit-mask-image:linear-gradient(to right,transparent,#000 30%);mask-image:linear-gradient(to right,transparent,#000 30%)}
    .txt{position:absolute;left:10%;top:46px;width:40%}
    h1{font-size:30px;line-height:1.08;font-weight:800;letter-spacing:-.4px;color:#1a1d23}
    h1 em{font-style:normal;color:#e8590c}
    p{margin-top:6px;font-size:13px;color:#46506a}
    .cta{display:inline-block;margin-top:12px;border:2px solid #e8590c;color:#e8590c;border-radius:8px;padding:6px 16px;font-weight:800;font-size:14px;background:#fff}
    .tag{position:absolute;right:10px;bottom:6px;font-size:8px;letter-spacing:.5px;color:#fff;opacity:.85;text-transform:uppercase;text-shadow:0 1px 2px rgba(0,0,0,.5)}
  </style><div class="b"><img class="ph" src="${data}" alt=""><div class="txt"><h1>${esc(lead)} <em>${esc(accent)}</em></h1><p>${esc(sub)}</p><span class="cta">View Offer →</span></div><div class="tag">Sample ad</div></div>`;
}

const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

function html(icon, [headline, sub, cta, from, to]) {
  const svg = renderToStaticMarkup(createElement(icon, { size: 230, strokeWidth: 1.25, color: '#fff' }));
  return `<!doctype html><meta charset="utf-8"><style>
    *{box-sizing:border-box;margin:0}
    body{width:950px;height:190px;overflow:hidden;font-family:"Inter","Segoe UI","Helvetica Neue",Arial,sans-serif;-webkit-font-smoothing:antialiased}
    .b{position:relative;width:950px;height:190px;background:linear-gradient(100deg,${from} 0%,${to} 100%);color:#fff;overflow:hidden}
    .blob{position:absolute;border-radius:50%;background:rgba(255,255,255,.12)}
    .b1{width:280px;height:280px;right:150px;top:-110px}.b2{width:150px;height:150px;right:330px;bottom:-70px;background:rgba(255,255,255,.09)}
    .ico{position:absolute;right:200px;top:-20px;opacity:.2;transform:rotate(-8deg)}
    .txt{position:absolute;left:60px;top:0;bottom:0;display:flex;flex-direction:column;justify-content:center;max-width:600px}
    h1{font-size:38px;line-height:1.1;font-weight:800;letter-spacing:-.5px;text-shadow:0 1px 2px rgba(0,0,0,.18)}
    p{margin-top:10px;font-size:18px;font-weight:500;opacity:.95}
    .cta{position:absolute;right:56px;top:50%;transform:translateY(-50%);background:#fff;color:#111827;font-weight:800;font-size:18px;padding:14px 28px;border-radius:999px;box-shadow:0 4px 14px rgba(0,0,0,.22)}
    .tag{position:absolute;right:12px;bottom:7px;font-size:9px;letter-spacing:.5px;opacity:.6;text-transform:uppercase}
  </style><div class="b"><div class="blob b1"></div><div class="blob b2"></div><div class="ico">${svg}</div>
  <div class="txt"><h1>${esc(headline)}</h1><p>${esc(sub)}</p></div><div class="cta">${esc(cta)}</div><div class="tag">Sample ad</div></div>`;
}

const browser = await chromium.launch({ channel: process.env.CI ? undefined : 'chrome' });
const page = await browser.newPage({ viewport: { width: 950, height: 190 }, deviceScaleFactor: 2 });
let n = 0;
const manifest = [];
for (const [key, icon, banners] of SETS) {
  for (const [i, banner] of banners.entries()) {
    await page.setContent(html(icon, banner));
    await page.screenshot({ path: `${OUT}/${key}-${i + 1}.jpg`, type: 'jpeg', quality: 90, clip: { x: 0, y: 0, width: 950, height: 190 } });
    manifest.push({ file: `${key}-${i + 1}.jpg`, key, placement: SPONSOR[key][0], advertiser: `Sample Sponsor: ${SPONSOR[key][1]}`, title: banner[0], alt: `${banner[0]}. ${banner[1]}. Sample ad.` });
    n++;
  }
}
for (const [i, spec] of HERO.entries()) {
  await page.setViewportSize({ width: 950, height: 190 });
  await page.setContent(heroHtml(spec));
  await page.screenshot({ path: `${OUT}/home-hero-${i + 1}.jpg`, type: 'jpeg', quality: 90, clip: { x: 0, y: 0, width: 950, height: 190 } });
  manifest.push({ file: `home-hero-${i + 1}.jpg`, key: 'home-hero', placement: 'home_hero', advertiser: 'Sample Sponsor: Home Page', title: `${spec[1]} ${spec[2]}`, alt: `${spec[1]} ${spec[2]}. ${spec[3]} Sample ad.` });
  n++;
}
await browser.close();
writeFileSync(`${OUT}/manifest.json`, JSON.stringify(manifest, null, 2) + '\n');
console.log(`${n} banners written to ${OUT}`);
