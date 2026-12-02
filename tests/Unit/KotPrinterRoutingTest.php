<?php

namespace Tests\Unit;

use App\Http\Controllers\SellPosController;
use App\Product;
use App\Transaction;
use App\Utils\BusinessUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class KotPrinterRoutingTest extends TestCase
{
    public function testExistingPrinterRemainsPrimaryWhenAnotherPrinterIsAdded(): void
    {
        $product = new Product(['printer_id' => 4]);

        $this->assertSame([4], $product->kotPrinterIds());
        $product->assignKotPrinters([8, 4]);
        $this->assertSame(4, $product->printer_id);
        $this->assertSame([8], $product->additional_kot_printer_ids);
        $this->assertSame([4, 8], $product->kotPrinterIds());
        $this->assertArrayNotHasKey('additional_kot_printer_ids', $product->attributesToArray());

        $product->assignKotPrinters([8]);
        $this->assertSame(8, $product->printer_id);
        $this->assertNull($product->additional_kot_printer_ids);

        $product->assignKotPrinters([]);
        $this->assertNull($product->printer_id);
        $this->assertSame([], $product->kotPrinterIds());
    }

    public function testItemsAppearInEveryAssignedPrinterRouteOnce(): void
    {
        $controller = (new ReflectionClass(SellPosController::class))->newInstanceWithoutConstructor();
        $routes = new ReflectionMethod($controller, 'kotPrinterRoutes');
        $dual_printer_product = new Product(['type' => 'single', 'printer_id' => 4]);
        $dual_printer_product->assignKotPrinters([4, 8]);
        $products = collect([
            21 => $dual_printer_product,
            22 => new Product(['type' => 'single', 'printer_id' => 4]),
        ]);
        $order = [
            ['product_id' => 21, 'quantity' => 2],
            ['product_id' => 22, 'quantity' => 1],
            ['product_id' => 22, 'quantity' => 1],
        ];

        [$grouped] = $routes->invoke($controller, $order, $products, 1, false);
        $this->assertSame([
            4 => [21 => 21, 22 => 22],
            8 => [21 => 21],
        ], $grouped);

        $receipt_lines = [
            ['line_id' => 1, 'pid' => 21],
            ['line_id' => 2, 'pid' => 22],
            ['line_id' => 3, 'pid' => 23],
            ['line_id' => 4, 'pid' => 24, 'parent_sell_line_id' => 1],
        ];
        $filter_lines = new ReflectionMethod($controller, 'kotReceiptLines');
        $this->assertSame([$receipt_lines[0], $receipt_lines[1], $receipt_lines[3]], $filter_lines->invoke($controller, $receipt_lines, $grouped[4], []));
        $this->assertSame([$receipt_lines[0], $receipt_lines[3]], $filter_lines->invoke($controller, $receipt_lines, $grouped[8], []));

        [, $individual] = $routes->invoke($controller, [$order[0]], $products, 1, true);
        $this->assertSame([
            ['printer_id' => 4, 'line_keys' => [21 => 21], 'quantity' => 2],
            ['printer_id' => 8, 'line_keys' => [21 => 21], 'quantity' => 2],
        ], $individual);
    }

    public function testSharedPathAddsOneCombinedTicketAfterStationTickets(): void
    {
        $controller = (new ReflectionClass(SellPosController::class))->newInstanceWithoutConstructor();
        $group_jobs = new ReflectionMethod($controller, 'groupHardwareKotJobs');
        $printers = collect([
            1 => (object) ['name' => 'Meat Shop', 'path' => 'CHINESE'],
            2 => (object) ['name' => 'Live Kitchen', 'path' => ' Chinese '],
            3 => (object) ['name' => 'CHINESE', 'path' => 'CHINESE'],
            4 => (object) ['name' => 'Bar', 'path' => ''],
        ]);

        $jobs = $group_jobs->invoke($controller, [
            1 => [21 => 21],
            2 => [21 => 21, 22 => 22],
            3 => [23 => 23],
            4 => [24 => 24],
        ], $printers);

        $this->assertSame(['Meat Shop', 'Live Kitchen', 'CHINESE', 'Bar', 'CHINESE'], array_column($jobs, 'name'));
        $this->assertSame(['Meat Shop', 'Live Kitchen', 'CHINESE', 'Bar', __('lang_v1.group_kot_ticket')], array_column($jobs, 'heading'));
        $this->assertSame([[21], [21, 22], [23], [24], [21, 22, 23]], array_map(fn ($job) => array_values($job['products']), $jobs));
    }

    public function testEachPrinterFiltersTheCompleteCachedOrder(): void
    {
        config([
            'database.default' => 'kot_receipt_test',
            'database.connections.kot_receipt_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::statement('CREATE TABLE business_locations (id INTEGER PRIMARY KEY, invoice_layout_id INTEGER)');
        DB::table('business_locations')->insert(['id' => 1, 'invoice_layout_id' => 2]);

        $lines = [
            ['line_id' => 1, 'pid' => 21],
            ['line_id' => 2, 'pid' => 22],
            ['line_id' => 3, 'pid' => 23],
        ];
        $cached_receipt = (object) ['invoice_no' => 'DRAFT-1', 'lines' => $lines];
        $this->mock(TransactionUtil::class, function ($mock) use ($cached_receipt) {
            $mock->shouldReceive('getReceiptDetails')->times(3)->andReturn($cached_receipt);
        });
        $this->mock(BusinessUtil::class, function ($mock) {
            $mock->shouldReceive('getDetails')->andReturn((object) [
                'currency_symbol' => '$', 'thousand_separator' => ',', 'decimal_separator' => '.',
            ]);
            $mock->shouldReceive('normalizePosSettings')->andReturn(['prompt_token_label' => 'Token']);
            $mock->shouldReceive('invoiceLayout')->andReturn((object) ['id' => 2]);
            $mock->shouldReceive('printerConfig')->andReturn([]);
        });

        $controller = $this->app->make(SellPosController::class);
        $render = new ReflectionMethod($controller, 'receiptContent');
        $transaction = new Transaction();
        $transaction->id = 1;
        $tickets = [];
        foreach ([4 => [21 => 21], 8 => [21 => 21, 22 => 22], 9 => [23 => 23]] as $printer_id => $line_keys) {
            $tickets[] = $render->invoke($controller, 1, 1, $transaction, 'printer', false, false, 2, false, [
                'enabled' => true,
                'seperate_kot' => false,
                'kot_type' => 'Table Order',
                'kot_printer_id' => $printer_id,
                'line_keys' => $line_keys,
            ])['data'];
        }

        $this->assertSame([[21], [21, 22], [23]], array_map(fn ($ticket) => array_column($ticket->lines, 'pid'), $tickets));
        $this->assertSame($lines, $cached_receipt->lines);
    }
}
