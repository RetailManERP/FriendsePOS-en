<?php

namespace Tests\Unit;

use App\Exceptions\StockReindexCancelled;
use App\Http\Controllers\ProductController;
use App\Jobs\ProcessStockReindex;
use App\Notifications\ReindexProgressNotification;
use App\User;
use App\Utils\ProductUtil;
use App\Utils\TenantCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockReindexCancellationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.reindex_store' => 'array']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE notifications (id TEXT PRIMARY KEY, type TEXT, notifiable_type TEXT,
            notifiable_id INTEGER, data TEXT, created_at TEXT, updated_at TEXT, read_at TEXT)');
        $user = new class extends User {
            public function can($abilities, $arguments = []) { return $abilities === 'product.view'; }
            public function getMorphClass() { return User::class; }
        };
        $user->id = 1;
        $this->actingAs($user);
    }

    private function notification(string $status, int $business = 1, int $owner = 1): string
    {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id, 'type' => ReindexProgressNotification::class,
            'notifiable_type' => User::class, 'notifiable_id' => $owner,
            'data' => json_encode(['business_id' => $business, 'status' => $status]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }

    private function cancel(?string $id): array
    {
        $request = Request::create('/products/reindex-stock-cancel', 'POST', ['notification_id' => $id]);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->setLaravelSession(app('session')->driver());
        $request->session()->put('user.business_id', 1);
        app()->instance('request', $request);
        return app(ProductController::class)->cancelReindexQuantities();
    }

    private function status(string $id): string
    {
        return json_decode(DB::table('notifications')->where('id', $id)->value('data'), true)['status'];
    }

    public function test_delayed_delivery_cannot_restart_a_cancelled_job_or_cancel_its_neighbour(): void
    {
        $pending = $this->notification('pending');
        $running = $this->notification('processing');
        $this->assertSame(0, $this->cancel(null)['success']);
        $this->assertSame('cancelled', $this->cancel($pending)['status']);
        TenantCache::sharedStore()->flush();
        (new ProcessStockReindex(null, 1, 'all', 1, $pending))->handle(new ProductUtil);
        $this->assertSame('cancelled', $this->status($pending));
        $this->assertSame('processing', $this->status($running));
        $this->assertFalse(TenantCache::sharedStore()->has(TenantCache::key('stock_reindex_cancel', 1, $running)));
    }

    public function test_running_cancel_is_scoped_and_survives_worker_retry(): void
    {
        $id = $this->notification('processing');
        $pending = $this->notification('pending');
        $this->assertSame('cancelling', $this->cancel($id)['status']);
        $this->assertTrue(TenantCache::sharedStore()->get(TenantCache::key('stock_reindex_cancel', 1, $id)));
        TenantCache::sharedStore()->flush();
        (new ProcessStockReindex(null, 1, 'all', 1, $id))->handle(new ProductUtil);
        $this->assertSame('cancelled', $this->status($id));
        $this->assertSame('pending', $this->status($pending));
    }

    public function test_rejects_other_owners_businesses_and_terminal_requests(): void
    {
        foreach ([$this->notification('pending', 2), $this->notification('processing', 1, 2),
            $this->notification('completed')] as $id) {
            $before = $this->status($id);
            $this->assertSame(0, $this->cancel($id)['success']);
            $this->assertSame($before, $this->status($id));
        }
    }

    private function stockFixture(): ProductUtil
    {
        foreach ([
            'business' => 'id INTEGER PRIMARY KEY, accounting_method TEXT, enable_product_expiry INTEGER',
            'business_locations' => 'id INTEGER PRIMARY KEY, business_id INTEGER',
            'products' => 'id INTEGER PRIMARY KEY, business_id INTEGER, name TEXT, enable_stock INTEGER, deleted_at TEXT',
            'variations' => 'id INTEGER PRIMARY KEY, product_id INTEGER, product_variation_id INTEGER, sub_sku TEXT, default_purchase_price REAL, dpp_inc_tax REAL, deleted_at TEXT',
            'variation_location_details' => 'id INTEGER PRIMARY KEY, variation_id INTEGER, product_id INTEGER, product_variation_id INTEGER, location_id INTEGER, qty_available REAL, deleted_at TEXT, created_at TEXT, updated_at TEXT',
            'transactions' => 'id INTEGER PRIMARY KEY, business_id INTEGER, location_id INTEGER, type TEXT, transaction_date TEXT, status TEXT, adjustment_type TEXT, return_parent_id INTEGER, deleted_at TEXT, fbr_di_status TEXT',
            'transaction_sell_lines' => 'id INTEGER PRIMARY KEY, transaction_id INTEGER, product_id INTEGER, variation_id INTEGER, quantity REAL, deleted_at TEXT, quantity_returned REAL DEFAULT 0',
            'purchase_lines' => 'id INTEGER PRIMARY KEY, transaction_id INTEGER, product_id INTEGER, variation_id INTEGER, quantity REAL, quantity_sold REAL, quantity_adjusted REAL, quantity_returned REAL, mfg_quantity_used REAL, deleted_at TEXT, updated_at TEXT',
            'stock_adjustment_lines' => 'id INTEGER PRIMARY KEY, transaction_id INTEGER, variation_id INTEGER, deleted_at TEXT, quantity REAL',
            'transaction_sell_lines_purchase_lines' => 'id INTEGER PRIMARY KEY, sell_line_id INTEGER, purchase_line_id INTEGER, stock_adjustment_line_id INTEGER, quantity REAL, created_at TEXT, updated_at TEXT, deleted_at TEXT',
        ] as $table => $columns) {
            DB::statement("CREATE TABLE $table ($columns)");
        }
        DB::statement("INSERT INTO business VALUES (1, 'fifo', 0)");
        DB::statement('INSERT INTO business_locations VALUES (1, 1)');
        DB::statement("INSERT INTO products VALUES (1, 1, 'Stock', 1, NULL)");
        DB::statement('INSERT INTO variations (id, product_id) VALUES (1, 1)');
        DB::statement("INSERT INTO transactions (id,business_id,location_id,type,transaction_date,status) VALUES
            (1,1,1,'purchase','2026-01-01','received'), (2,1,1,'purchase','2026-01-02','received'),
            (3,1,1,'sell','2026-01-03','final'), (4,1,1,'sell','2026-01-04','final')");
        DB::statement('INSERT INTO purchase_lines VALUES (1,1,1,1,3,1,0,0,0,NULL,NULL), (2,2,1,1,4,0,0,0,0,NULL,NULL)');
        DB::statement('INSERT INTO transaction_sell_lines (id,transaction_id,product_id,variation_id,quantity) VALUES (3,3,1,1,4), (4,4,1,1,2)');
        DB::statement('INSERT INTO transaction_sell_lines_purchase_lines (id,sell_line_id,purchase_line_id,quantity) VALUES (1,3,1,1)');
        \Illuminate\Support\Facades\Event::fake([\App\Events\CosCreatedOrModified::class, \App\Events\PurchaseCreatedOrModified::class]);
        return new class extends ProductUtil {
            public function getVariationStockHistoryFast($business_id, $variation_id, $location_id)
            {
                return [];
            }
        };
    }

    public function test_cancelled_sale_is_removed_from_allocations_and_stock_until_restored(): void
    {
        $this->stockFixture();
        $util = new ProductUtil;
        $loc = (object) ['id' => 1];
        DB::statement("INSERT INTO transactions (id,business_id,location_id,type,transaction_date,status)
            VALUES (5,1,1,'sell','2026-01-05','final')");
        DB::statement('INSERT INTO transaction_sell_lines (id,transaction_id,product_id,variation_id,quantity) VALUES (5,5,1,1,1)');
        DB::table('transactions')->where('id', 3)->update(['fbr_di_status' => 'cancelled']);
        DB::table('transaction_sell_lines')->where('id', 3)->update(['quantity_returned' => 1]);
        DB::statement("INSERT INTO transactions (id,business_id,location_id,type,transaction_date,status,return_parent_id)
            VALUES (6,1,1,'sell_return','2026-01-06','final',3)");

        $this->assertSame([1], $util->getMismatchVariations(1, $loc));
        $this->assertEquals(4, $util->getVariationStockHistoryFast(1, 1, 1)[0]['stock']);
        foreach ([1, 2] as $pass) {
            $this->assertTrue($util->reindexVariationQuantityDetails(1, 1, 1));
            $this->assertEquals(4, DB::table('variation_location_details')->value('qty_available'));
            $this->assertEquals(3, DB::table('purchase_lines')->sum('quantity_sold'));
            $this->assertFalse(DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', 3)->exists());
            $this->assertSame([], $util->getMismatchVariations(1, $loc));
        }

        DB::table('transactions')->where('id', 3)->update(['fbr_di_status' => null]);
        $this->assertSame([1], $util->getMismatchVariations(1, $loc));
        $this->assertEquals(1, $util->getVariationStockHistoryFast(1, 1, 1)[0]['stock']);
    }

    public function test_standalone_return_counts_once_when_checking_cancelled_sale_allocations(): void
    {
        $this->stockFixture();
        $util = new ProductUtil;
        $loc = (object) ['id' => 1];
        DB::table('transactions')->where('id', 3)->update(['fbr_di_status' => 'cancelled']);
        DB::statement("INSERT INTO transactions (id,business_id,location_id,type,transaction_date,status,return_parent_id)
            VALUES (5,1,1,'sell_return','2026-01-05','final',5)");
        DB::statement('INSERT INTO transaction_sell_lines (id,transaction_id,product_id,variation_id,quantity,quantity_returned)
            VALUES (5,5,1,1,0,1)');
        DB::statement('INSERT INTO purchase_lines VALUES (5,5,1,1,1,0,0,0,0,NULL,NULL)');
        DB::statement('INSERT INTO variation_location_details (variation_id,location_id,qty_available) VALUES (1,1,6)');

        // The displayed stock is correct, but the cancelled allocation still needs rebuilding.
        DB::table('purchase_lines')->where('id', 2)->update(['quantity_sold' => 2]);
        $this->assertEquals(6, $util->getVariationStockHistoryFast(1, 1, 1)[0]['stock']);
        $this->assertSame([1], $util->getMismatchVariations(1, $loc));
        DB::table('purchase_lines')->where('id', 1)->update(['quantity_sold' => 0]);
        $this->assertSame([], $util->getMismatchVariations(1, $loc));
    }

    public function test_mid_item_cancellation_or_exception_rolls_back_changes(): void
    {
        $util = $this->stockFixture();
        foreach ([true, false] as $cancel) {
            try {
                $util->reindexVariationQuantityDetails(1, 1, 1, function () use ($cancel) {
                    // Fail after replacements are written, before committing them.
                    if (DB::table('transaction_sell_lines_purchase_lines')->count() < 3) {
                        return false;
                    }
                    if ($cancel) {
                        return true;
                    }
                    throw new \LogicException('Simulated failure');
                });
                $this->fail('Expected rollback');
            } catch (StockReindexCancelled | \LogicException $e) {
                $this->assertSame($cancel, $e instanceof StockReindexCancelled);
            }
            $this->assertSame(1, DB::table('transaction_sell_lines_purchase_lines')->count());
            $this->assertEquals(1, DB::table('purchase_lines')->sum('quantity_sold'));
        }
    }

    public function test_rebuild_splits_fifo_costs_and_second_pass_has_no_duplicates(): void
    {
        $util = $this->stockFixture();
        for ($pass = 0; $pass < 2; $pass++) {
            $this->assertTrue($util->reindexVariationQuantityDetails(1, 1, 1));
            $rows = DB::table('transaction_sell_lines_purchase_lines')->orderBy('id')->get();
            $this->assertEquals([3, 3, 4], $rows->pluck('sell_line_id')->all());
            $this->assertEquals([1, 2, 2], $rows->pluck('purchase_line_id')->all());
            $this->assertEquals([3, 1, 2], $rows->pluck('quantity')->all());
            $this->assertEquals([3, 3], DB::table('purchase_lines')->orderBy('id')->pluck('quantity_sold')->all());
        }
    }
}
