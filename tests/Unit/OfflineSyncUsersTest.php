<?php

namespace Tests\Unit;

use App\Http\Controllers\OfflineSyncController;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OfflineSyncUsersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'constants.is_offline' => true,
            'database.default' => 'offline_user_test',
            'database.connections.offline_user_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        $schema = DB::connection()->getSchemaBuilder();
        $schema->create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id');
            $table->string('first_name');
            $table->string('user_type')->default('user');
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->boolean('allow_login');
            $table->string('status');
            $table->boolean('selected_contacts')->default(false);
            $table->decimal('cmmsn_percent')->default(0);
            $table->decimal('max_sales_discount_percent')->nullable();
            $table->text('allowed_ips')->nullable();
            $table->text('bank_details')->nullable();
            $table->text('user_settings')->nullable();
            $table->text('locations')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        $schema->create('business_locations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id');
        });
        $schema->create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id');
            $table->string('name');
            $table->string('guard_name');
        });
        $schema->create('permissions', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name');
        });
        foreach (['model_has_roles' => 'role_id', 'model_has_permissions' => 'permission_id'] as $tableName => $key) {
            $schema->create($tableName, function (Blueprint $table) use ($key) {
                $table->unsignedInteger($key);
                $table->unsignedInteger('model_id');
                $table->string('model_type');
            });
        }
        $schema->create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
        });
        $schema->create('user_contact_access', function (Blueprint $table) {
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('contact_id');
        });

        $this->actingAs((new User())->newFromBuilder(['id' => 1, 'business_id' => 119]));
        session()->put('user.business_id', 119);
        $request = Request::create('/offline-sync/sync-users');
        $request->setLaravelSession(session()->driver());
        $this->app->instance('request', $request);
        Notification::fake();
    }

    public function test_download_creates_and_updates_roleless_staff_with_login_disabled(): void
    {
        $staff = $this->cloudUser(397, false);
        $responses = Http::fakeSequence()->push(['data' => [$staff], 'mobile_clients' => []]);
        $staff['first_name'] = 'Updated staff name';
        $responses->push(['data' => [$staff], 'mobile_clients' => []]);
        $controller = $this->syncController();

        $first = $controller->syncUsers();
        $this->assertTrue($first['success'], $first['msg']);
        $this->assertStringContainsString('1 added, 0 updated', $first['msg']);

        $second = $controller->syncUsers();
        $this->assertTrue($second['success'], $second['msg']);
        $this->assertStringContainsString('0 added, 1 updated', $second['msg']);

        $user = User::findOrFail(397);
        $this->assertSame('Updated staff name', $user->first_name);
        $this->assertSame('active', $user->status);
        $this->assertSame(0, (int) $user->allow_login);
        $this->assertNull($user->username);
        $this->assertNull($user->password);
        $this->assertTrue($user->roles->isEmpty());
    }

    public function test_download_preserves_missing_visibility_and_accepts_explicit_cloud_changes(): void
    {
        $staff = $this->cloudUser(397, false);
        $staff['user_settings'] = ['product_index_hide_brand' => 1, 'rpt_admin_pl_hide_total_purchase' => 1];
        $responses = Http::fakeSequence()->push(['data' => [$staff], 'mobile_clients' => []]);
        $staff['user_settings'] = ['default_location' => 4, 'product_index_hide_brand' => 0];
        $responses->push(['data' => [$staff], 'mobile_clients' => []]);
        $controller = $this->syncController();

        foreach ([1, 2] as $download) {
            $result = $controller->syncUsers();
            $this->assertTrue($result['success'], $result['msg']);
        }

        $settings = json_decode(User::findOrFail(397)->user_settings, true);
        $this->assertSame(1, $settings['rpt_admin_pl_hide_total_purchase']);
        $this->assertSame(0, $settings['product_index_hide_brand']);
        $this->assertSame(4, $settings['default_location']);
    }

    public function test_login_enabled_users_require_a_role_from_the_same_business(): void
    {
        DB::table('roles')->insert([
            ['id' => 2, 'business_id' => 2, 'name' => 'Cashier#2', 'guard_name' => 'web'],
            ['id' => 3, 'business_id' => 119, 'name' => 'Cashier#119', 'guard_name' => 'web'],
        ]);
        DB::table('users')->insert([
            'id' => 399, 'business_id' => 119, 'first_name' => 'Original name',
            'allow_login' => 1, 'status' => 'active',
        ]);
        DB::table('model_has_roles')->insert(['role_id' => 3, 'model_id' => 399, 'model_type' => User::class]);
        Http::fake(['*' => Http::response(['data' => [
            $this->cloudUser(397, true),
            $this->cloudUser(398, true, [['id' => 2]]),
            $this->cloudUser(399, true, [['id' => 3]]),
        ]])]);
        $result = $this->syncController()->syncUsers();

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('No security role is assigned to this user in the cloud', $result['msg']);
        $this->assertStringContainsString('security role is missing on the workstation', $result['msg']);
        $this->assertSame(1, User::count());
        $user = User::findOrFail(399);
        $this->assertSame('Staff member', $user->first_name);
        $this->assertSame(1, (int) $user->allow_login);
        $this->assertTrue($user->hasRole('Cashier#119'));
    }

    public function test_a_failed_staff_download_rolls_back_only_that_record(): void
    {
        $staffWithMissingLocation = $this->cloudUser(398, false);
        $staffWithMissingLocation['permitted_locations'] = [10];
        Http::fake(['*' => Http::response(['data' => [$staffWithMissingLocation, $this->cloudUser(397, false)]])]);

        $result = $this->syncController()->syncUsers();

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('1 added, 0 updated, 1 failed', $result['msg']);
        $this->assertNull(User::find(398));
        $this->assertNotNull(User::find(397));
    }

    private function syncController(): OfflineSyncController
    {
        $util = \Mockery::mock(ModuleUtil::class)->makePartial();
        $util->shouldReceive('getModuleData')->andReturn([]);
        $util->shouldReceive('activityLog')->andReturnNull();
        $util->shouldReceive('format_date')->andReturn('2026-11-27');

        return new OfflineSyncController($util);
    }

    private function cloudUser(int $id, bool $allowLogin, array $roles = []): array
    {
        return [
            'id' => $id,
            'business_id' => 119,
            'first_name' => 'Staff member',
            'user_type' => 'user',
            'allow_login' => (int) $allowLogin,
            'status' => 'active',
            'max_sales_discount_percent' => null,
            'roles' => $roles,
        ];
    }
}
