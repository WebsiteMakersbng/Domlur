<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Listing;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use App\Support\Catalog\AttributeValidator;
use Illuminate\Database\Seeder;

/**
 * LOCAL DEMO DATA ONLY: a few fictional ads in every directory category, plus fictional flats and rooms for the
 * property search, so every category page can be tried locally. Refuses to run in production. Idempotent (matched by slug).
 *
 * Run: php artisan db:seed --class=ClassifiedsShowcaseSeeder
 */
class ClassifiedsShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('ClassifiedsShowcaseSeeder must not run in production.');

            return;
        }

        $this->call(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $areas = [
            'domlur' => Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']),
            'indiranagar' => Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'indiranagar'], ['name' => 'Indiranagar']),
        ];

        // category => [[title, locality, summary, attributes]]
        $ads = [
            'mobiles-electronics' => [
                ['Smartphone 128 GB, 1 year old', 'domlur', 'Works perfectly, with box and charger.', ['item_type' => 'Mobile phone', 'condition' => 'Used', 'listing_for' => 'Sale', 'price' => 14500, 'brand' => 'Fictional Brand']],
                ['14-inch laptop for students', 'indiranagar', 'Light laptop with 8 GB RAM.', ['item_type' => 'Laptop', 'condition' => 'Like new', 'listing_for' => 'Sale', 'price' => 32000]],
                ['43-inch smart TV on monthly rent', 'domlur', 'Delivery and wall mounting included.', ['item_type' => 'TV', 'condition' => 'Like new', 'listing_for' => 'Rent', 'price' => 900]],
                ['Front-load washing machine', 'indiranagar', 'Moving out sale, 3 years old.', ['item_type' => 'Home appliance', 'condition' => 'Used', 'listing_for' => 'Sale', 'price' => 9000]],
            ],
            'vehicles' => [
                ['Hatchback car, single owner', 'domlur', 'Serviced regularly, insurance valid.', ['vehicle_type' => 'Car', 'fuel' => 'Petrol', 'listing_for' => 'Sale', 'price' => 385000, 'year' => 2019, 'km_driven' => 42000]],
                ['Electric scooter, low running cost', 'indiranagar', 'Range about 90 km per charge.', ['vehicle_type' => 'Scooter', 'fuel' => 'Electric', 'listing_for' => 'Sale', 'price' => 68000, 'year' => 2023, 'km_driven' => 6000]],
                ['Commuter bike on monthly rent', 'domlur', 'Helmet included, documents in order.', ['vehicle_type' => 'Bike', 'fuel' => 'Petrol', 'listing_for' => 'Rent', 'price' => 3500]],
                ['Geared bicycle', 'indiranagar', '21-speed, barely used.', ['vehicle_type' => 'Bicycle', 'listing_for' => 'Sale', 'price' => 7500]],
            ],
            'home-furniture' => [
                ['Three-seater fabric sofa', 'domlur', 'Grey fabric, no stains.', ['item_type' => 'Sofa', 'condition' => 'Used', 'listing_for' => 'Sale', 'price' => 11000]],
                ['Queen bed with storage', 'indiranagar', 'Engineered wood, mattress not included.', ['item_type' => 'Bed', 'condition' => 'Like new', 'listing_for' => 'Sale', 'price' => 15500]],
                ['Study table and chair on rent', 'domlur', 'Ideal for work from home.', ['item_type' => 'Study table', 'condition' => 'Like new', 'listing_for' => 'Rent', 'price' => 650]],
                ['Four-seater dining table', 'indiranagar', 'Solid wood top.', ['item_type' => 'Dining table', 'condition' => 'Used', 'listing_for' => 'Sale', 'price' => 9500]],
            ],
            'jobs' => [
                ['Front office assistant', 'domlur', 'Clinic reception, 9 am to 6 pm.', ['role' => 'Office & admin', 'job_type' => 'Full-time', 'company_name' => 'Domlur Care Clinic', 'experience' => 'Fresher', 'openings' => 2, 'qualification' => '10th / 12th pass', 'work_shift' => 'Day shift', 'skills' => 'Front desk reception, appointment scheduling, Kannada & English', 'monthly_salary' => 18000, 'work_from_home' => false], "Handle patient check-in, front-desk queries, and daily appointment scheduling from 9 am to 6 pm, Monday to Saturday.\n\nFriendly communication in English and Kannada preferred. On-the-job training provided."],
                ['Delivery partner, own bike', 'indiranagar', 'Flexible shifts, weekly payouts.', ['role' => 'Delivery & driver', 'job_type' => 'Part-time', 'company_name' => 'QuickDrop Bengaluru', 'experience' => 'Fresher', 'openings' => 5, 'qualification' => 'Any', 'work_shift' => 'Flexible hours', 'skills' => 'Valid two-wheeler licence, local Bengaluru route knowledge', 'monthly_salary' => 22000, 'work_from_home' => false], "Pick up and deliver local grocery and parcel orders within 5 km of Indiranagar and Domlur.\n\nChoose morning or evening shifts with weekly payouts and fuel allowance. Own two-wheeler and valid driving licence required."],
                ['Junior web developer', 'domlur', 'React and PHP, hybrid work.', ['role' => 'IT & software', 'job_type' => 'Full-time', 'company_name' => 'Kaveri Web Studio', 'experience' => '1-3 yrs', 'openings' => 1, 'qualification' => 'Graduate', 'work_shift' => 'Day shift', 'skills' => 'React, TypeScript, PHP, REST APIs', 'monthly_salary' => 35000, 'work_from_home' => true], "Build responsive customer portals and API integrations alongside a small Bengaluru product team.\n\nHybrid work schedule with three days from our Domlur office and two days remote."],
                ['Maths tutor for evening classes', 'indiranagar', 'Grades 6 to 10.', ['role' => 'Teaching', 'job_type' => 'Part-time', 'company_name' => 'Indiranagar Study Circle', 'experience' => '1-3 yrs', 'openings' => 2, 'qualification' => 'Graduate', 'work_shift' => 'Morning / Evening', 'skills' => 'CBSE & ICSE Maths, classroom teaching, doubt solving', 'monthly_salary' => 12000, 'work_from_home' => false], "Teach evening Maths batches for grades 6 to 10 from 4:30 pm to 7:30 pm.\n\nSmall batch sizes (up to 10 students) with printed worksheets provided."],
            ],
            'fashion-beauty' => [
                ['Handloom silk saree', 'domlur', 'Worn once, with blouse piece.', ['item_type' => 'Clothing', 'for' => 'Women', 'condition' => 'Like new', 'price' => 4200]],
                ['Running shoes, size 9', 'indiranagar', 'Used for two months.', ['item_type' => 'Footwear', 'for' => 'Men', 'condition' => 'Used', 'price' => 1800]],
                ['Leather office bag', 'domlur', 'Fits a 15-inch laptop.', ['item_type' => 'Bags', 'for' => 'Unisex', 'condition' => 'New', 'price' => 2500]],
            ],
            'pets' => [
                ['Kittens for adoption', 'domlur', 'Vaccinated, litter trained. Adoption only, no fee.', ['listing_type' => 'Adoption', 'pet' => 'Cat', 'price' => 0]],
                ['Dog grooming at home', 'indiranagar', 'Bath, trim and nail clipping.', ['listing_type' => 'Grooming', 'pet' => 'Dog', 'price' => 1200]],
                ['Aquarium with filter', 'domlur', '60 litre tank, fish not included.', ['listing_type' => 'Pet supplies', 'pet' => 'Fish', 'price' => 3500]],
            ],
            'agriculture-farming' => [
                ['Organic vegetable box, weekly', 'domlur', 'Seasonal vegetables from a nearby farm.', ['item_type' => 'Farm produce', 'organic' => true, 'price' => 450]],
                ['Indoor plant starter set', 'indiranagar', 'Five easy-care plants with pots.', ['item_type' => 'Plants & seeds', 'organic' => false, 'price' => 999]],
                ['Terrace garden setup service', 'domlur', 'Grow bags, soil and drip line.', ['item_type' => 'Gardening services', 'organic' => true, 'price' => 6500]],
            ],
            'real-estate' => [
                ['2 BHK apartment for sale near Domlur flyover', 'domlur', 'East-facing, covered parking, ready to move.', ['property_type' => 'Flat', 'bhk' => '2', 'listing_for' => 'Sale', 'price' => 9500000]],
                ['3 BHK villa with garden', 'indiranagar', 'Independent villa on a quiet lane.', ['property_type' => 'Villa', 'bhk' => '4+', 'listing_for' => 'Sale', 'price' => 42000000]],
                ['Office space for rent, 1,200 sq ft', 'domlur', 'Furnished office with 20 workstations.', ['property_type' => 'Commercial', 'listing_for' => 'Rent', 'price' => 85000]],
                ['Ground-floor shop on main road', 'indiranagar', 'High footfall, suits retail or cafe.', ['property_type' => 'Commercial', 'listing_for' => 'Rent', 'price' => 120000]],
                ['Residential plot, 1,500 sq ft', 'domlur', 'Clear title, corner plot.', ['property_type' => 'Plot', 'listing_for' => 'Sale', 'price' => 21000000]],
            ],
            'restaurants' => [
                ['Coastal Kitchen', 'domlur', 'Seafood and Mangalorean thalis.', ['cuisine' => ['South Indian'], 'price_for_two' => 900, 'veg_only' => false, 'delivery' => true]],
                ['Green Leaf Veg Meals', 'indiranagar', 'Unlimited South Indian meals at lunch.', ['cuisine' => ['South Indian'], 'price_for_two' => 400, 'veg_only' => true, 'delivery' => true]],
                ['Dragon Bowl', 'domlur', 'Indo-Chinese noodles and rice bowls.', ['cuisine' => ['Chinese'], 'price_for_two' => 600, 'veg_only' => false, 'delivery' => true]],
            ],
            'clinics-hospitals' => [
                ['Domlur Family Clinic', 'domlur', 'General physician, morning and evening.', ['speciality' => 'General', 'open_24x7' => false, 'emergency' => false]],
                ['Bright Smile Dental', 'indiranagar', 'Cleaning, fillings and braces.', ['speciality' => 'Dental', 'open_24x7' => false, 'emergency' => false]],
                ['CityCare Multi-speciality Hospital', 'domlur', 'Round-the-clock emergency care.', ['speciality' => 'Multi-speciality', 'open_24x7' => true, 'emergency' => true]],
            ],
            'gyms-fitness' => [
                ['Pulse Fitness Studio', 'indiranagar', 'Strength and cardio, personal trainers.', ['facility_type' => 'Gym', 'monthly_fee' => 2500, 'trial_available' => true]],
                ['Sunrise Yoga Shala', 'domlur', 'Morning hatha and evening vinyasa.', ['facility_type' => 'Yoga', 'monthly_fee' => 1800, 'trial_available' => true]],
                ['Beat Dance & Zumba', 'domlur', 'Zumba batches for all levels.', ['facility_type' => 'Zumba / Dance', 'monthly_fee' => 1500, 'trial_available' => false]],
            ],
            'grocery-stores' => [
                ['Daily Fresh Supermarket', 'domlur', 'Groceries, household and personal care.', ['store_type' => 'Supermarket', 'home_delivery' => true]],
                ['Nature Basket Organics', 'indiranagar', 'Organic staples and fresh produce.', ['store_type' => 'Organic', 'home_delivery' => true]],
                ['Corner Kirana', 'domlur', 'Everyday essentials, open till late.', ['store_type' => 'Kirana', 'home_delivery' => false]],
            ],
            'salons-spas' => [
                ['Style Studio Unisex Salon', 'indiranagar', 'Haircuts, colour and styling.', ['service_type' => 'Salon', 'audience' => 'Unisex', 'appointment_only' => false]],
                ['Calm Waters Spa', 'domlur', 'Massages and body treatments.', ['service_type' => 'Spa', 'audience' => 'Unisex', 'appointment_only' => true]],
                ['Classic Cuts Barber', 'domlur', 'Haircut and beard grooming.', ['service_type' => 'Barber', 'audience' => 'Men', 'appointment_only' => false]],
            ],
            'home-services' => [
                ['Spotless Deep Cleaning', 'indiranagar', 'Full-home and kitchen deep cleaning.', ['service' => 'Cleaning', 'emergency' => false, 'starting_price' => 1499]],
                ['Quick Pest Control', 'domlur', 'Cockroach, termite and bed bug treatment.', ['service' => 'Pest control', 'emergency' => false, 'starting_price' => 899]],
            ],
        ];

        $hour = 0;
        foreach ($ads as $slug => $rows) {
            $category = CatalogCategory::where('slug', $slug)->firstOrFail();
            foreach ($rows as $row) {
                [$title, $area, $summary, $attrs] = $row;
                $description = $row[4] ?? $summary.' This is fictional demo data for local development.';
                $published = now()->subHours(++$hour);
                CatalogListing::updateOrCreate(['slug' => 'showcase-'.str($title)->slug()], [
                    'category_id' => $category->id, 'city_id' => $city->id, 'locality_id' => $areas[$area]->id,
                    'title' => $title, 'summary' => $summary,
                    'description' => $description,
                    'attributes' => AttributeValidator::clean($category, $attrs),
                    'status' => 'published', 'published_at' => $published, 'refreshed_at' => $published, 'expires_at' => null,
                ]);
            }
        }

        $this->properties($city, $areas);
    }

    /** Fictional flats and rooms for the property search (House/Flat), posted by one demo owner. */
    private function properties(City $city, array $areas): void
    {
        $owner = User::firstOrCreate(['email' => 'owner.demo@domlur.test'], [
            'name' => 'Demo Property Owner', 'phone' => '9770000020', 'password' => 'Owner@12345', 'status' => 'active',
        ]);
        $roleId = Role::where('slug', Role::PROPERTY_MANAGER)->value('id');
        if ($roleId && ! $owner->roles()->where('roles.id', $roleId)->exists()) {
            $owner->roles()->attach($roleId);
        }

        // [title, locality, type, bhk, rent, furnishing, gender, tenant]
        $rows = [
            ['Sunny 2 BHK near Domlur flyover', 'domlur', 'flat', 2, 32000, 'semi_furnished', 'any', 'Family'],
            ['Furnished 1 BHK for working professionals', 'indiranagar', 'flat', 1, 24000, 'furnished', 'any', 'Bachelors'],
            ['Spacious 3 BHK with balcony', 'domlur', 'flat', 3, 48000, 'semi_furnished', 'any', 'Family'],
            ['Private room in a 3 BHK, women only', 'indiranagar', 'room', 3, 14000, 'furnished', 'female', 'Working women'],
            ['Flatmate wanted for a 2 BHK', 'domlur', 'flatmate', 2, 12500, 'furnished', 'male', 'Working men'],
            ['Compact 1 BHK, budget friendly', 'domlur', 'flat', 1, 16000, 'unfurnished', 'any', 'Anyone'],
            ['Premium 2 BHK with gym and pool', 'indiranagar', 'flat', 2, 55000, 'furnished', 'any', 'Family'],
            ['Room with attached bath near metro', 'indiranagar', 'room', 2, 11000, 'semi_furnished', 'any', 'Anyone'],
        ];
        foreach ($rows as $i => [$title, $area, $type, $bhk, $rent, $furnishing, $gender, $tenant]) {
            Listing::updateOrCreate(['slug' => 'showcase-'.str($title)->slug()], [
                'owner_id' => $owner->id, 'type' => $type, 'city_id' => $city->id, 'locality_id' => $areas[$area]->id,
                'title' => $title, 'description' => 'Fictional demo listing for local development. Close to shops, buses and the Domlur flyover.',
                'rent' => $rent, 'deposit' => $rent * 3, 'maintenance' => $type === 'flat' ? 2500 : 0, 'bhk' => $bhk,
                'furnishing' => $furnishing, 'gender_preference' => $gender, 'preferred_tenant' => $tenant, 'spots' => 1,
                'status' => 'approved', 'posted_at' => now()->subHours($i * 7 + 1), 'available_from' => now()->addDays(5 + $i)->toDateString(),
            ]);
        }
    }
}
