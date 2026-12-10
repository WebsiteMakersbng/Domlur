<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use App\Models\CatalogFieldDefinition;
use Illuminate\Database\Seeder;

/**
 * Seeds the launch categories and their starter attributes.
 *
 * Idempotent and safe in any environment: rows are matched by slug (categories)
 * and (category, key) (fields) and only CREATED when missing — an existing row is
 * never overwritten, so renames, archiving and attribute edits made by staff at
 * runtime survive a re-run.
 *
 * The attribute lists are PROVISIONAL starter sets pending client sign-off
 * (docs/marketplace/00-baseline.md, Q2). Staff can change them without a deploy.
 *
 * Run alone with: php artisan db:seed --class=MarketplaceCategorySeeder
 */
class MarketplaceCategorySeeder extends Seeder
{
    // Field tuple: [key, label, type, options, required, filterable, extra]. extra (optional):
    //   'step' => type | intent | price (default details): where the "Post your ad" page asks for it
    //   'when' => [controlling key, [values]]: the field only applies to those values (e.g. BHK only for flats)
    //   'unit' => short unit shown beside the input
    // Keys and option values already in use are never renamed, so existing listings and filters keep working.
    private const RESIDENTIAL = ['property_type', ['Flat', 'Villa']];

    private const BUILT = ['property_type', ['Flat', 'Villa', 'Commercial', 'Office', 'Shop']];

    private const RENTED = ['listing_for', ['Rent', 'Lease']];

    private const MOTOR = ['vehicle_type', ['Car', 'Bike', 'Scooter', 'Commercial']];

