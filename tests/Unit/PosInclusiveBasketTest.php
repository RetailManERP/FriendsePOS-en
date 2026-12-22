<?php

namespace Tests\Unit;

use App\Http\Controllers\SellPosController;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosInclusiveBasketTest extends TestCase
{
    public function test_inclusive_basket_preserves_an_explicitly_exclusive_line(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE products (id INTEGER PRIMARY KEY, business_id INTEGER, tax_type TEXT, deleted_at TEXT)');
        DB::statement("INSERT INTO products VALUES (1,3,'none',NULL), (2,3,'exclusive',NULL)");
        session(['user.business_id' => 3, 'business.currency_precision' => 2,
            'currency' => ['thousand_separator' => ',', 'decimal_separator' => '.']]);
        request()->setLaravelSession(session()->driver());
        $input = ['is_inclusive' => 1, 'products' => [
            ['product_id' => 1, 'quantity' => 1, 'unit_price' => '1.89', 'item_tax' => '0.315', 'unit_price_inc_tax' => '1.89'],
            ['product_id' => 2, 'quantity' => 1, 'unit_price' => '10', 'item_tax' => '2', 'unit_price_inc_tax' => '12'],
        ]];

        $normalize = new \ReflectionMethod(SellPosController::class, 'setSubmittedTaxInclusiveFlag');
        $normalize->invokeArgs(app(SellPosController::class), [&$input]);
        $this->assertEquals(12, $input['products'][1]['unit_price_inc_tax']);
        $total = app(ProductUtil::class)->calculateInvoiceTotal($input['products'], null);
        $this->assertEqualsWithDelta(13.89, $total['final_total'], 0.00001);
    }
}
