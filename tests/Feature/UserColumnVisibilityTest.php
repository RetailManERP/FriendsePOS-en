<?php

namespace Tests\Feature;

use App\Http\Controllers\ManageUserController;
use App\Http\Controllers\UserController;
use App\Support\ColumnVisibility;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserColumnVisibilityTest extends TestCase
{
    private ModuleUtil $util;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'visibility_test', 'database.connections.visibility_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, business_id INTEGER, first_name TEXT,
            user_settings TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
        DB::table('users')->insert(['id' => 7, 'business_id' => 3, 'first_name' => 'Test',
            'user_settings' => json_encode(['ps_show_brand' => 1, 'rpt_admin_dcsval_loc_99_hide_sku' => 1])]);
        $this->actingAs(User::findOrFail(7));
        session()->put('user', ['id' => 7, 'business_id' => 3]);
        $this->util = \Mockery::mock(ModuleUtil::class)->makePartial();
        $this->util->shouldReceive('notAllowedInDemo', 'activityLog')->andReturnNull();
    }

    private function submit(array $fields): Request
    {
        $request = Request::create('/user/update', 'POST', $fields);
        $request->setLaravelSession(session()->driver());
        $this->app->instance('request', $request);

        return $request;
    }

    private function stored(): array
    {
        return json_decode(User::findOrFail(7)->user_settings, true);
    }

    public function test_admin_save_keeps_profile_visibility_while_clearing_admin_checkboxes(): void
    {
        $profile = new UserController($this->util);
        $settings = array_fill_keys(ColumnVisibility::INDEX_KEYS, 1);
        $settings['rpt_admin_pl_hide_total_purchase'] = 1;
        $settings['contact_ledger_hidden_columns'] = ['format_1' => ['date']];
        $profile->updateProfile($this->submit([
            'user_settings' => $settings, 'contact_ledger_visibility_present' => 1,
            'column_visibility_started' => 1, 'column_visibility_original' => '[]',
        ]));
        $saved = $this->stored();
        $this->assertSame(['date'], $saved['contact_ledger_hidden_columns']['format_1']);
        $this->assertSame(1, $saved['ps_show_brand']);
        $this->assertSame(1, $saved['rpt_admin_pl_hide_total_purchase']);
        $this->assertSame(1, $saved['pos_index_hide_total_amount']);

        $manager = \Mockery::mock(User::class)->makePartial();
        $manager->id = 8;
        $manager->business_id = 3;
        $manager->shouldReceive('can')->with('user.update')->andReturnTrue();
        $this->actingAs($manager);
        $admin = new ManageUserController($this->util, app(BusinessUtil::class));
        $admin->postUserSettings($this->submit(['user_settings' => ['default_location' => 4]]), 7);
        $after = $this->stored();
        $this->assertSame(4, $after['default_location']);
        $this->assertArrayNotHasKey('ps_show_brand', $after);
        $this->assertSame(ColumnVisibility::only($saved), ColumnVisibility::only($after));
        $admin->postUserSettings($this->submit([]), 7);
        $this->assertSame(ColumnVisibility::only($saved), $this->stored());
    }

    public function test_partial_saves_and_unchecking_only_affect_the_intended_columns(): void
    {
        $profile = new UserController($this->util);
        $profile->updateColumnVisibility($this->submit(['user_settings' => [
            'product_index_hide_brand' => 1, 'sale_index_hide_location' => 1, 'rpt_admin_pl_hide_total_purchase' => 1,
        ]]));
        $profile->updateProfile($this->submit(['first_name' => 'Updated']));
        $this->assertSame(1, $this->stored()['product_index_hide_brand']);
        $profile->updateProfile($this->submit([
            'column_visibility_started' => 1,
            'column_visibility_original' => json_encode(['product_index_hide_brand', 'rpt_admin_pl_hide_total_purchase']),
        ]));
        $saved = $this->stored();
        $this->assertSame(0, $saved['product_index_hide_brand']);
        $this->assertSame(0, $saved['rpt_admin_pl_hide_total_purchase']);
        $this->assertSame(1, $saved['sale_index_hide_location']);
        $this->assertSame(1, $saved['rpt_admin_dcsval_loc_99_hide_sku']);
    }

    public function test_incomplete_form_does_not_clear_settings(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ColumnVisibility::apply($this->stored(), $this->submit(['column_visibility_started' => 1]));
    }
}
