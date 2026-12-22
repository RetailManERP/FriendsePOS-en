<?php

namespace Tests\Feature;

use App\User;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Warehouse\Utils\WarehouseReports;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WarehouseReportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'warehouse_test', 'database.connections.warehouse_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $user = $this->createMock(User::class);
        $user->method('permitted_locations')->willReturn([6, 8]);
        $this->actingAs($user);

        DB::statement('CREATE TABLE business_locations (id INTEGER, business_id INTEGER, name TEXT, location_type TEXT, is_active INTEGER, deleted_at TEXT)');
        DB::statement("INSERT INTO business_locations VALUES
            (4,3,'Shop','location',1,NULL), (6,3,'Warehouse 1','warehouse',1,NULL),
            (7,3,'Restricted','warehouse',1,NULL), (8,9,'Other tenant','warehouse',1,NULL)");
        DB::statement('CREATE TABLE products (id INTEGER, business_id INTEGER, name TEXT, sku TEXT, unit_id INTEGER, deleted_at TEXT)');
        DB::statement("INSERT INTO products VALUES (1,3,'Cola','123',1,NULL)");
        DB::statement('CREATE TABLE variations (id INTEGER, product_id INTEGER, name TEXT, sub_sku TEXT, deleted_at TEXT)');
        DB::statement("INSERT INTO variations VALUES (2,1,'DUMMY','123',NULL)");
        DB::statement('CREATE TABLE variation_location_details (location_id INTEGER, product_id INTEGER, variation_id INTEGER,
            qty_available NUMERIC, held_quantity NUMERIC, deleted_at TEXT)');
        DB::statement("INSERT INTO variation_location_details VALUES
            (6,1,2,8,2,NULL), (6,1,2,90,0,'2026-01-01'), (4,1,2,100,0,NULL), (7,1,2,20,0,NULL)");
        DB::statement('CREATE TABLE transactions (id INTEGER, business_id INTEGER, location_id INTEGER, type TEXT,
            status TEXT, transaction_date TEXT, created_by INTEGER, ref_no TEXT, transfer_parent_id INTEGER, deleted_at TEXT)');
        DB::statement("INSERT INTO transactions VALUES
            (1,3,4,'wh_sell_transfer','final','2026-12-16',1,'WT1',NULL,NULL),
            (2,3,6,'wh_purchase_transfer','received','2026-12-16',1,'WT1',1,NULL),
            (3,3,6,'wh_sell_transfer','final','2026-12-17',1,'WT2',NULL,NULL),
            (4,3,6,'wh_stock_adjustment','received','2026-12-17',1,'WA1',NULL,NULL),
            (5,3,6,'wh_purchase_transfer','draft','2026-12-18',1,'WT3',NULL,NULL),
            (6,3,6,'wh_purchase_transfer','received','2026-12-18',1,'WT4',1,'2026-12-19')");
        DB::statement('CREATE TABLE purchase_lines (id INTEGER, transaction_id INTEGER, product_id INTEGER, variation_id INTEGER,
            quantity NUMERIC, quantity_sold NUMERIC, quantity_returned NUMERIC, quantity_adjusted NUMERIC,
            mfg_quantity_used NUMERIC, lot_number TEXT, exp_date TEXT, deleted_at TEXT)');
        foreach (['transaction_sell_lines', 'stock_adjustment_lines'] as $table) {
            DB::statement("CREATE TABLE $table (transaction_id INTEGER, product_id INTEGER, variation_id INTEGER,
                quantity NUMERIC, lot_no_line_id INTEGER, deleted_at TEXT)");
        }
        DB::statement('CREATE TABLE users (id INTEGER, first_name TEXT, last_name TEXT)');
        DB::statement('CREATE TABLE units (id INTEGER, short_name TEXT)');
    }

    public function test_stock_and_expiry_use_available_units_and_only_remaining_received_lots(): void
    {
        DB::statement("INSERT INTO purchase_lines VALUES
            (1,2,1,2,14,1,1,1,1,'remaining',?,NULL),
            (2,2,1,2,5,5,0,0,0,'empty',?,NULL),
            (3,5,1,2,4,0,0,0,0,'draft',?,NULL),
            (4,6,1,2,7,0,0,0,0,'removed',?,NULL)", [
            today()->addDays(10)->toDateString(), today()->toDateString(), today()->toDateString(), today()->toDateString(),
        ]);
        $reports = new WarehouseReports(3);
        $this->assertSame([6 => 'Warehouse 1'], $reports->warehouses->all());
        $summary = $reports->summary()->get()->sole();
        $this->assertEquals(1, $summary->total_products);
        $this->assertEquals(10, $summary->total_quantity);
        $this->assertEquals(2, $summary->total_reserved);
        $stock = $reports->stockDetails(false)->get()->sole();
        $this->assertEquals(10, $stock->quantity);
        $this->assertFalse(property_exists($stock, 'expiry_date'));
        $this->assertSame(today()->addDays(10)->toDateString(), $reports->stockDetails(true)->get()->sole()->expiry_date);
        $this->assertCount(0, $reports->expiring(9)->get());
        $lot = $reports->expiring(10)->get()->sole();
        $this->assertSame('remaining', $lot->lot_number);
        $this->assertEquals(10, $lot->quantity);
    }

    public function test_stock_lot_column_is_independent_of_expiry_and_preserves_balances(): void
    {
        DB::statement("INSERT INTO purchase_lines VALUES
            (1,2,1,2,5,0,0,0,0,'A',NULL,NULL),
            (2,2,1,2,2,0,0,0,0,'A',NULL,NULL),
            (3,2,1,2,3,0,0,0,0,'B','2027-06-01',NULL),
            (4,2,1,2,1,1,0,0,0,'empty','2027-01-01',NULL)");
        $reports = new WarehouseReports(3);
        foreach ([false, true] as $expiry) {
            foreach ([false, true] as $lots) {
                $row = $reports->stockDetails($expiry, $lots)->get()->sole();
                $this->assertEquals(10, $row->quantity);
                $this->assertEquals(2, $row->reserved_quantity);
                $this->assertSame($lots, property_exists($row, 'lot_number'));
                $this->assertSame($expiry, property_exists($row, 'expiry_date'));
                if ($lots) {
                    $this->assertEqualsCanonicalizing(['A', 'B'], explode(',', $row->lot_number));
                }
                if ($expiry) {
                    $this->assertSame('2027-06-01', $row->expiry_date);
                }
            }
        }
    }

    public function test_movements_use_the_local_transfer_leg_and_signed_adjustments(): void
    {
        DB::statement("INSERT INTO purchase_lines VALUES (1,2,1,2,12,0,0,0,0,'batch',NULL,NULL),
            (2,5,1,2,50,0,0,0,0,NULL,NULL,NULL), (3,6,1,2,9,0,0,0,0,NULL,NULL,NULL)");
        DB::statement('INSERT INTO transaction_sell_lines VALUES (1,1,2,12,NULL,NULL), (3,1,2,4,1,NULL)');
        DB::statement('INSERT INTO stock_adjustment_lines VALUES (4,1,2,-2,NULL,NULL), (4,1,2,1,NULL,NULL)');
        $reports = new WarehouseReports(3, '6');
        $rows = $reports->movementDetails(false)->get();
        $this->assertCount(4, $rows);
        $this->assertFalse(property_exists($rows->first(), 'lot_number'));
        $withLots = $reports->movementDetails(true)->get();
        $this->assertSame('batch', $withLots->firstWhere('type', 'transfer_in')->lot_number);
        $this->assertSame('batch', $withLots->firstWhere('type', 'transfer_out')->lot_number);
        $this->assertSame($rows->pluck('quantity', 'type')->all(), $withLots->pluck('quantity', 'type')->all());
        $this->assertEquals(['transfer_in' => 12, 'transfer_out' => -4, 'adjustment_add' => 2, 'adjustment_subtract' => -1],
            $rows->pluck('quantity', 'type')->all());
        $transfers = $reports->transfers()->get();
        $this->assertCount(2, $transfers);
        $this->assertSame('Warehouse 1', $transfers->firstWhere('reference_no', 'WT1')->destination_name);
    }

    public function test_a_restricted_warehouse_filter_is_rejected(): void
    {
        $this->expectException(HttpException::class);
        new WarehouseReports(3, 7);
    }

    public function test_explicit_assignment_registers_only_the_selected_warehouse_permission(): void
    {
        DB::statement('CREATE TABLE permissions (id INTEGER PRIMARY KEY, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT, guard_name TEXT)');
        DB::statement('CREATE TABLE role_has_permissions (permission_id INTEGER, role_id INTEGER)');
        $user = $this->getMockBuilder(User::class)
            ->onlyMethods(['save', 'permitted_locations', 'givePermissionTo'])->getMock();
        $user->business_id = 3;
        $user->method('permitted_locations')->willReturn([]);
        $user->expects($this->once())->method('givePermissionTo')->with(['location.6']);
        $request = Request::create('/', 'POST', ['location_permissions' => ['location.6']]);
        (new Util())->giveLocationPermissions($user, $request);
        $this->assertSame(['location.6'], DB::table('permissions')->where('guard_name', 'web')->pluck('name')->all());
    }
}
