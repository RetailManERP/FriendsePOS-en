<?php

namespace Tests\Feature;

use App\Business;
use App\HeldDiscount;
use App\Http\Controllers\HeldDiscountController;
use App\Http\Controllers\ReportController;
use App\User;
use App\Utils\BusinessUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HeldDiscountSettingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'held_test', 'database.connections.held_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE business_locations (id INTEGER PRIMARY KEY, business_id INTEGER,
            location_type TEXT, is_active INTEGER, loc_settings TEXT, updated_at TEXT)');
        DB::statement("INSERT INTO business_locations VALUES
            (1,3,'location',1,NULL,NULL), (2,3,'location',1,'{}',NULL),
            (3,3,'location',0,NULL,NULL), (4,3,'warehouse',1,NULL,NULL), (5,9,'location',1,NULL,NULL)");
        session(['user.business_id' => 3]);
        $this->signIn(['discount.access', 'discounts_report.view']);
    }

    private function signIn(array $permissions, $locations = 'all'): void
    {
        $user = $this->createPartialMock(User::class, ['can', 'permitted_locations']);
        $user->method('can')->willReturnCallback(fn ($ability) => in_array($ability, $permissions, true));
        $user->method('permitted_locations')->willReturn($locations);
        $this->actingAs($user);
    }

    private function setEnabled(int $location, bool $enabled): void
    {
        app(BusinessUtil::class)->setLocationBusinessSettings(3, $location, [
            'common_settings' => ['enable_held_discounts' => (int) $enabled],
        ]);
        $this->app->instance('request', Request::create('/held-discounts'));
    }

    public function test_disabled_by_default_blocks_management_and_report_even_with_permissions(): void
    {
        $controller = app(HeldDiscountController::class);
        $actions = [
            'index' => [$controller, 'index'],
            'create' => [$controller, 'create'],
            'store' => [$controller, 'store'],
            'edit' => fn ($request) => $controller->edit($request, 1),
            'update' => fn ($request) => $controller->update($request, 1),
            'toggle' => fn ($request) => $controller->toggle($request, 1),
            'destroy' => fn ($request) => $controller->destroy($request, 1),
            'report' => [app(ReportController::class), 'heldDiscountReport'],
        ];
        foreach ($actions as $name => $action) {
            try {
                $action(request());
                $this->fail("Disabled action allowed: {$name}");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_location_setting_round_trips_and_does_not_enable_other_locations(): void
    {
        $business = new Business();
        $business->id = 3;
        $this->setEnabled(1, true);
        $this->assertSame(1, $business->setLocationContext(1)->common_settings['enable_held_discounts']);
        $this->assertEmpty($business->setLocationContext(2)->common_settings['enable_held_discounts'] ?? null);
        $this->assertSame([1], HeldDiscount::accessibleLocationIds());
        $this->assertSame([1], HeldDiscount::accessibleLocationIds(forReport: true));

        $this->setEnabled(1, false);
        $this->assertSame(0, $business->setLocationContext(1)->common_settings['enable_held_discounts']);
        $this->assertSame([], HeldDiscount::accessibleLocationIds());
        $this->assertSame([], HeldDiscount::accessibleLocationIds(forReport: true));
    }

    public function test_enabled_locations_respect_separate_permissions_and_report_scope(): void
    {
        DB::table('business_locations')->where('id', '<>', 2)->update([
            'loc_settings' => json_encode(['business_settings' => ['common_settings' => ['enable_held_discounts' => 1]]]),
        ]);
        $this->signIn(['discount.access']);
        $this->assertSame([1], HeldDiscount::accessibleLocationIds());
        $this->assertSame([], HeldDiscount::accessibleLocationIds(forReport: true));

        $this->signIn(['discount.access', 'discounts_report.view'], [2]);
        $this->assertSame([], HeldDiscount::accessibleLocationIds());
        $this->assertSame([], HeldDiscount::accessibleLocationIds(forReport: true));

        $this->signIn(['discounts_report.view', 'discounts_report.view_all_locations'], [2]);
        $this->assertSame([], HeldDiscount::accessibleLocationIds());
        $this->assertSame([1], HeldDiscount::accessibleLocationIds(forReport: true));
    }
}
