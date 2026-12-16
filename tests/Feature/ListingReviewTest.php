<?php

namespace Tests\Feature;

use App\Models\Carmake;
use App\Models\Carmodel;
use App\Models\Category;
use App\Models\City;
use App\Models\Listing;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingReviewTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = 'Well kept family car with full service history, new tyres, clean interior and no accidents at all.';

    private Carmodel $model;
    private int $categoryId;
    private int $cityId;
    private int $shade = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        $this->seed(RoleSeeder::class);
        $make = Carmake::forceCreate(['make' => 'Toyota']);
        $this->model = Carmodel::forceCreate(['model' => 'Axio', 'make_id' => $make->id]);
        $this->categoryId = Category::forceCreate(['category_name' => 'Cars'])->id;
        $this->cityId = City::forceCreate(['city' => 'Nairobi'])->id;
    }

    private function user(int $role = 3): User
    {
        $user = User::factory()->create();
        $user->roles()->sync([$role]);

        return $user;
    }

    private function photo(): UploadedFile
    {
        $this->shade++;
        $image = imagecreatetruecolor(40, 40);
        imagefill($image, 0, 0, imagecolorallocate($image, $this->shade % 255, 90, 90));
        $path = tempnam(sys_get_temp_dir(), 'car');
        imagejpeg($image, $path);
        file_put_contents($path, uniqid('', true), FILE_APPEND); // make every file unique

        return new UploadedFile($path, 'car.jpg', 'image/jpeg', null, true);
    }

    private function submit(User $user, array $data = []): Listing
    {
        $photos = [];
        foreach (['front_img', 'back_img', 'right_img', 'left_img', 'interiorf_img', 'interiorb_img'] as $field) {
            $photos[$field] = $this->photo();
        }

        $this->actingAs($user)->post('/user/store_vehiclesale', $data + $photos + [
            'category' => $this->categoryId, 'city' => $this->cityId, 'model_id' => $this->model->id,
            'year_of_build' => 2015, 'condition' => 'Used', 'transmission' => 'Auto', 'fuel_type' => 'Petrol',
            'exchange' => 'No', 'price' => '1,000,000', 'description' => self::TEXT . $this->shade, 'body_type' => 'Saloon',
            'duty_type' => 'Paid', 'interior_type' => 'Cloth', 'engine_size' => '1500', 'vehicle_type' => 'Saloon', 'color' => 'White',
        ])->assertSessionHasNoErrors()->assertRedirect('/user/index_vehiclesale');

        return Listing::latest('id')->first();
    }

    public function test_normal_car_goes_live_straight_away(): void
    {
        $listing = $this->submit($this->user());

        $this->assertSame('Approved', $listing->ads_status);
        $this->assertNull($listing->review_reason);
    }

    public function test_odd_prices_are_held(): void
    {
        $this->assertStringContainsString('very low', $this->submit($this->user(), ['price' => '500'])->review_reason);

        for ($i = 0; $i < 5; $i++) {
            $this->submit($this->user());
        }
        $this->assertStringContainsString('similar cars', $this->submit($this->user(), ['price' => '200,000'])->review_reason);
    }

    public function test_copied_photo_or_description_is_held_but_relisting_your_own_is_fine(): void
    {
        $seller = $this->user();
        $photo = $this->photo();
        $path = $photo->getPathname();
        $again = fn () => new UploadedFile($path, 'other-name.jpg', 'image/jpeg', null, true);
        $this->submit($seller, ['front_img' => $photo, 'description' => self::TEXT]);

        $this->assertSame('Approved', $this->submit($seller, ['front_img' => $again(), 'description' => self::TEXT])->ads_status);
        $this->assertStringContainsString('Same photo', $this->submit($this->user(), ['front_img' => $again()])->review_reason);
        $this->assertStringContainsString('Same description', $this->submit($this->user(), ['description' => self::TEXT])->review_reason);
    }

    public function test_held_car_stays_hidden_until_an_admin_approves_it(): void
    {
        $seller = $this->user();
        $listing = $this->submit($seller, ['price' => '500']);
        $url = "/vehicle/{$listing->id}/" . $listing->vehicles()->value('id');
        $this->assertSame('Pending', $listing->ads_status);

        // The seller can't get around the review.
        foreach (['mark_active', 'renew_30d', 'mark_sold', 'mark_active'] as $action) {
            $this->post("/user/listing/{$listing->id}/quick-action", ['action' => $action]);
            $this->assertNotSame('Approved', $listing->fresh()->ads_status);
        }
        $this->get($url)->assertOk();

        $this->actingAs($this->user())->get($url)->assertNotFound();

        $admin = $this->user(1);
        $this->actingAs($admin)->get('/admin/listing')->assertOk()->assertSee('Price is very low');
        $this->put("/admin/update_listing/{$listing->id}", ['ads_status' => 'Approved', 'ads_duration' => '30'])->assertRedirect();
        $this->assertNull($listing->fresh()->review_reason);

        auth()->logout();
        $this->get($url)->assertOk();
    }

    public function test_editing_a_live_car_into_a_scam_price_holds_it(): void
    {
        $seller = $this->user();
        $listing = $this->submit($seller);
        $vehicle = Vehicle::where('listing_id', $listing->id)->first();
        $data = ['city' => $this->cityId, 'model_id' => $this->model->id, 'description' => $vehicle->description];
        $url = "/user/update_vehiclesale/{$listing->id}/{$vehicle->id}";

        $this->put($url, $data + ['price' => '950,000']);
        $this->assertSame('Approved', $listing->fresh()->ads_status);

        $this->put($url, $data + ['price' => '5,000']);
        $this->assertSame('Pending', $listing->fresh()->ads_status);
    }
}
