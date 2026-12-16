<?php

namespace Tests\Feature;

use App\Models\Carevent;
use App\Models\Garage;
use App\Models\Listing;
use App\Models\SparePart;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SharePreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->user = User::factory()->create();
    }

    /** What a link-preview robot reads, with HTML entities decoded as it would. */
    private function tags(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('/<meta (?:property|name)="((?:og|twitter):[^"]+)" content="([^"]*)">/', $html, $matches);

        return array_map(fn ($value) => html_entity_decode($value, ENT_QUOTES), array_combine($matches[1], $matches[2]));
    }

    private function car(array $vehicle = [], string $status = 'Approved'): string
    {
        $listing = Listing::create(['ads_status' => $status, 'user_id' => $this->user->id]);
        $vehicle = Vehicle::forceCreate($vehicle + [
            'listing_id' => $listing->id, 'year_of_build' => 2015, 'price' => '1250000', 'mileage' => 90000,
            'fuel_type' => 'Petrol', 'front_img' => 'front 1.jpg', 'views' => 0,
        ]);

        return "/vehicle/{$listing->id}/{$vehicle->id}";
    }

    public function test_car_link_shows_name_price_details_and_photo(): void
    {
        $tags = $this->tags($this->car());

        $this->assertSame('2015 - Ksh 1,250,000', $tags['og:title']);
        $this->assertSame('90,000 km · Petrol', $tags['og:description']);
        $this->assertSame(url('/share-preview/photos/front%201.jpg'), $tags['og:image']);
        $this->assertSame('summary_large_image', $tags['twitter:card']);
    }

    public function test_text_from_sellers_cannot_break_out_of_the_tags(): void
    {
        $url = $this->car(['fuel_type' => '"><script>alert(1)</script>']);

        $this->get($url)->assertDontSee('<script>alert(1)</script>', false);
        $this->assertStringContainsString('"><script>', $this->tags($url)['og:description']);
    }

    public function test_car_without_photo_or_price_and_expired_car(): void
    {
        $tags = $this->tags($this->car(['front_img' => null, 'price' => null], 'Expired'));

        $this->assertSame('2015', $tags['og:title']);
        $this->assertStringStartsWith('No longer available', $tags['og:description']);
        $this->assertSame(asset('images/king2.png'), $tags['og:image']);
    }

    public function test_other_pages_have_previews(): void
    {
        $part = SparePart::forceCreate(['make' => 'Toyota', 'item_name' => 'Bumper', 'price' => 5000, 'location' => 'Nairobi', 'condition' => 'Used', 'item_description' => 'x', 'front_img' => 'p.jpg', 'user_id' => $this->user->id]);
        $garage = Garage::forceCreate(['garage_title' => "Tom's Garage", 'garage_location' => 'Thika', 'garage_description' => '<p>Engine work</p>', 'front_img' => 'garages/g.jpg', 'user_id' => $this->user->id]);
        $event = Carevent::create(['event_title' => 'Meet', 'event_date' => '2027-01-05', 'event_location' => 'Nakuru', 'event_image' => 'e.jpg', 'user_id' => $this->user->id]);

        $this->assertSame('Toyota Bumper - Ksh 5,000', $this->tags("/sparepart/{$part->id}")['og:title']);

        $tags = $this->tags("/garage/{$garage->id}");
        $this->assertStringContainsString("Tom's Garage", $tags['og:title']);
        $this->assertSame('Thika · Engine work', $tags['og:description']);
        $this->assertSame(url('/share-preview/garages/g.jpg'), $tags['og:image']);

        $this->assertSame('05 Jan 2027 · Nakuru', $this->tags("/events/{$event->id}")['og:description']);
        $this->assertSame('summary', $this->tags('/')['twitter:card']);
    }

    public function test_preview_image_is_small_and_the_right_shape(): void
    {
        $photo = UploadedFile::fake()->image('big.jpg', 2400, 3200);
        Storage::disk('public')->putFileAs('photos', $photo, 'big.jpg');

        foreach ([1, 2] as $visit) {
            $response = $this->get('/share-preview/photos/big.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $path = $response->baseResponse->getFile()->getPathname();
            $this->assertSame([1200, 630], array_slice(getimagesize($path), 0, 2));
            $this->assertLessThan(300 * 1024, filesize($path));
        }
        $this->assertCount(1, Storage::disk('public')->files('previews'));
    }

    public function test_bad_requests_and_unreadable_photos(): void
    {
        Storage::disk('public')->put('photos/broken.jpg', 'not an image');

        $this->get('/share-preview/photos/missing.jpg')->assertNotFound();
        $this->get('/share-preview/secret/file.jpg')->assertNotFound();
        $this->get('/share-preview/photos/..%2F..%2F.env')->assertNotFound();
        $this->get('/share-preview/photos/broken.jpg')->assertRedirect(asset('storage/photos/broken.jpg'));
    }
}
