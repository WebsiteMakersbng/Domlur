<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use App\Models\CatalogFieldDefinition;
use Illuminate\Database\Seeder;

/**
 * Seeds the eight launch categories and their starter attributes.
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
    public const CATEGORIES = [
        'restaurants' => ['name' => 'Restaurants', 'icon' => 'utensils', 'description' => 'Restaurants, cafes and bakeries near you.', 'fields' => [
            ['cuisine', 'Cuisine', 'multiselect', ['North Indian', 'South Indian', 'Chinese', 'Continental', 'Street food', 'Bakery & cafe'], false, true],
            ['price_for_two', 'Average price for two (₹)', 'number', null, false, true],
            ['veg_only', 'Pure vegetarian', 'boolean', null, false, true],
            ['delivery', 'Home delivery', 'boolean', null, false, false],
        ]],
        'pg-rentals' => ['name' => 'PG / Rentals', 'icon' => 'house', 'description' => 'Paying guest stays and rooms for rent.', 'fields' => [
            ['sharing', 'Sharing', 'select', ['Single', '2-sharing', '3-sharing', '4+ sharing'], false, true],
            ['gender', 'Suitable for', 'select', ['Men', 'Women', 'Any'], false, true],
            ['monthly_rent', 'Monthly rent (₹)', 'number', null, false, true],
            ['meals_included', 'Meals included', 'boolean', null, false, true],
        ]],
        'real-estate' => ['name' => 'Real Estate', 'icon' => 'building-2', 'description' => 'Flats, villas, plots and commercial space.', 'fields' => [
            ['property_type', 'Property type', 'select', ['Flat', 'Villa', 'Plot', 'Commercial'], false, true],
            ['bhk', 'BHK', 'select', ['1', '2', '3', '4+'], false, true],
            ['listing_for', 'Listing for', 'select', ['Rent', 'Sale'], false, true],
            ['price', 'Price (₹)', 'number', null, false, true],
        ]],
        'clinics-hospitals' => ['name' => 'Clinics & Hospitals', 'icon' => 'stethoscope', 'description' => 'Clinics, hospitals and diagnostic centres.', 'fields' => [
            ['speciality', 'Speciality', 'select', ['General', 'Dental', 'Pediatrics', 'Orthopedics', 'Eye care', 'Multi-speciality'], false, true],
            ['open_24x7', 'Open 24x7', 'boolean', null, false, true],
            ['emergency', 'Emergency services', 'boolean', null, false, true],
        ]],
        'gyms-fitness' => ['name' => 'Gyms & Fitness', 'icon' => 'dumbbell', 'description' => 'Gyms, yoga studios and fitness classes.', 'fields' => [
            ['facility_type', 'Facility type', 'select', ['Gym', 'Yoga', 'Zumba / Dance', 'CrossFit', 'Swimming'], false, true],
            ['monthly_fee', 'Monthly fee (₹)', 'number', null, false, true],
            ['trial_available', 'Free trial available', 'boolean', null, false, true],
        ]],
        'grocery-stores' => ['name' => 'Grocery Stores', 'icon' => 'shopping-cart', 'description' => 'Supermarkets, kirana and fresh produce.', 'fields' => [
            ['store_type', 'Store type', 'select', ['Supermarket', 'Kirana', 'Organic', 'Dairy & bakery', 'Fruits & vegetables'], false, true],
            ['home_delivery', 'Home delivery', 'boolean', null, false, true],
        ]],
        'salons-spas' => ['name' => 'Salons & Spas', 'icon' => 'scissors', 'description' => 'Salons, barbers and spas.', 'fields' => [
            ['service_type', 'Service type', 'select', ['Salon', 'Spa', 'Barber', 'Bridal'], false, true],
            ['audience', 'For', 'select', ['Men', 'Women', 'Unisex'], false, true],
            ['appointment_only', 'Appointment only', 'boolean', null, false, false],
        ]],
        'home-services' => ['name' => 'Home Services', 'icon' => 'wrench', 'description' => 'Plumbing, electrical, cleaning and repairs.', 'fields' => [
            ['service', 'Service', 'select', ['Plumbing', 'Electrical', 'Cleaning', 'Carpentry', 'Painting', 'Pest control', 'AC repair', 'Appliance repair'], false, true],
            ['emergency', 'Emergency callouts', 'boolean', null, false, true],
            ['starting_price', 'Starting price (₹)', 'number', null, false, true],
        ]],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::CATEGORIES as $slug => $def) {
            $order += 10;
            $category = CatalogCategory::firstOrCreate(
                ['slug' => $slug],
                ['name' => $def['name'], 'icon' => $def['icon'], 'description' => $def['description'], 'sort_order' => $order],
            );

            foreach ($def['fields'] as $i => [$key, $label, $type, $options, $required, $filterable]) {
                CatalogFieldDefinition::firstOrCreate(
                    ['category_id' => $category->id, 'key' => $key],
                    ['label' => $label, 'type' => $type, 'options' => $options, 'is_required' => $required, 'is_filterable' => $filterable, 'sort_order' => ($i + 1) * 10],
                );
            }
        }
    }
}
