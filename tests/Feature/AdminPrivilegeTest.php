<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPrivilegeTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        foreach (['user-access', 'user-create', 'user-edit'] as $title) {
            $permission = Permission::forceCreate(['title' => $title]);
            Role::find(1)->permissions()->attach($permission->id);
            Role::find(2)->permissions()->attach($permission->id);
        }
        $this->superadmin = $this->user(1);
        $this->admin = $this->user(2);
    }

    private function user(int $role): User
    {
        $user = User::factory()->create();
        $user->roles()->sync([$role]);

        return $user;
    }

    private function newUser(mixed $role): array
    {
        return [
            'name' => 'New', 'email' => 'new@example.com', 'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1', 'phone_number' => '0712345678', 'role' => $role,
        ];
    }

    public function test_admin_cannot_make_anyone_a_superadmin(): void
    {
        $this->actingAs($this->admin);

        // The last shape is how a list of roles with extra columns would look to sync().
        foreach ([['1'], ['2', '1'], '1', [1 => ['x' => 'y']]] as $role) {
            $this->put(route('admin.user.update', $this->admin->id), ['name' => 'Me', 'role' => $role])->assertSessionHasErrors();
            $this->post(route('admin.user.store'), $this->newUser($role))->assertSessionHasErrors();
        }

        $this->assertFalse($this->admin->fresh()->is_superadmin);
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->get(route('admin.user.create'))->assertOk()->assertDontSee('>superadmin<', false)->assertSee('>user<', false);
        $this->get(route('admin.user.edit', $this->admin->id))->assertOk()->assertDontSee('>superadmin<', false);
    }

    public function test_admin_cannot_edit_a_superadmin(): void
    {
        $this->actingAs($this->admin)->get(route('admin.user.edit', $this->superadmin->id))->assertForbidden();
        $this->put(route('admin.user.update', $this->superadmin->id), ['name' => 'x', 'role' => ['3']])->assertForbidden();
        $this->assertTrue($this->superadmin->fresh()->is_superadmin);
    }

    public function test_admin_can_still_manage_normal_users(): void
    {
        $this->actingAs($this->admin)->post(route('admin.user.store'), $this->newUser('3'))->assertSessionHasNoErrors();
        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertSame([3], $user->roles->pluck('id')->all());

        $this->put(route('admin.user.update', $user->id), ['name' => 'Renamed', 'role' => ['3', '4']])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $user->fresh()->name);
        $this->assertEqualsCanonicalizing([3, 4], $user->fresh()->roles->pluck('id')->all());
    }

    public function test_superadmin_can_promote_others_but_not_demote_themselves(): void
    {
        $this->actingAs($this->superadmin)->put(route('admin.user.update', $this->admin->id), ['name' => 'x', 'role' => ['1']])->assertSessionHasNoErrors();
        $this->assertTrue($this->admin->fresh()->is_superadmin);

        $this->put(route('admin.user.update', $this->superadmin->id), ['name' => 'x', 'role' => ['3']])->assertSessionHasErrors('role');
        $this->assertTrue($this->superadmin->fresh()->is_superadmin);
    }

    public function test_only_superadmins_can_change_roles_and_permissions(): void
    {
        $permission = Permission::firstOrFail();
        $roleData = ['title' => 'helper', 'permissions' => [$permission->id]];

        $this->actingAs($this->admin);
        $this->get(route('admin.role.index'))->assertOk()->assertDontSee('Create Role');
        $this->get(route('admin.permission.index'))->assertOk()->assertDontSee('Create Permission');
        $this->post(route('admin.role.store'), $roleData)->assertForbidden();
        $this->get(route('admin.role.edit', 2))->assertForbidden();
        $this->put(route('admin.role.update', 2), $roleData)->assertForbidden();
        $this->delete(route('admin.role.destroy', 1))->assertForbidden();
        $this->post(route('admin.permission.store'), ['title' => 'anything'])->assertForbidden();
        $this->put(route('admin.permission.update', $permission->id), ['title' => 'anything'])->assertForbidden();
        $this->delete(route('admin.permission.destroy', $permission->id))->assertForbidden();
        $this->assertNotNull(Role::find(1));
        $this->assertNotNull($permission->fresh());

        $this->actingAs($this->superadmin)->get(route('admin.role.index'))->assertSee('Create Role');
        $this->get(route('admin.role.edit', 2))->assertOk();
        $this->post(route('admin.role.store'), $roleData)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roles', ['title' => 'helper']);
    }

    public function test_superadmin_needs_no_permission_rows(): void
    {
        DB::table('permission_role')->delete();
        DB::table('permissions')->delete();

        $this->actingAs($this->superadmin);
        foreach (['admin.dashboard', 'admin.user.index', 'admin.user.create'] as $page) {
            $this->get(route($page))->assertOk();
        }

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_saving_users_needs_the_permission(): void
    {
        DB::table('permission_role')->delete();
        $this->actingAs($this->admin)->post(route('admin.user.store'), $this->newUser('3'))->assertForbidden();
        $this->put(route('admin.user.update', $this->admin->id), ['name' => 'x', 'role' => ['2']])->assertForbidden();
    }
}
