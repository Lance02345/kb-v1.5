<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventDuplicateSubmissions;
use App\Models\Carevent;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\Package;
use App\Models\SparePart;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DuplicateSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        $this->seed(RoleSeeder::class);
        $this->user = User::factory()->create();
        $this->user->roles()->sync([3]);
        $this->actingAs($this->user);
    }

    private function part(array $changes = [])
    {
        return $this->post('/user/spareparts', $changes + [
            '_token' => uniqid(),
            'category' => SparePart::CATEGORIES[0], 'make' => 'Toyota', 'item_name' => 'Bumper',
            'item_description' => 'Front bumper', 'condition' => 'Used', 'location' => 'Nairobi', 'price' => 5000,
            'front_img' => UploadedFile::fake()->image('p.jpg', 40, 40),
        ]);
    }

    public function test_three_clicks_save_one_part_and_all_land_on_the_list(): void
    {
        foreach (range(1, 3) as $click) {
            $this->part()->assertRedirect(route('user.myspareparts'))->assertSessionHas('success');
        }

        $this->assertSame(1, SparePart::count());
        $this->assertSame(1, Invoice::count());
    }

    public function test_a_different_part_photo_or_person_is_still_saved(): void
    {
        $this->part();
        $this->part(['item_name' => 'Bonnet']);
        $this->part(['front_img' => UploadedFile::fake()->image('p.jpg', 60, 40)]);
        $this->actingAs(User::factory()->create());
        $this->part();

        $this->assertSame(4, SparePart::count());
    }

    public function test_a_failed_attempt_can_be_sent_again(): void
    {
        $this->part(['item_name' => ''])->assertSessionHasErrors('item_name');
        $this->part(['item_name' => ''])->assertSessionHasErrors('item_name');
        $this->part()->assertRedirect(route('user.myspareparts'));

        $this->assertSame(1, SparePart::count());
    }

    public function test_deleting_an_item_or_waiting_allows_posting_it_again(): void
    {
        $this->part();
        $this->delete('/user/spareparts/' . SparePart::sole()->id);
        $this->part();
        $this->assertSame(1, SparePart::count());

        $this->travel(11)->minutes();
        $this->part();
        $this->assertSame(2, SparePart::count());
    }

    public function test_a_copy_that_waits_too_long_saves_nothing(): void
    {
        PreventDuplicateSubmissions::$waitSeconds = 0;
        Cache::shouldReceive('get')->andReturn(null, 'working');
        Cache::shouldReceive('add')->once()->andReturn(false);

        try {
            $this->part()->assertSessionHas('info');
        } finally {
            PreventDuplicateSubmissions::$waitSeconds = 25;
        }

        $this->assertSame(0, SparePart::count());
    }

    public function test_events_garages_invoices_and_saved_searches_are_covered(): void
    {
        \App\Models\Category::forceCreate(['id' => 7, 'category_name' => 'Events']);
        $listing = Listing::create(['ads_status' => 'Approved', 'user_id' => $this->user->id]);
        $gold = Package::create(['package_name' => 'Gold', 'package_amount' => 5000, 'package_duration' => 60]);

        foreach (range(1, 2) as $click) {
            $this->post('/user/store_carevent', [
                'event_title' => 'Meet', 'event_description' => 'Cars', 'event_location' => 'Nairobi', 'event_date' => '2027-01-10',
                'event_time' => '10:00', 'organizer' => 'KB', 'event_duration' => '1', 'event_image' => UploadedFile::fake()->image('e.jpg', 40, 40),
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->post('/user/post_invoice', ['listing_id' => $listing->id, 'package_id' => $gold->id])
                ->assertRedirect(route('user.invoice.show', Invoice::where('total', 5000)->sole()->id));
            $this->postJson('/user/saved-searches', ['name' => 'x', 'filters' => ['make' => 1]])->assertOk()->assertJson(['saved' => true]);
        }

        $this->assertSame(1, Carevent::count());
        $this->assertSame(1, $this->user->savedSearches()->count());
        $this->assertContains('submit.once', app('router')->getRoutes()->getByName('user.garages')->gatherMiddleware());
        $this->assertContains('submit.once', app('router')->getRoutes()->getByName('user.store_vehiclesale')->gatherMiddleware());
    }

    public function test_admin_forms_are_covered(): void
    {
        $this->user->roles()->sync([1]);
        $this->actingAs($this->user->fresh());

        $this->post('/admin/carmake', ['make' => 'Subaru'])->assertRedirect();
        $this->post('/admin/carmake', ['make' => 'Subaru'])->assertRedirect();

        $this->assertSame(1, \App\Models\Carmake::where('make', 'Subaru')->count());
    }

    public function test_posting_pages_lock_their_button(): void
    {
        $this->get('/user/spareparts/create')->assertOk()->assertSee('form.dataset.submitting', false);
    }
}