    public const CATEGORIES = [
        'restaurants' => ['name' => 'Restaurants', 'icon' => 'utensils', 'description' => 'Restaurants, cafes and bakeries near you.', 'fields' => [
            ['cuisine', 'Cuisine', 'multiselect', ['North Indian', 'South Indian', 'Chinese', 'Continental', 'Street food', 'Bakery & cafe'], false, true],
            ['price_for_two', 'Average price for two (₹)', 'number', null, false, true, ['step' => 'price']],
            ['veg_only', 'Pure vegetarian', 'boolean', null, false, true],
            ['delivery', 'Home delivery', 'boolean', null, false, false],
        ]],
        'pg-rentals' => ['name' => 'PG / Rentals', 'icon' => 'house', 'description' => 'Paying guest stays and rooms for rent.', 'fields' => [
            ['gender', 'Suitable for', 'select', ['Men', 'Women', 'Any'], false, true, ['step' => 'type']],
            ['sharing', 'Sharing', 'select', ['Single', '2-sharing', '3-sharing', '4+ sharing'], false, true],
            ['meals_included', 'Meals included', 'boolean', null, false, true],
            ['amenities', 'Amenities', 'multiselect', ['WiFi', 'Laundry', 'Housekeeping', 'Power backup', 'CCTV', 'Parking'], false, false],
            ['house_rules', 'House rules', 'text', null, false, false],
            ['available_from', 'Available from', 'date', null, false, false],
            ['monthly_rent', 'Monthly rent (₹)', 'number', null, false, true, ['step' => 'price']],
            ['security_deposit', 'Security deposit (₹)', 'number', null, false, false, ['step' => 'price']],
        ]],
        'real-estate' => ['name' => 'Real Estate', 'icon' => 'building-2', 'description' => 'Flats, villas, plots and commercial space.', 'fields' => [
            ['property_type', 'Property type', 'select', ['Flat', 'Villa', 'Plot', 'Commercial', 'Office', 'Shop'], false, true, ['step' => 'type']],
            ['listing_for', 'Listing for', 'select', ['Rent', 'Sale', 'Lease'], false, true, ['step' => 'intent']],
            ['bhk', 'BHK', 'select', ['1', '2', '3', '4+'], false, true, ['when' => self::RESIDENTIAL]],
            ['bathrooms', 'Bathrooms', 'select', ['1', '2', '3', '4', '5+'], false, false, ['when' => self::RESIDENTIAL]],
            ['furnishing', 'Furnishing', 'select', ['Furnished', 'Semi-furnished', 'Unfurnished'], false, false, ['when' => self::BUILT]],
            ['construction_status', 'Construction status', 'select', ['New launch', 'Ready to move', 'Under construction'], false, false, ['when' => self::BUILT]],
            ['listed_by', 'Listed by', 'select', ['Owner', 'Dealer', 'Builder'], false, false],
            ['super_area', 'Super built-up area', 'number', null, false, false, ['when' => self::BUILT, 'unit' => 'sq ft']],
            ['carpet_area', 'Carpet area', 'number', null, false, false, ['when' => self::BUILT, 'unit' => 'sq ft']],
            ['plot_area', 'Plot area', 'number', null, false, false, ['when' => ['property_type', ['Plot']], 'unit' => 'sq ft']],
            ['total_floors', 'Total floors', 'number', null, false, false, ['when' => self::BUILT]],
            ['floor_no', 'Floor number', 'number', null, false, false, ['when' => self::BUILT]],
            ['car_parking', 'Car parking', 'select', ['0', '1', '2', '3+'], false, false, ['when' => self::BUILT]],
            ['facing', 'Facing', 'select', ['East', 'West', 'North', 'South', 'North-East', 'North-West', 'South-East', 'South-West'], false, false],
            ['society_name', 'Project / society name', 'text', null, false, false],
            ['preferred_tenants', 'Preferred tenants', 'multiselect', ['Family', 'Bachelors', 'Company'], false, false, ['when' => self::RESIDENTIAL]],
            ['available_from', 'Available from', 'date', null, false, false, ['when' => self::BUILT]],
            ['amenities', 'Amenities', 'multiselect', ['Lift', 'Power backup', 'Gym', 'Swimming pool', 'Security', 'Parking', 'Clubhouse', 'Garden'], false, false, ['when' => self::RESIDENTIAL]],
            ['price', 'Price (₹)', 'number', null, false, true, ['step' => 'price']],
            ['security_deposit', 'Security deposit (₹)', 'number', null, false, false, ['step' => 'price', 'when' => self::RENTED]],
            ['maintenance', 'Maintenance (₹ per month)', 'number', null, false, false, ['step' => 'price', 'when' => self::RENTED]],
        ]],
        'clinics-hospitals' => ['name' => 'Clinics & Hospitals', 'icon' => 'stethoscope', 'description' => 'Clinics, hospitals and diagnostic centres.', 'fields' => [
            ['speciality', 'Speciality', 'select', ['General', 'Dental', 'Pediatrics', 'Orthopedics', 'Eye care', 'Multi-speciality'], false, true, ['step' => 'type']],
            ['open_24x7', 'Open 24x7', 'boolean', null, false, true],
            ['emergency', 'Emergency services', 'boolean', null, false, true],
        ]],
        'gyms-fitness' => ['name' => 'Gyms & Fitness', 'icon' => 'dumbbell', 'description' => 'Gyms, yoga studios and fitness classes.', 'fields' => [
            ['facility_type', 'Facility type', 'select', ['Gym', 'Yoga', 'Zumba / Dance', 'CrossFit', 'Swimming'], false, true, ['step' => 'type']],
            ['monthly_fee', 'Monthly fee (₹)', 'number', null, false, true, ['step' => 'price']],
            ['trial_available', 'Free trial available', 'boolean', null, false, true],
        ]],
        'grocery-stores' => ['name' => 'Grocery Stores', 'icon' => 'shopping-cart', 'description' => 'Supermarkets, kirana and fresh produce.', 'fields' => [
            ['store_type', 'Store type', 'select', ['Supermarket', 'Kirana', 'Organic', 'Dairy & bakery', 'Fruits & vegetables'], false, true, ['step' => 'type']],
            ['home_delivery', 'Home delivery', 'boolean', null, false, true],
        ]],
        'salons-spas' => ['name' => 'Salons & Spas', 'icon' => 'scissors', 'description' => 'Salons, barbers and spas.', 'fields' => [
            ['service_type', 'Service type', 'select', ['Salon', 'Spa', 'Barber', 'Bridal'], false, true, ['step' => 'type']],
            ['audience', 'For', 'select', ['Men', 'Women', 'Unisex'], false, true],
            ['appointment_only', 'Appointment only', 'boolean', null, false, false],
        ]],
        'home-services' => ['name' => 'Home Services', 'icon' => 'wrench', 'description' => 'Plumbing, electrical, cleaning and repairs.', 'fields' => [
            ['service', 'Service', 'select', ['Plumbing', 'Electrical', 'Cleaning', 'Carpentry', 'Painting', 'Pest control', 'AC repair', 'Appliance repair'], false, true, ['step' => 'type']],
            ['emergency', 'Emergency callouts', 'boolean', null, false, true],
            ['starting_price', 'Starting price (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        // Classifieds: things people buy, sell or rent locally. Same provisional starter-attribute rule as above.
        'mobiles-electronics' => ['name' => 'Mobiles & Electronics', 'icon' => 'smartphone', 'description' => 'Phones, laptops, TVs and appliances to buy, sell or rent.', 'fields' => [
            ['item_type', 'Item', 'select', ['Mobile phone', 'Tablet', 'Laptop', 'TV', 'Camera', 'Home appliance', 'Accessories'], false, true, ['step' => 'type']],
            ['listing_for', 'Listing for', 'select', ['Sale', 'Rent'], false, true, ['step' => 'intent']],
            ['brand', 'Brand', 'text', null, false, false],
            ['model', 'Model', 'text', null, false, false],
            ['condition', 'Condition', 'select', ['New', 'Like new', 'Used'], false, true],
            ['price', 'Price (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        'vehicles' => ['name' => 'Vehicles', 'icon' => 'car', 'description' => 'Cars, bikes and scooters to buy, sell or rent.', 'fields' => [
            ['vehicle_type', 'Vehicle type', 'select', ['Car', 'Bike', 'Scooter', 'Bicycle', 'Commercial', 'Spare parts'], false, true, ['step' => 'type']],
            ['listing_for', 'Listing for', 'select', ['Sale', 'Rent'], false, true, ['step' => 'intent']],
            ['brand', 'Brand', 'text', null, false, false],
            ['model', 'Model', 'text', null, false, false],
            ['variant', 'Variant', 'text', null, false, false, ['when' => self::MOTOR]],
            ['year', 'Year', 'number', null, false, false, ['when' => self::MOTOR]],
            ['fuel', 'Fuel', 'select', ['Petrol', 'Diesel', 'CNG', 'Electric'], false, true, ['when' => self::MOTOR]],
            ['transmission', 'Transmission', 'select', ['Manual', 'Automatic'], false, false, ['when' => ['vehicle_type', ['Car', 'Commercial']]]],
            ['km_driven', 'Kilometres driven', 'number', null, false, false, ['when' => self::MOTOR, 'unit' => 'km']],
            ['owners', 'Owners', 'select', ['1st', '2nd', '3rd+'], false, false, ['when' => self::MOTOR]],
            ['price', 'Price (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        'home-furniture' => ['name' => 'Home & Furniture', 'icon' => 'sofa', 'description' => 'Furniture, decor and household items.', 'fields' => [
            ['item_type', 'Item', 'select', ['Sofa', 'Bed', 'Wardrobe', 'Dining table', 'Study table', 'Chair', 'Decor', 'Kitchenware'], false, true, ['step' => 'type']],
            ['listing_for', 'Listing for', 'select', ['Sale', 'Rent'], false, true, ['step' => 'intent']],
            ['condition', 'Condition', 'select', ['New', 'Like new', 'Used'], false, true],
            ['price', 'Price (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        'jobs' => ['name' => 'Jobs', 'icon' => 'briefcase', 'description' => 'Local jobs and part-time work around Domlur.', 'fields' => [
            ['job_type', 'Job type', 'select', ['Full-time', 'Part-time', 'Contract', 'Internship'], false, true, ['step' => 'type']],
            ['role', 'Role', 'select', ['Office & admin', 'Sales', 'Delivery & driver', 'Hospitality', 'Housekeeping', 'IT & software', 'Teaching', 'Other'], false, true],
            ['company_name', 'Company name', 'text', null, false, false],
            ['experience', 'Experience', 'select', ['Fresher', '1-3 yrs', '3-5 yrs', '5+ yrs'], false, false],
            ['openings', 'Openings', 'number', null, false, false],
            ['qualification', 'Education', 'select', ['Any', '10th / 12th pass', 'Diploma / ITI', 'Graduate', 'Postgraduate'], false, false],
            ['work_shift', 'Work shift', 'select', ['Day shift', 'Morning / Evening', 'Night shift', 'Flexible hours'], false, false],
            ['skills', 'Key skills', 'text', null, false, false],
            ['work_from_home', 'Work from home', 'boolean', null, false, true],
            ['monthly_salary', 'Monthly salary (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        'fashion-beauty' => ['name' => 'Fashion & Beauty', 'icon' => 'shirt', 'description' => 'Clothing, footwear, accessories and beauty.', 'fields' => [
            ['item_type', 'Item', 'select', ['Clothing', 'Footwear', 'Bags', 'Jewellery', 'Watches', 'Beauty & grooming'], false, true, ['step' => 'type']],
            ['for', 'For', 'select', ['Men', 'Women', 'Kids', 'Unisex'], false, true],
            ['condition', 'Condition', 'select', ['New', 'Like new', 'Used'], false, true],
            ['price', 'Price (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        'pets' => ['name' => 'Pets', 'icon' => 'paw-print', 'description' => 'Pet adoption, supplies, grooming and care.', 'fields' => [
            ['listing_type', 'Listing type', 'select', ['Adoption', 'Pet supplies', 'Grooming', 'Boarding', 'Training', 'Vet care'], false, true, ['step' => 'type']],
            ['pet', 'Pet', 'select', ['Dog', 'Cat', 'Bird', 'Fish', 'Other'], false, true],
            ['price', 'Price (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        'agriculture-farming' => ['name' => 'Agriculture & Farming', 'icon' => 'sprout', 'description' => 'Plants, seeds, tools and farm produce.', 'fields' => [
            ['item_type', 'Item', 'select', ['Plants & seeds', 'Farm produce', 'Tools & equipment', 'Fertiliser & soil', 'Gardening services'], false, true, ['step' => 'type']],
            ['organic', 'Organic', 'boolean', null, false, true],
            ['price', 'Price (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
        // The sixteenth tile: the home grid is eight columns, so fifteen categories left one empty cell in the
        // second row. Schools, coaching and tuition are the most common local-search need not yet covered.
        'education-tutoring' => ['name' => 'Education & Tutoring', 'icon' => 'graduation-cap', 'description' => 'Schools, coaching centres, tuitions and hobby classes.', 'fields' => [
            ['service_type', 'Service type', 'select', ['School', 'Coaching centre', 'Tuition', 'Hobby class', 'Test prep', 'Language class'], false, true, ['step' => 'type']],
            ['mode', 'Mode', 'select', ['In person', 'Online', 'Both'], false, true],
            ['subjects', 'Subjects', 'multiselect', ['Maths', 'Science', 'English', 'Music', 'Art', 'Computers'], false, false],
            ['fee', 'Fee (₹)', 'number', null, false, true, ['step' => 'price']],
        ]],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::CATEGORIES as $slug => $def) {
            $order += 10;
            CatalogCategory::firstOrCreate(
                ['slug' => $slug],
                ['name' => $def['name'], 'icon' => $def['icon'], 'description' => $def['description'], 'sort_order' => $order],
            );
        }
        $this->syncFields(appendOptions: false);
    }

    /**
     * Creates missing fields and fills in where the posting page asks for each one. Staff edits to labels,
     * required/filterable flags, order and archiving always survive; an existing field's step, condition and unit
     * are only set while still empty. appendOptions (used once, by the migration that introduced these fields)
     * also adds new option values to existing fields, never removing one.
     */
    public function syncFields(bool $appendOptions): void
    {
        foreach (self::CATEGORIES as $slug => $def) {
            $category = CatalogCategory::where('slug', $slug)->first();
            if (! $category) {
                continue;
            }
            foreach ($def['fields'] as $i => $tuple) {
                [$key, $label, $type, $options, $required, $filterable] = $tuple;
                $extra = $tuple[6] ?? [];
                $layout = [
                    'step' => $extra['step'] ?? null,
                    'show_when' => isset($extra['when']) ? ['key' => $extra['when'][0], 'in' => $extra['when'][1]] : null,
                    'unit' => $extra['unit'] ?? null,
                ];
                $field = CatalogFieldDefinition::firstOrCreate(
                    ['category_id' => $category->id, 'key' => $key],
                    ['label' => $label, 'type' => $type, 'options' => $options, 'is_required' => $required, 'is_filterable' => $filterable, 'sort_order' => ($i + 1) * 10] + $layout,
                );
                if ($field->wasRecentlyCreated) {
                    continue;
                }
                $changes = array_filter($layout, fn ($v, $k) => $v !== null && $field->{$k} === null, ARRAY_FILTER_USE_BOTH);
                if ($appendOptions && $options && in_array($field->type, ['select', 'multiselect'], true)) {
                    $merged = array_values(array_unique([...($field->options ?? []), ...$options]));
                    if ($merged !== ($field->options ?? [])) {
                        $changes['options'] = $merged;
                    }
                }
                if ($changes) {
                    $field->update($changes);
                }
            }
        }
    }
}
