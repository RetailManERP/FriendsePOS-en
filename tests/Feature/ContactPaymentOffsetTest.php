<?php

namespace Tests\Feature;

use App\Http\Controllers\TransactionPaymentController;
use App\Services\LocationLicenseService;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\TransactionUtil;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ContactPaymentOffsetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'constants.is_offline' => false]);
        DB::purge('sqlite');
        // Eloquent caches writable columns per model across connections. Keep this
        // temporary schema isolated from other payment and register tests.
        $columns = new \ReflectionProperty(Model::class, 'guardableColumns');
        $previous = $columns->getValue();
        $this->beforeApplicationDestroyed(fn () => $columns->setValue(null, $previous));
        $columns->setValue(null, []);
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('IF', fn ($test, $yes, $no) => $test ? $yes : $no, 3);
        $pdo->sqliteCreateFunction('CONCAT', fn (...$args) => implode('', $args));
        DB::unprepared("
            CREATE TABLE system (key TEXT, value TEXT);
            CREATE TABLE business (id INTEGER PRIMARY KEY, name TEXT, pos_settings TEXT);
            CREATE TABLE business_locations (id INTEGER PRIMARY KEY, name TEXT, business_id INTEGER,
                location_type TEXT, location_id TEXT, is_active INTEGER, activation_status TEXT, license_expiry_date TEXT,
                license_payload TEXT, is_addon_location INTEGER, dojo_terminal_id INTEGER, receipt_printer_type TEXT,
                printer_id INTEGER, print_server_url TEXT, selling_price_group_id INTEGER, default_payment_accounts TEXT,
                invoice_scheme_id INTEGER, invoice_layout_id INTEGER, sale_invoice_layout_id INTEGER, loc_settings TEXT);
            CREATE TABLE selling_price_groups (business_id INTEGER, is_active INTEGER, deleted_at TEXT);
            CREATE TABLE users (id INTEGER PRIMARY KEY, business_id INTEGER, first_name TEXT, deleted_at TEXT,
                crm_contact_id INTEGER, cmmsn_percent REAL);
            CREATE TABLE crm_contact_person_commissions (transaction_id INTEGER, contact_person_id INTEGER);
            CREATE TABLE contacts (id INTEGER PRIMARY KEY, business_id INTEGER, type TEXT, name TEXT, supplier_business_name TEXT,
                address_line_1 TEXT, address_line_2 TEXT, city TEXT, state TEXT, country TEXT, deleted_at TEXT);
            CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER DEFAULT 1, contact_id INTEGER DEFAULT 10,
                location_id INTEGER DEFAULT 2, type TEXT, status TEXT DEFAULT 'final', final_total REAL, invoice_no TEXT,
                ref_no TEXT, sub_type TEXT, transaction_date TEXT, payment_status TEXT DEFAULT 'due', fbr_di_status TEXT,
                station_id TEXT, is_created_from_api INTEGER, updated_at TEXT, deleted_at TEXT,
                repair_completed_on TEXT, repair_due_date TEXT DEFAULT '2026-12-15');
            CREATE TABLE transaction_payments (id INTEGER PRIMARY KEY, business_id INTEGER DEFAULT 1, transaction_id INTEGER,
                amount REAL, is_return INTEGER DEFAULT 0, location_id INTEGER, account_id INTEGER, method TEXT, sub_method TEXT,
                payment_origin TEXT, transaction_no TEXT, card_transaction_number TEXT, card_number TEXT, card_type TEXT,
                card_holder_name TEXT, card_month TEXT, card_year TEXT, card_security TEXT, cheque_number TEXT,
                bank_account_number TEXT, paid_on TEXT, clearance_date TEXT, created_by INTEGER, payment_for INTEGER,
                note TEXT, parent_id INTEGER, payment_ref_no TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT);
            CREATE TABLE cash_registers (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, is_offline INTEGER, deleted_at TEXT);
            CREATE TABLE cash_register_transactions (id INTEGER PRIMARY KEY, cash_register_id INTEGER, transaction_id INTEGER,
                amount REAL, type TEXT, transaction_type TEXT, pay_method TEXT, pay_sub_method TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO cash_registers VALUES (1, 9, 'open', 0, NULL);
            INSERT INTO business VALUES (1, 'Store', '{}');
            INSERT INTO business_locations (id, name, business_id, location_type, is_active) VALUES (2, 'Store', 1, 'location', 1);
            INSERT INTO users (id, business_id, first_name) VALUES (9, 1, 'Cashier');
            INSERT INTO contacts (id, business_id, type, name) VALUES (10, 1, 'customer', 'Buyer');
            INSERT INTO transactions (id, type, final_total, invoice_no) VALUES
                (1,'sell',100,'SI-1'), (2,'sell_return',100,'SR-2'), (3,'sell_return',40,'SR-3');
        ");
        request()->setLaravelSession(session()->driver());
        request()->headers->set('X-Requested-With', 'XMLHttpRequest');
        session(['user.business_id' => 1, 'business.id' => 1, 'business.date_format' => 'd/m/Y',
            'business.time_format' => 24, 'business.enabled_modules' => ['pos_sale'],
            'business.ref_no_prefixes' => ['contact_payment' => 'CP', 'bank_payment_voucher' => 'BPV',
                'cash_payment_voucher' => 'CPV', 'bank_receipt_voucher' => 'BRV', 'cash_receipt_voucher' => 'CRV'],
            'currency' => ['symbol' => 'Rs', 'thousand_separator' => ',', 'decimal_separator' => '.']]);
        $user = new class extends User {
            public function can($abilities, $arguments = []) { return true; }
            public function permitted_locations($business_id = null) { return [2]; }
        };
        $user->id = 9;
        $user->business_id = 1;
        $this->actingAs($user);
        Event::fake();
        $this->mock(LocationLicenseService::class)->shouldReceive('isLocationLicensingEnforced')->andReturn(false);
        $this->mock(BusinessUtil::class)->shouldReceive('getDetails')->andReturn((object) ['pos_settings' => '{}']);
        $util = $this->partialMock(TransactionUtil::class);
        $util->shouldReceive('setAndGetReferenceCount')->andReturn(1);
        $util->shouldReceive('generateReferenceNumber')->andReturn('CP-1');
        $util->shouldReceive('activityLog')->andReturnNull();
    }

    private function submitPayment(array $rows, bool $print = false, string $amount = '0.00', string $type = 'sell'): array
    {
        request()->replace(['contact_id' => 10, 'business_location' => 2, 'due_payment_type' => $type,
            'amount' => $amount, 'method' => 'cash', 'sub_method' => 'cash', 'paid_on' => '01/12/2026 12:00',
            'due_invoice' => $rows, 'save_and_print' => (int) $print]);
        app(TransactionPaymentController::class)->postPayContactDue(request());

        return session('status');
    }

    public function test_save_settles_both_documents_once_and_leaves_unselected_invoices_alone(): void
    {
        $rows = [1 => '100.00', 2 => '-100.00', 3 => '0.00'];
        $result = $this->submitPayment($rows);
        $this->assertTrue($result['success'], $result['msg']);
        $this->assertArrayNotHasKey('open_modal', $result);
        $this->assertSame(['paid', 'paid', 'due'], DB::table('transactions')->orderBy('id')->pluck('payment_status')->all());
        $this->assertSame('2026-12-15', DB::table('transactions')->where('id', 1)->value('repair_due_date'));
        $this->assertNull(DB::table('transactions')->where('id', 3)->value('updated_at'));
        $this->assertSame(['CP-1', 'CP-1'], DB::table('transaction_payments')->pluck('payment_ref_no')->all());
        $this->assertEquals(['credit' => 100, 'debit' => 100], DB::table('cash_register_transactions')->pluck('amount', 'type')->all());
        $this->assertFalse($this->submitPayment($rows)['success']);
        $this->assertSame(2, DB::table('transaction_payments')->count());
    }

    public function test_save_and_print_combines_two_returns_on_one_zero_receipt(): void
    {
        DB::table('transactions')->where('id', 2)->update(['final_total' => 60]);
        $result = $this->submitPayment([1 => '100.00', 2 => '-60.00', 3 => '-40.00'], true);
        $this->assertTrue($result['success'], $result['msg']);
        $this->assertSame(3, DB::table('transactions')->where('payment_status', 'paid')->count());
        $this->assertSame('contact_payment', $result['open_modal']['for']);
        $this->assertSame('1', $result['open_modal']['print']);
        $html = app(TransactionPaymentController::class)->viewPayment($result['open_modal']['id'])->render();
        foreach (['SI-1', 'SR-2', 'SR-3', '100.00', '-60.00', '-40.00', '<th>0.00</th>'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_invalid_zero_receipts_cannot_post_either_side(): void
    {
        foreach ([[], [1 => '0', 2 => '0'], [1 => '100'], [1 => '100', 2 => '-99.99'],
            [1 => '-100', 2 => '100'], [1 => '101', 2 => '-101'], [1 => '100', 99 => '-100']] as $rows) {
            $this->assertFalse($this->submitPayment($rows)['success']);
        }
        DB::table('transactions')->where('id', 2)->update(['fbr_di_status' => 'cancelled']);
        $this->assertFalse($this->submitPayment([1 => '100', 2 => '-100'])['success']);
        $this->assertSame(0, DB::table('transaction_payments')->count());
        $this->assertSame(0, DB::table('cash_register_transactions')->count());
    }

    public function test_partial_offset_preserves_existing_payments_and_rechecks_the_remaining_due(): void
    {
        DB::table('transaction_payments')->insert(['transaction_id' => 1, 'amount' => 25, 'payment_ref_no' => 'OLD']);
        $this->assertFalse($this->submitPayment([1 => '100', 2 => '-100'])['success']);
        $this->assertTrue($this->submitPayment([1 => '75', 2 => '-75'])['success']);
        $this->assertEquals(25, DB::table('transaction_payments')->where('payment_ref_no', 'OLD')->value('amount'));
        $this->assertSame(['paid', 'partial', 'due'], DB::table('transactions')->orderBy('id')->pluck('payment_status')->all());
    }

    public function test_offset_requires_the_same_contact_and_permitted_location(): void
    {
        DB::table('transactions')->where('id', 2)->update(['contact_id' => 11]);
        $this->assertFalse($this->submitPayment([1 => '100', 2 => '-100'])['success']);
        DB::table('transactions')->where('id', 2)->update(['contact_id' => 10, 'location_id' => 3]);
        $this->assertFalse($this->submitPayment([1 => '100', 2 => '-100'])['success']);
        $this->assertSame(0, DB::table('transaction_payments')->count());
    }

    public function test_supplier_offset_saves_and_prints_only_matching_purchase_documents(): void
    {
        DB::table('contacts')->update(['type' => 'supplier']);
        DB::table('transactions')->where('id', 1)->update(['type' => 'purchase', 'status' => 'received', 'invoice_no' => 'PI-1']);
        $rows = [1 => '100.00', 2 => '-100.00'];
        $this->assertFalse($this->submitPayment($rows, type: 'purchase')['success']);
        DB::table('transactions')->where('id', 2)->update(['type' => 'purchase_return', 'invoice_no' => 'PR-2']);
        $this->assertFalse($this->submitPayment([1 => '100', 2 => '-99'], type: 'purchase')['success']);
        foreach ([false, true] as $print) {
            DB::beginTransaction();
            $result = $this->submitPayment($rows, $print, type: 'purchase');
            $this->assertTrue($result['success'], $result['msg']);
            $this->assertSame($print, isset($result['open_modal']));
            $this->assertSame(2, DB::table('transactions')->where('payment_status', 'paid')->count());
            $this->assertEquals(['purchase' => 'debit', 'purchase_return' => 'credit'],
                DB::table('cash_register_transactions')->pluck('type', 'transaction_type')->all());
            if ($print) {
                $html = app(TransactionPaymentController::class)->viewPayment($result['open_modal']['id'])->render();
                foreach (['PI-1', 'PR-2', '-100.00', '<th>0.00</th>'] as $text) {
                    $this->assertStringContainsString($text, $html);
                }
            }
            $this->assertFalse($this->submitPayment($rows, type: 'purchase')['success']);
            DB::rollBack();
        }
    }

    public function test_normal_receipt_still_accepts_a_nonzero_payment(): void
    {
        $this->assertTrue($this->submitPayment([1 => '50.00'], false, '50.00')['success']);
        $this->assertSame('partial', DB::table('transactions')->where('id', 1)->value('payment_status'));
        $this->assertEquals(50, DB::table('transaction_payments')->value('amount'));
    }
}
