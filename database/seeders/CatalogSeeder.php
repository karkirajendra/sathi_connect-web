<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Catalog\CategoryKind;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Reference catalogs: 7 categories, 15 interests and 25 PUBLIC Kathmandu
 * Valley meeting places. Coordinates are approximate public landmark
 * positions (sufficient for Haversine radius matching, not survey-grade).
 * Idempotent by slug.
 */
class CatalogSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: CategoryKind}> */
    public const array CATEGORIES = [
        ['Morning Walk', 'morning-walk', CategoryKind::Local],
        ['Running', 'running', CategoryKind::Local],
        ['Cycling', 'cycling', CategoryKind::Local],
        ['Sports', 'sports', CategoryKind::Local],
        ['Coffee & Social', 'coffee-social', CategoryKind::Local],
        ['Hiking', 'hiking', CategoryKind::Trip],
        ['Trip Sharing', 'trip-sharing', CategoryKind::Trip],
        ['Planned Carpool', 'planned-carpool', CategoryKind::Ride],
    ];

    /** @var list<string> */
    public const array INTERESTS = [
        'Hiking', 'Trekking', 'Cycling', 'Photography', 'Running', 'Football', 'Cricket', 'Badminton',
        'Yoga', 'Coffee', 'Music', 'Travel', 'Camping', 'Birdwatching', 'Volunteering',
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: float, 4: float}> name, slug, district, lat, lon */
    public const array LOCATIONS = [
        ['Ratna Park', 'ratna-park', 'Kathmandu', 27.706100, 85.315000],
        ['Thamel Chowk', 'thamel-chowk', 'Kathmandu', 27.715400, 85.312300],
        ['New Baneshwor Chowk', 'new-baneshwor-chowk', 'Kathmandu', 27.691500, 85.342000],
        ['Tinkune', 'tinkune', 'Kathmandu', 27.686800, 85.348700],
        ['Koteshwor Chowk', 'koteshwor-chowk', 'Kathmandu', 27.678900, 85.349400],
        ['Kalanki Chowk', 'kalanki-chowk', 'Kathmandu', 27.693400, 85.281300],
        ['Chabahil Chowk', 'chabahil-chowk', 'Kathmandu', 27.717200, 85.346600],
        ['Boudhanath Stupa Gate', 'boudhanath-stupa-gate', 'Kathmandu', 27.721500, 85.362000],
        ['Swayambhu Main Stairs', 'swayambhu-main-stairs', 'Kathmandu', 27.714900, 85.290400],
        ['Maharajgunj Chowk', 'maharajgunj-chowk', 'Kathmandu', 27.736600, 85.330100],
        ['Balaju Chowk', 'balaju-chowk', 'Kathmandu', 27.727000, 85.304000],
        ['Gongabu Bus Park', 'gongabu-bus-park', 'Kathmandu', 27.735600, 85.314000],
        ['Budhanilkantha Temple', 'budhanilkantha-temple', 'Kathmandu', 27.765000, 85.365000],
        ['Shivapuri National Park Gate', 'shivapuri-gate', 'Kathmandu', 27.774500, 85.366400],
        ['Sundarijal Trailhead', 'sundarijal-trailhead', 'Kathmandu', 27.771400, 85.427500],
        ['Chandragiri Cable Car Base', 'chandragiri-cable-car-base', 'Kathmandu', 27.687600, 85.206900],
        ['Tribhuvan University Gate, Kirtipur', 'tu-gate-kirtipur', 'Kathmandu', 27.680600, 85.287800],
        ['Pulchowk', 'pulchowk', 'Lalitpur', 27.678000, 85.316500],
        ['Jawalakhel Chowk', 'jawalakhel-chowk', 'Lalitpur', 27.672700, 85.314100],
        ['Patan Durbar Square', 'patan-durbar-square', 'Lalitpur', 27.672700, 85.325300],
        ['Lagankhel Bus Park', 'lagankhel-bus-park', 'Lalitpur', 27.667000, 85.322600],
        ['Godawari Botanical Garden', 'godawari-botanical-garden', 'Lalitpur', 27.596000, 85.379000],
        ['Bhaktapur Durbar Square', 'bhaktapur-durbar-square', 'Bhaktapur', 27.672200, 85.428000],
        ['Suryabinayak Chowk', 'suryabinayak-chowk', 'Bhaktapur', 27.664000, 85.429000],
        ['Nagarkot View Tower', 'nagarkot-view-tower', 'Bhaktapur', 27.715400, 85.520600],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::CATEGORIES as [$name, $slug, $kind]) {
                ActivityCategory::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'kind' => $kind]);
            }

            foreach (self::INTERESTS as $name) {
                Interest::query()->updateOrCreate(['slug' => str($name)->slug()->toString()], ['name' => $name]);
            }

            foreach (self::LOCATIONS as [$name, $slug, $district, $lat, $lon]) {
                Location::query()->updateOrCreate(
                    ['slug' => $slug],
                    ['name' => $name, 'district' => $district, 'latitude' => $lat, 'longitude' => $lon],
                );
            }
        });
    }
}
