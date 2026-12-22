<?php

namespace Tests\Unit;

use App\Business;
use App\Http\Controllers\SellPosController;
use App\Support\SaleRounding;
use App\Utils\BusinessUtil;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleRoundingTest extends TestCase
{
    public function test_location_can_save_change_and_disable_rounding_without_changing_other_locations(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::unprepared("CREATE TABLE business_locations (id INTEGER PRIMARY KEY, business_id INTEGER,
            loc_settings TEXT, updated_at TEXT, created_at TEXT);
            INSERT INTO business_locations (id, business_id) VALUES (1, 100), (2, 100)");
        $business = new Business();
        $business->id = 100;
        $business->pos_settings = json_encode(['amount_rounding_method' => '-5']);
        $util = app(BusinessUtil::class);
        foreach (['nearest', 'up', 'down', ''] as $method) {
            $this->assertTrue($util->setLocationBusinessSettings(100, 2, ['pos_settings' => [
                'amount_rounding_method' => $method, 'amount_rounding_increment' => '0.25',
            ]]));
            $settings = json_decode($business->setLocationContext(2)->pos_settings, true);
            $rule = SaleRounding::fromSettings($util->normalizePosSettings($settings, 2));
            $this->assertSame($method, $rule->method);
            $this->assertSame('0.25', $rule->increment);
            $other = SaleRounding::fromSettings(json_decode($business->setLocationContext(1)->pos_settings, true));
            $this->assertSame('down', $other->method);
            $this->assertSame('5', $other->increment);
        }
    }

    public function test_signed_round_off_is_still_decimal_when_currency_uses_comma(): void
    {
        session(['currency' => ['thousand_separator' => '.', 'decimal_separator' => ',']]);
        $controller = app(SellPosController::class);
        $method = new \ReflectionMethod($controller, 'calculateExpectedInvoiceFinalTotal');
        $method->setAccessible(true);
        $this->assertEquals(12.0, $method->invoke($controller, ['round_off_amount' => '-0.13'], ['total_before_tax' => 12.13]));
    }

    public function test_settings_and_invoice_fields_retain_the_location_rule(): void
    {
        $this->assertContains('amount_rounding_method', Business::PER_LOCATION_POS_SETTINGS_KEYS);
        $this->assertContains('amount_rounding_increment', Business::PER_LOCATION_POS_SETTINGS_KEYS);
        $settings = ['pos_settings' => ['amount_rounding_method' => 'up', 'amount_rounding_increment' => '0.25']];
        $html = view('business.partials.sale_rounding', $settings)->render();
        $this->assertStringContainsString('value="up" selected="selected"', $html);
        $this->assertStringContainsString('value="0.25" selected="selected"', $html);
        $this->assertSame(2, substr_count($html, '<select '));
        $input = view('sell.partials.amount_rounding', $settings)->render();
        $this->assertStringContainsString('data-method="up"', $input);
        $this->assertStringContainsString('value="0.25"', $input);
    }

    public function test_increments_and_directions_for_receipts(): void
    {
        foreach ([5, 10, 25, 50, 100, 1000, 10000] as $cents) {
            foreach (['', 'nearest', 'up', 'down'] as $method) {
                $rule = SaleRounding::fromSettings([
                    'amount_rounding_method' => $method,
                    'amount_rounding_increment' => $cents / 100,
                ]);
                $this->assertEquals($cents / 100, $rule->round($cents / 100));
                $half = 2.5 * $cents / 100;
                $this->assertEquals($method === '' ? $half : ($method === 'down' ? 2 : 3) * $cents / 100, $rule->round($half));
                $below = 2.2 * $cents / 100;
                $this->assertEquals($method === '' ? $below : ($method === 'up' ? 3 : 2) * $cents / 100, $rule->round($below));
            }
        }
    }

    public function test_no_rounding_and_legacy_settings(): void
    {
        $this->assertSame('1.00', SaleRounding::fromSettings([])->increment);
        $this->assertSame(12.13, SaleRounding::fromSettings([])->round(12.13));
        foreach (['1' => 12, '0.05' => 12.15, '0.1' => 12.1, '0.5' => 12, '5' => 10, '-5' => 10] as $old => $expected) {
            $this->assertEquals($expected, SaleRounding::fromSettings(['amount_rounding_method' => $old])->round(12.13));
        }
        $this->assertEquals(10, SaleRounding::fromSettings(['amount_rounding_method' => '-5'])->round(14.99));
        $this->assertEquals(15, SaleRounding::fromSettings(['amount_rounding_method' => '5'])->round(14.99));
    }
}
