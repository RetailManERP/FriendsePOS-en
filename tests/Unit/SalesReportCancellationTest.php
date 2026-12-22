<?php

namespace Tests\Unit;

use App\Http\Controllers\HomeController;
use App\Http\Controllers\ReportController;
use App\User;
use App\Utils\TenantCache;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class SalesReportCancellationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $user = $this->createMock(User::class);
        $user->method('permitted_locations_for_reports')->willReturn('all');
        auth()->setUser($user);
        DB::unprepared("
            CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, location_id INTEGER,
                type TEXT, status TEXT, transaction_date TEXT, fbr_di_status TEXT, final_total REAL,
                return_parent_id INTEGER, deleted_at TEXT);
            INSERT INTO transactions VALUES
                (1,2,2,'purchase','received','2026-12-01',NULL,100,NULL,NULL),
                (2,2,2,'sell','final','2026-12-10',NULL,20,NULL,NULL),
                (3,2,2,'sell','final','2026-12-12','cancelled',40,NULL,NULL),
                (4,2,2,'sell','final','2026-12-13','submitted',60,NULL,NULL),
                (5,2,2,'sell_return','final','2026-12-14',NULL,10,5,NULL);
        ");
    }

    public function test_dashboard_charts_skip_cancelled_sales_and_preserve_bookings_and_production(): void
    {
        DB::unprepared("
            INSERT INTO transactions VALUES
                (6,2,2,'hms_booking','confirmed','2026-12-15',NULL,30,NULL,NULL),
                (7,2,2,'production_purchase','received','2026-12-15',NULL,50,NULL,NULL);
        ");
        $controller = app(HomeController::class);
        $sales = new ReflectionMethod($controller, 'dashboardSalesQuery');
        $sales->setAccessible(true);
        $this->assertEquals(110, $sales->invoke($controller, 2)->sum('final_total'));
        $this->assertEquals(160, $sales->invoke($controller, 2, true)->sum('final_total'));
    }

    public function test_dashboard_invalidation_covers_all_sales_filters_only_for_the_affected_business(): void
    {
        config(['cache.default' => 'array']);
        $totals = fn () => TenantCache::dashboardSalesKey('dashboard_totals', 2, 1, '2026-12-01', '2026-12-31', 2);
        $charts = fn () => TenantCache::dashboardSalesKey('dashboard_sales_charts', 2, 3);
        $other = TenantCache::dashboardSalesKey('dashboard_totals', 3, 4);
        $before = $totals();
        $chartBefore = $charts();
        TenantCache::invalidateDashboardSales(2);
        $afterCancel = $totals();
        $this->assertNotSame($before, $afterCancel);
        $this->assertNotSame($chartBefore, $charts());
        TenantCache::invalidateDashboardSales(2);
        $this->assertNotSame($afterCancel, $totals());
        $this->assertSame($other, TenantCache::dashboardSalesKey('dashboard_totals', 3, 4));
    }

    public function test_sales_analysis_and_product_reports_skip_cancelled_invoices_and_keep_returns(): void
    {
        $controller = app(ReportController::class);
        $analysis = new ReflectionMethod($controller, 'salesAnalysisQuery');
        $analysis->setAccessible(true);
        $this->assertEquals(80, $analysis->invoke($controller, 2)->sum('final_total'));

        $query = DB::table('transactions as t');
        $filter = new ReflectionMethod($controller, 'applyProductSellReportTransactionTypeFilter');
        $filter->setAccessible(true);
        $filter->invoke($controller, $query, 't', false);
        $this->assertSame([2, 4, 5], $query->orderBy('t.id')->pluck('t.id')->all());

        DB::table('transactions')->where('id', 3)->update(['fbr_di_status' => null]);
        $this->assertEquals(120, $analysis->invoke($controller, 2)->sum('final_total'));
    }

    public function test_profit_loss_ignores_cancelled_allocations_without_changing_physical_stock(): void
    {
        DB::unprepared("
            CREATE TABLE products (id INTEGER PRIMARY KEY, deleted_at TEXT);
            CREATE TABLE variations (id INTEGER PRIMARY KEY, sell_price_inc_tax REAL, deleted_at TEXT);
            CREATE TABLE purchase_lines (id INTEGER PRIMARY KEY, transaction_id INTEGER, product_id INTEGER,
                variation_id INTEGER, quantity REAL, quantity_sold REAL, quantity_returned REAL,
                quantity_adjusted REAL, mfg_quantity_used REAL, purchase_price_inc_tax REAL, deleted_at TEXT);
            CREATE TABLE transaction_sell_lines (id INTEGER PRIMARY KEY, transaction_id INTEGER, deleted_at TEXT);
            CREATE TABLE transaction_sell_lines_purchase_lines (sell_line_id INTEGER, purchase_line_id INTEGER,
                quantity REAL, qty_returned REAL, deleted_at TEXT);
            INSERT INTO products VALUES (1,NULL);
            INSERT INTO variations VALUES (1,20,NULL);
            INSERT INTO purchase_lines VALUES (1,1,1,1,10,6,0,0,0,10,NULL);
            INSERT INTO transaction_sell_lines VALUES (2,2,NULL),(3,3,NULL),(4,4,NULL);
            INSERT INTO transaction_sell_lines_purchase_lines VALUES (2,1,1,0,NULL),(3,1,2,0,NULL),(4,1,3,0,NULL);
        ");
        $util = app(TransactionUtil::class);
        foreach ([false, true] as $bySalePrice) {
            $price = $bySalePrice ? 20 : 10;
            $this->assertEquals(6 * $price, $util->getOpeningClosingStock(
                2, '2026-12-31', 2, false, $bySalePrice, ['exclude_canceled_sales' => true]
            ));
            $this->assertEquals(4 * $price, $util->getOpeningClosingStock(2, '2026-12-31', 2, false, $bySalePrice));
        }
    }
}
