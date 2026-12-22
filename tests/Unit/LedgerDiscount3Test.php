<?php

namespace Tests\Unit;

use App\Http\Controllers\LedgerDiscountController;
use App\LedgerDiscountLine;
use App\LedgerDiscountSaleLine;
use App\Services\LedgerDiscountSales;
use App\Services\LedgerDiscountAllocator;
use App\Services\LedgerDiscountMaintenance;
use App\Services\LedgerDiscountPurchases;
use App\Services\LedgerDiscountReindex;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ProductUtil;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LedgerDiscount3Test extends TestCase
{
    private LedgerDiscountController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Event::fake();
        DB::unprepared("
            CREATE TABLE contacts (id INTEGER PRIMARY KEY, business_id INTEGER, type TEXT, deleted_at TEXT);
            CREATE TABLE business_locations (id INTEGER PRIMARY KEY, business_id INTEGER, is_active INTEGER);
            CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, contact_id INTEGER,
                location_id INTEGER, type TEXT, status TEXT, ref_no TEXT, sub_type TEXT, transaction_date TEXT,
                discount_amount REAL, discount_type TEXT, discount2_amount REAL, total_before_tax REAL,
                final_total REAL, additional_notes TEXT, created_by INTEGER, pay_term_number INTEGER,
                pay_term_type TEXT, payment_status TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT);
            CREATE TABLE purchase_lines (id INTEGER PRIMARY KEY, transaction_id INTEGER,
                purchase_price REAL, quantity REAL, deleted_at TEXT);
            CREATE TABLE ledger_discount_lines (id INTEGER PRIMARY KEY, ledger_discount_id INTEGER,
                purchase_line_id INTEGER, purchase_transaction_id INTEGER, amount REAL,
                created_at TEXT, updated_at TEXT, deleted_at TEXT);
            CREATE TABLE transaction_payments (id INTEGER PRIMARY KEY, transaction_id INTEGER, amount REAL, deleted_at TEXT);
            CREATE TABLE accounting_accounts_transactions (transaction_id INTEGER, updated_at TEXT, deleted_at TEXT);
            CREATE TABLE transaction_sell_lines (id INTEGER PRIMARY KEY, transaction_id INTEGER);
            CREATE TABLE transaction_sell_lines_purchase_lines (purchase_line_id INTEGER, sell_line_id INTEGER, deleted_at TEXT);
            INSERT INTO contacts VALUES (3, 1, 'supplier', NULL);
            INSERT INTO business_locations VALUES (2, 1, 1);
            INSERT INTO transactions (id,business_id,location_id,contact_id,type,status) VALUES
                (1,1,2,3,'purchase','received'), (2,1,2,4,'purchase','received'),
                (3,1,2,3,'purchase','pending'), (4,1,5,3,'purchase','received'),
                (5,6,2,3,'purchase','received');
            INSERT INTO purchase_lines VALUES (1,1,100,10,NULL),(2,1,200,4,'2026-01-01'),
                (3,2,100,1,NULL),(4,3,100,1,NULL),(5,4,100,1,NULL),(6,5,100,1,NULL);
            ALTER TABLE purchase_lines ADD COLUMN variation_id INTEGER;
            UPDATE purchase_lines SET variation_id = id;
        ");
        $user = $this->createPartialMock(User::class, ['permitted_locations']);
        $user->id = 7;
        $user->method('permitted_locations')->willReturn([2]);
        auth()->setUser($user);
        request()->setLaravelSession(session()->driver());
        session()->put('user.business_id', 1);
        request()->merge(['location_id' => 2, 'contact_id' => 3, 'purchase_ids' => [1],
            'discount_amount' => '10', 'amount' => '100.00']);
        $util = $this->createMock(Util::class);
        $util->method('is_admin')->willReturn(true);
        $util->method('generateReferenceNumber')->willReturn('LD3');
        $business = $this->createMock(BusinessUtil::class);
        $business->method('getDetails')->willReturn((object) ['common_settings' => [
            'enable_ledger_discount3' => 1, 'ld3_calculate_discount_on_new_cost' => 1,
        ]]);
        $this->controller = new LedgerDiscountController($util, $business, app(ProductUtil::class));
    }

    private function customerSales(): void
    {
        DB::unprepared("
            INSERT INTO contacts VALUES (8, 1, 'customer', NULL);
            ALTER TABLE transactions ADD COLUMN invoice_no TEXT;
            ALTER TABLE transactions ADD COLUMN is_suspend INTEGER DEFAULT 0;
            INSERT INTO transactions (id,business_id,location_id,contact_id,type,status,invoice_no) VALUES
                (10,1,2,8,'sell','final','SI-10'), (11,1,2,8,'sell','draft','D-11'),
                (12,1,2,3,'sell','final','SI-12'), (13,1,2,8,'sell','final','SI-13'),
                (14,1,5,8,'sell','final','SI-14'), (15,2,2,8,'sell','final','SI-15');
            UPDATE transactions SET is_suspend = 1 WHERE id = 13;
            ALTER TABLE transaction_sell_lines ADD COLUMN quantity REAL;
            ALTER TABLE transaction_sell_lines ADD COLUMN quantity_returned REAL;
            ALTER TABLE transaction_sell_lines ADD COLUMN foc_quantity REAL;
            ALTER TABLE transaction_sell_lines ADD COLUMN item_tax REAL;
            ALTER TABLE transaction_sell_lines ADD COLUMN unit_price_inc_tax REAL;
            ALTER TABLE transaction_sell_lines ADD COLUMN children_type TEXT;
            ALTER TABLE transaction_sell_lines ADD COLUMN deleted_at TEXT;
            INSERT INTO transaction_sell_lines VALUES
                (1,10,5,1,1,18,118,'',NULL), (2,10,2,0,0,0,50,'',NULL),
                (3,10,1,0,0,0,100,'combo',NULL), (4,10,1,0,0,0,100,'','2026-01-01'),
                (5,10,1,1,0,0,100,'',NULL);
            INSERT INTO transaction_sell_lines (id,transaction_id,quantity,unit_price_inc_tax)
                SELECT id,id,1,100 FROM transactions WHERE id > 10;
            ALTER TABLE transaction_sell_lines_purchase_lines ADD COLUMN id INTEGER;
            INSERT INTO transaction_sell_lines_purchase_lines VALUES (1,1,NULL,2),(2,1,NULL,3),(3,1,'2026-01-01',1);
        ");
        (require database_path('migrations/2026_12_22_110000_create_ledger_discount_sale_lines_table.php'))->up();
        request()->merge(['contact_id' => 8, 'sub_type' => 'sell_discount', 'purchase_ids' => [10], 'amount' => 40]);
    }

    public function test_customer_credit_reduces_margin_once_across_split_mappings_and_unmapped_lines(): void
    {
        $this->customerSales();
        $picker = LedgerDiscountSales::totals(1, 2, 8, true)->get();
        $this->assertCount(1, $picker);
        $this->assertSame('SI-10', $picker->first()->ref_no);
        $this->assertEquals(400, $picker->first()->amount);
        $this->assertTrue($this->controller->store3(request())['success']);
        $id = LedgerDiscountSaleLine::max('ledger_discount_id');
        $this->assertSame('sell_discount', DB::table('transactions')->where('id', $id)->value('sub_type'));
        $this->assertEquals([1 => 30, 2 => 10], LedgerDiscountSaleLine::pluck('amount', 'sell_line_id')->all());
        $this->assertFalse(app(\App\Utils\TransactionUtil::class)->deleteSale(1, 10)['success']);
        $sql = LedgerDiscountSaleLine::amountSql('sl', true);
        $this->assertEquals(40, DB::table('transaction_sell_lines as sl')
            ->leftJoin('transaction_sell_lines_purchase_lines as TSPL', 'TSPL.sell_line_id', '=', 'sl.id')
            ->whereNull('TSPL.deleted_at')->selectRaw("SUM($sql) as reduction")->first()->reduction);
        $this->assertEquals(360, LedgerDiscountSales::totals(1, 2, 8, true)->first()->amount);
        $this->assertEquals(400, LedgerDiscountSales::totals(1, 2, 8, true, $id)->first()->amount);
        request()->merge(['amount' => 20, 'discount_amount' => 5]);
        $this->assertTrue($this->controller->update3(request(), $id)['success']);
        $this->assertEquals(20, LedgerDiscountSaleLine::sum('amount'));
        $this->assertTrue($this->controller->destroy3($id)['success']);
        $this->assertEquals(0, LedgerDiscountSaleLine::sum('amount'));
        $this->assertTrue($this->controller->restore3($id)['success']);
        $this->assertEquals(20, LedgerDiscountSaleLine::sum('amount'));
        $this->assertFalse(LedgerDiscountLine::exists());
        $this->assertFalse(DB::table('transaction_payments')->exists());
    }

    public function test_customer_rejects_ineligible_sales_and_stale_discounts(): void
    {
        $this->customerSales();
        foreach ([1, 11, 12, 13, 14, 15] as $id) {
            request()->merge(['purchase_ids' => [10, $id], 'amount' => 50]);
            $this->assertFalse($this->controller->store3(request())['success']);
        }
        request()->merge(['purchase_ids' => [10], 'amount' => 40]);
        $this->assertTrue($this->controller->store3(request())['success']);
        $this->assertFalse($this->controller->store3(request())['success']);
        $this->assertEquals(40, LedgerDiscountSaleLine::sum('amount'));
    }

    public function test_picker_save_edit_and_restore_use_active_lines_and_net_cost_once(): void
    {
        $picker = LedgerDiscountPurchases::totals(1, 2, 3, false)->get();
        $this->assertCount(1, $picker);
        $this->assertEquals(1000, $picker->first()->amount);
        $this->assertTrue($this->controller->store3(request())['success']);
        request()->merge(['amount' => '90']);
        $this->assertTrue($this->controller->store3(request())['success']);
        $id = LedgerDiscountLine::max('ledger_discount_id');
        $this->assertEquals(900, LedgerDiscountPurchases::totals(1, 2, 3, true, $id)->first()->amount);
        $this->assertTrue($this->controller->update3(request(), $id)['success']);
        $this->assertEquals(19, LedgerDiscountLine::sum('amount'));
        $this->assertTrue($this->controller->destroy3($id)['success']);
        $this->assertEquals(10, LedgerDiscountLine::sum('amount'));
        $this->assertTrue($this->controller->restore3($id)['success']);
        $this->assertEquals(19, LedgerDiscountLine::sum('amount'));
        $this->assertEquals(810, LedgerDiscountPurchases::totals(1, 2, 3, true)->first()->amount);
    }

    public function test_stale_totals_or_ineligible_invoices_cannot_partially_post(): void
    {
        request()->merge(['amount' => 180]);
        $this->assertFalse($this->controller->store3(request())['success']);
        foreach ([2, 3, 4, 5] as $id) {
            request()->merge(['purchase_ids' => [1, $id], 'amount' => 110]);
            $this->assertFalse($this->controller->store3(request())['success']);
        }
        $this->assertSame(0, LedgerDiscountLine::count());
        $this->assertSame(5, DB::table('transactions')->count());
    }

    public function test_payment_blocks_replacement_and_deletion_even_with_stale_due_status(): void
    {
        $this->assertTrue($this->controller->store3(request())['success']);
        $id = LedgerDiscountLine::first()->ledger_discount_id;
        DB::table('transaction_payments')->insert(['transaction_id' => $id, 'amount' => 100]);
        request()->merge(['discount_amount' => 20, 'amount' => 200]);
        $this->assertFalse($this->controller->update3(request(), $id)['success']);
        $this->assertFalse($this->controller->destroy3($id)['success']);
        $this->assertEquals(10, LedgerDiscountLine::sum('amount'));
        $this->assertEquals(100, DB::table('transaction_payments')->sum('amount'));
    }

    public function test_submit_and_reindex_resumes_after_failure_without_resaving_the_discount(): void
    {
        DB::table('business_locations')->insert(['id' => 9, 'business_id' => 1, 'is_active' => 1]);
        request()->merge(['reindex_after_submit' => 1]);
        $saved = $this->controller->store3(request());
        $this->assertTrue($saved['success']);
        $this->assertSame('LD3', $saved['ref_no']);
        $this->assertSame(2, $saved['reindex']['total']);
        $token = $saved['reindex']['token'];
        request()->merge(['token' => $token]);

        $calls = [];
        $products = $this->createMock(ProductUtil::class);
        $products->method('reindexVariationQuantityDetails')
            ->willReturnCallback(function ($business, $variation, $location) use (&$calls) {
                $calls[] = [$business, $variation, $location];

                return count($calls) !== 2;
            });
        $job = new LedgerDiscountReindex($products);
        $this->assertFalse($job->advance(99, $token)['success']);
        $this->assertSame([], $calls);
        try {
            $this->controller->reindex3(request(), $job);
            $this->fail('Second location should fail once.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('location 9', $e->getMessage());
        }

        $completed = $this->controller->reindex3(request(), $job);
        $this->assertSame(2, $completed['completed']);
        $this->assertSame($completed, $this->controller->reindex3(request(), $job));
        $this->assertSame([[1, 1, 2], [1, 1, 9], [1, 1, 9]], $calls);
        $this->assertSame(1, LedgerDiscountLine::count());
        $this->assertSame(1, DB::table('transactions')->where('type', 'ledger_discount3')->count());
    }

    public function test_manual_amount_survives_percentage_rounding_and_per_unit_rounding(): void
    {
        $lines = [
            (object) ['id' => 1, 'quantity' => 100, 'purchase_price' => 4800, 'prior' => 0],
            (object) ['id' => 2, 'quantity' => 1, 'purchase_price' => 258, 'prior' => 0],
        ];
        $units = LedgerDiscountAllocator::allocate($lines, false, 24743.84, round(24743.84 * 100 / 480258, 4));
        $this->assertEqualsWithDelta(24743.84, $units[1] * 100 + $units[2], 0.00001);
        $lines[0]->prior = 4700;
        $this->expectException(\DomainException::class);
        LedgerDiscountAllocator::allocate($lines, false, 24743.84);
    }

    private function paidDiscountWithGap(): int
    {
        $this->assertTrue($this->controller->store3(request())['success']);
        $allocation = LedgerDiscountLine::firstOrFail();
        $allocation->update(['amount' => 8]);
        $id = $allocation->ledger_discount_id;
        DB::table('transactions')->where('id', $id)->update(['payment_status' => 'paid']);
        DB::table('transaction_payments')->insert(['transaction_id' => $id, 'amount' => 100]);

        return $id;
    }

    public function test_preview_and_confirm_fix_only_allocations_and_reindex_changed_variations_once(): void
    {
        $this->paidDiscountWithGap();
        $payments = DB::table('transaction_payments')->get()->toJson();
        $headers = DB::table('transactions')->get()->toJson();
        $products = $this->createMock(ProductUtil::class);
        $products->expects($this->once())->method('reindexVariationQuantityDetails')->with(1, 1, 2)->willReturn(true);
        $reindex = new LedgerDiscountReindex($products);
        $service = new LedgerDiscountMaintenance($reindex);
        $preview = $service->preview(1, 2, true);
        $this->assertEquals(80, $preview['rows'][0]['before']);
        $this->assertEquals(100, $preview['rows'][0]['after']);
        $this->assertEquals(8, LedgerDiscountLine::first()->amount);
        $result = $service->apply(1, 2, true, $preview['token'], true);
        $this->assertSame(1, $result['lines']);
        $this->assertSame(1, $reindex->advance(1, $result['reindex']['token'])['completed']);
        $this->assertEquals(10, LedgerDiscountLine::first()->amount);
        $this->assertSame($payments, DB::table('transaction_payments')->get()->toJson());
        $this->assertSame($headers, DB::table('transactions')->get()->toJson());
        $this->assertSame(0, $service->preview(1, 2, true)['changed']);
        $this->expectException(\DomainException::class);
        $service->apply(1, 2, true, $preview['token'], true);
    }

    public function test_new_cost_uses_only_earlier_discounts_and_reindex_can_be_disabled(): void
    {
        $this->assertTrue($this->controller->store3(request())['success']);
        request()->merge(['amount' => 90]);
        $this->assertTrue($this->controller->store3(request())['success']);
        LedgerDiscountLine::orderByDesc('id')->first()->update(['amount' => 6]);
        $service = app(LedgerDiscountMaintenance::class);
        $preview = $service->preview(1, 2, true);
        $this->assertSame(1, $preview['changed']);
        $result = $service->apply(1, 2, true, $preview['token'], false);
        $this->assertArrayNotHasKey('reindex', $result);
        $this->assertEquals(19, LedgerDiscountLine::sum('amount'));
    }

    public function test_preview_rejects_changed_inputs_and_other_locations(): void
    {
        $this->paidDiscountWithGap();
        $service = app(LedgerDiscountMaintenance::class);
        $preview = $service->preview(1, 2, false);
        DB::table('purchase_lines')->where('id', 1)->update(['quantity' => 11]);
        foreach ([5, 2] as $location) {
            try {
                $service->apply(1, $location, false, $preview['token'], false);
                $this->fail('An invalid preview must never apply.');
            } catch (\DomainException $e) {
                $this->assertEquals(8, LedgerDiscountLine::first()->amount);
            }
        }
        DB::table('purchase_lines')->where('id', 1)->update(['deleted_at' => '2026-05-01']);
        $preview = $service->preview(1, 2, false);
        $this->assertSame(1, $preview['skipped']);
        $this->assertArrayNotHasKey('token', $preview);
    }

    public function test_confirmation_is_required_on_the_apply_route(): void
    {
        $this->paidDiscountWithGap();
        $service = app(LedgerDiscountMaintenance::class);
        $preview = $service->preview(1, 2, true);
        $route = app('router')->getRoutes()->getByName('ledger-discount3.apply');
        request()->setRouteResolver(fn () => $route);
        request()->merge(['token' => $preview['token'], 'reindex' => 0]);
        try {
            $this->controller->maintain3(request(), $service);
            $this->fail('Missing confirmation must not apply a preview.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('confirmed', $e->errors());
            $this->assertEquals(8, LedgerDiscountLine::first()->amount);
        }
        request()->merge(['confirmed' => 1]);
        $this->assertSame(1, $this->controller->maintain3(request(), $service)['changed']);
        $this->assertEquals(10, LedgerDiscountLine::first()->amount);
    }

    public function test_repair_does_not_touch_other_locations_or_businesses(): void
    {
        $this->paidDiscountWithGap();
        foreach ([[7, 1, 5, 4], [8, 6, 2, 5]] as [$id, $business, $location, $purchase]) {
            DB::table('transactions')->insert([
                'id' => $id, 'business_id' => $business, 'location_id' => $location, 'contact_id' => 3,
                'type' => 'ledger_discount3', 'sub_type' => 'purchase_discount', 'status' => 'final',
                'payment_status' => 'paid', 'final_total' => 10,
            ]);
            DB::table('ledger_discount_lines')->insert([
                'ledger_discount_id' => $id, 'purchase_transaction_id' => $purchase,
                'purchase_line_id' => $purchase + 1, 'amount' => 7,
            ]);
        }
        $service = app(LedgerDiscountMaintenance::class);
        $preview = $service->preview(1, 2, false);
        $this->assertSame(1, $preview['checked']);
        $service->apply(1, 2, false, $preview['token'], false);
        $this->assertEquals([10, 7, 7], LedgerDiscountLine::orderBy('id')->pluck('amount')->all());
    }
}
