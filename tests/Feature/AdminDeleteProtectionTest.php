<?php

namespace Tests\Feature;

use App\Models\Carmake;
use App\Models\Carmodel;
use App\Models\Category;
use App\Models\City;
use App\Models\County;
use App\Models\Listing;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SparePart;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDeleteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $permission = Permission::forceCreate(['title' => 'user-access']);
        Role::find(1)->permissions()->attach($permission->id);
        Role::find(2)->permissions()->attach($permission->id);
        $this->admin = $this->user(1);
        $this->actingAs($this->admin);
    }

    private function user(int $role = 3): User
    {
        $user = User::factory()->create();
        $user->roles()->sync([$role]);

        return $user;
    }

    /** @return array<string, \Illuminate\Database\Eloquent\Model> */
    private function items(string $suffix): array
    {
        $make = Carmake::forceCreate(['make' => "Make{$suffix}"]);
        $county = County::forceCreate(['county' => "County{$suffix}"]);

        return [
            'carmodel' => Carmodel::forceCreate(['model' => "Model{$suffix}", 'make_id' => $make->id]),
            'carmake' => $make,
            'city' => City::forceCreate(['city' => "City{$suffix}", 'county_id' => $county->id]),
            'county' => $county,
            'category' => Category::forceCreate(['id' => $suffix === 'Used' ? 50 : 51, 'category_name' => "Category{$suffix}"]),
            'user' => $this->user(),
        ];
    }

    public function test_nothing_in_use_can_be_deleted_and_no_listing_is_lost(): void
    {
        $items = $this->items('Used');
        $listing = Listing::create([
            'ads_status' => 'Approved', 'user_id' => $items['user']->id, 'city_id' => $items['city']->id, 'category_id' => $items['category']->id,
        ]);
        $vehicle = new Vehicle(['price' => '1', 'views' => 0]);
        $vehicle->listing_id = $listing->id;
        $vehicle->model_id = $items['carmodel']->id;
        $vehicle->save();

        foreach ($items as $route => $item) {
            $this->delete(route("admin.{$route}.destroy", $item->id))->assertRedirect(route("admin.{$route}.index"))->assertSessionHas('error');
            $this->get(route("admin.{$route}.index"))->assertOk()->assertSee('was not deleted');
            $this->assertNotNull($item->fresh(), $route);
        }

        $this->assertNotNull($vehicle->fresh());
        $this->assertNotNull($listing->fresh());
    }

    public function test_unused_items_can_be_deleted(): void
    {
        foreach ($this->items('Free') as $route => $item) {
            $this->delete(route("admin.{$route}.destroy", $item->id))->assertSessionHas('success');
            $this->assertNull($item->fresh(), $route);
        }
    }

    public function test_categories_the_site_needs_are_kept_even_when_empty(): void
    {
        $category = Category::forceCreate(['id' => 7, 'category_name' => 'Events']);

        $this->delete(route('admin.category.destroy', 7))->assertSessionHas('error');
        $this->assertNotNull($category->fresh());
    }

    public function test_user_rules(): void
    {
        $this->delete(route('admin.user.destroy', $this->admin->id))->assertSessionHas('error');
        $this->assertNotNull($this->admin->fresh());

        $seller = $this->user();
        SparePart::create(['category' => 'Brakes', 'make' => 'x', 'item_name' => 'x', 'item_description' => 'x', 'condition' => 'Used', 'location' => 'x', 'price' => 1, 'user_id' => $seller->id]);
        $this->delete(route('admin.user.destroy', $seller->id))->assertSessionHas('error');

        $this->actingAs($this->user(2))->delete(route('admin.user.destroy', $this->admin->id))->assertSessionHas('error');
        $this->assertNotNull($this->admin->fresh());
    }

    public function test_deleting_users_needs_the_user_permission(): void
    {
        DB::table('permission_role')->delete();
        $this->actingAs($this->user(2))->delete(route('admin.user.destroy', $this->user()->id))->assertForbidden();
    }
}
