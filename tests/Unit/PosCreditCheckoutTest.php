<?php

namespace Tests\Unit;

use App\Http\Controllers\ContactController;
use App\Http\Controllers\DojoPaymentController;
use App\Http\Controllers\SellPosController;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PosCreditCheckoutTest extends TestCase
{
    private array $intent = [];
    private string $status = 'Created';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'services.dojo.api_url' => 'https://terminal.invalid']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE contacts (id INTEGER PRIMARY KEY, business_id INTEGER, credit_limit NUMERIC, deleted_at TEXT)');
        DB::statement('INSERT INTO contacts VALUES (6,3,0,NULL),(7,3,NULL,NULL)');
        DB::statement('CREATE TABLE transaction_payments (id INTEGER PRIMARY KEY, transaction_id INTEGER, method TEXT, amount NUMERIC, dojo_payment_intent_id TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE business (id INTEGER PRIMARY KEY, currency_id INTEGER, deleted_at TEXT)');
        DB::statement('INSERT INTO business VALUES (3,1,NULL)');
        DB::statement('CREATE TABLE currencies (id INTEGER PRIMARY KEY, code TEXT)');
        DB::statement("INSERT INTO currencies VALUES (1,'GBP')");
        DB::statement('CREATE TABLE business_locations (id INTEGER PRIMARY KEY, business_id INTEGER, dojo_terminal_id TEXT, loc_settings TEXT, deleted_at TEXT)');
        DB::table('business_locations')->insert(['id' => 3, 'business_id' => 3, 'dojo_terminal_id' => 't',
            'loc_settings' => json_encode(['business_settings' => ['pos_settings' => ['dojo_api_key' => 'test']]])]);
        session(['user.business_id' => 3, 'user.id' => 4, 'business.currency_precision' => 2,
            'currency' => ['thousand_separator' => ',', 'decimal_separator' => '.', 'symbol' => 'GBP']]);
        request()->setLaravelSession(session()->driver());
        request()->headers->set('X-Requested-With', 'XMLHttpRequest');
        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/payment-intents') {
                $this->intent = $request->data() + ['id' => 'pi-test'];
                return Http::response($this->intent);
            }
            if ($path === '/terminal-sessions') {
                return Http::response(['id' => 'ts-test']);
            }
            if ($request->method() === 'DELETE') {
                $this->status = 'Canceled';
            }
            return Http::response($this->intent + ['status' => $this->status]);
        });
    }

    private function input($cash, $dojo, $credit = 0): array
    {
        return ['status' => 'final', 'location_id' => 3, 'contact_id' => 6, 'final_total' => '10.28',
            'is_credit_sale' => $credit, 'payment' => [
                ['method' => 'cash', 'amount' => $cash], ['method' => 'dojo', 'amount' => $dojo],
            ]];
    }

    private function check(array &$input, ?Transaction $sale = null, bool $direct = false): ?array
    {
        request()->replace($input + ['final_amount' => 1, 'amount' => 100]);
        return (new \ReflectionMethod(SellPosController::class, 'prepareSalePayment'))
            ->invokeArgs(app(SellPosController::class), [request(), &$input, $direct, $sale]);
    }

    private function edit(): Transaction
    {
        return (new Transaction())->newFromBuilder(['id' => 8, 'type' => 'sell', 'location_id' => 3, 'business_id' => 3]);
    }

    public function test_zero_limit_on_both_paths_and_unlimited_credit(): void
    {
        foreach ([null, $this->edit()] as $sale) {
            foreach ([[0,0,1], [10.28,0,1], [0,0,0], [5,0,0], [6.27,4,0]] as $args) {
                $in = $this->input(...$args);
                $this->assertStringContainsString('Credit Limit', $this->check($in, $sale)['msg']);
            }
            $in = $this->input(10.28, 0);
            $this->assertNull($this->check($in, $sale));
            $this->assertCount(1, $in['payment']);
            $in = $this->input(0, 0, 1);
            $in['contact_id'] = 7;
            $this->assertNull($this->check($in, $sale));
            $in['contact_id'] = 6;
            $in['status'] = 'draft';
            $this->assertNull($this->check($in, $sale));
        }
        Http::assertNothingSent();
    }

    public function test_resuming_a_suspended_sale_requires_full_net_payment_for_zero_limit(): void
    {
        $sale = $this->edit();
        $sale->forceFill(['contact_id' => 6, 'status' => 'final', 'is_suspend' => 1,
            'payment_status' => 'due', 'final_total' => 10.28])->syncOriginal();
        DB::statement("INSERT INTO transaction_payments VALUES (9,8,'cash',4,NULL,NULL)");
        $before = DB::table('transaction_payments')->get();
        foreach ([[0, 0], [10.27, 0], [10.28, 1]] as [$cash, $credit]) {
            $in = $this->input($cash, 0, $credit) + ['is_suspend' => 0];
            $this->assertStringContainsString('Credit Limit', $this->check($in, $sale)['msg']);
        }
        $in = $this->input(4, 0) + ['is_suspend' => 0];
        $in['payment'][0]['payment_id'] = 9;
        $in['payment'][1] = ['method' => 'card', 'amount' => 6.27];
        $this->assertStringContainsString('Credit Limit', $this->check($in, $sale)['msg']);
        $in['payment'][1]['amount'] = 6.28;
        $this->assertNull($this->check($in, $sale));
        $this->assertFalse($sale->isDirty());
        $this->assertEquals($before, DB::table('transaction_payments')->get());
        Http::assertNothingSent();
    }

    public function test_payment_only_resume_checks_recorded_payments_before_releasing_the_hold(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('IF', fn ($flag, $a, $b) => $flag ? $a : $b, 3);
        DB::statement('ALTER TABLE transaction_payments ADD is_return INTEGER DEFAULT 0');
        DB::statement('CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, contact_id INTEGER,
            type TEXT, status TEXT, is_suspend INTEGER, payment_status TEXT, final_total NUMERIC, updated_at TEXT, deleted_at TEXT)');
        DB::statement("INSERT INTO transactions VALUES (8,3,6,'sell','final',1,'due',10.28,NULL,NULL)");
        DB::statement("INSERT INTO transaction_payments (id,transaction_id,method,amount) VALUES (9,8,'cash',10.27)");

        // Simulate the payment writer persisting less than the submitted amount.
        $util = $this->getMockBuilder(\App\Utils\TransactionUtil::class)
            ->onlyMethods(['createOrUpdatePaymentLines', 'updatePaymentStatus', 'activityLog'])->getMock();
        $util->method('updatePaymentStatus')->willReturnCallback([$util, 'calculatePaymentStatus']);
        $util->expects($this->once())->method('activityLog');
        $this->app->instance(\App\Utils\TransactionUtil::class, $util);
        $this->app->instance(\App\Utils\CashRegisterUtil::class, $this->createMock(\App\Utils\CashRegisterUtil::class));
        $controller = app(SellPosController::class);
        $update = new \ReflectionMethod($controller, 'onlyUpdatePayment');
        $input = ['final_total' => '10.28', 'payment' => [['method' => 'cash', 'amount' => '10.28']]];
        $error = $update->invoke($controller, Transaction::findOrFail(8), $input);
        $this->assertStringContainsString('Credit Limit', $error['msg']);
        $this->assertSame(1, Transaction::findOrFail(8)->is_suspend);

        DB::table('transaction_payments')->where('id', 9)->update(['amount' => 10.28]);
        $this->assertNull($update->invoke($controller, Transaction::findOrFail(8), $input));
        $this->assertSame(0, Transaction::findOrFail(8)->is_suspend);
    }

    public function test_captured_split_requires_original_basket_and_can_only_be_used_once(): void
    {
        $in = $original = $this->input(6.28, 4);
        $pending = $this->check($in);
        $this->assertSame(1, $pending['success'], $pending['msg'] ?? '');
        $this->assertSame(400, $this->intent['amount']['value']);
        $original['dojo_checkout'] = $pending['dojo_checkout'];
        $in = $original;
        $this->assertSame(0, $this->check($in)['success']);
        $this->status = 'Captured';
        $dojo = app(DojoPaymentController::class);
        $this->intent['amount']['value']++;
        $this->assertSame(0, $dojo->pollPaymentStatus('pi-test', request())['success']);
        $this->intent['amount']['value']--;
        $this->assertSame('Captured', $dojo->pollPaymentStatus('pi-test', request())['status']);
        $in = $original;
        $in['contact_id'] = 7;
        $this->assertSame(0, $this->check($in)['success']);
        $in = $original;
        $this->assertNull($this->check($in));
        $this->assertSame('pi-test', $in['payment'][1]['dojo_payment_intent_id']);
        $this->assertSame(0, $this->check($original)['success']);
    }

    public function test_express_cancel_leaves_edit_unchanged(): void
    {
        $sale = $this->edit();
        $in = $original = $this->input(0, 0, 1) + ['is_dojo_payment' => 1];
        $pending = $this->check($in, $sale);
        $this->assertSame(1028, $this->intent['amount']['value']);
        $original['dojo_checkout'] = $pending['dojo_checkout'];
        request()->replace(['dojo_checkout' => $pending['dojo_checkout'], 'payment_intent_id' => 'pi-test', 'terminal_session_id' => 'ts-test']);
        $dojo = app(DojoPaymentController::class);
        $this->assertTrue($dojo->cancelPayment(request())['success']);
        $this->assertSame('Canceled', $dojo->pollPaymentStatus('pi-test', request())['status']);
        $this->assertSame(0, $this->check($original, $sale)['success']);
        $this->assertFalse($sale->isDirty());
        $this->assertSame(0, DB::table('transaction_payments')->count());
    }

    public function test_existing_dojo_is_not_recharged_or_inflated(): void
    {
        DB::statement("INSERT INTO transaction_payments VALUES (9,8,'dojo',10.28,'pi-old',NULL)");
        $in = $this->input(0, 10.28);
        $in['payment'][1]['payment_id'] = 9;
        $this->assertNull($this->check($in, $this->edit()));
        $in['payment'][1]['amount'] = 20;
        $this->assertSame(0, $this->check($in, $this->edit())['success']);
        Http::assertNothingSent();
    }

    private function salesUser(bool $canPay): void
    {
        $user = $this->createMock(\App\User::class);
        $user->method('can')->with('sell.payments')->willReturn($canPay);
        auth()->setUser($user);
    }

    public function test_direct_sale_create_and_edit_require_full_payment_for_zero_limit(): void
    {
        $this->salesUser(true);
        foreach ([null, $this->edit()] as $sale) {
            foreach ([[0, 0, 0], [0, 0, 1], [10.28, 0, 1], [10.27, 0, 0], [0, 10.28, 0]] as $args) {
                $in = $this->input(...$args);
                $this->assertSame(0, $this->check($in, $sale, true)['success']);
            }
            $in = $this->input(0, 0);
            $in['payment'] = [];
            $this->assertSame(0, $this->check($in, $sale, true)['success']);
            $in['status'] = 'draft';
            $this->assertNull($this->check($in, $sale, true));
            $in = $this->input(6.28, 4);
            $in['payment'][1]['method'] = 'card';
            $this->assertNull($this->check($in, $sale, true));
            $in['payment'][0]['amount'] = 6.27;
            $this->assertSame(0, $this->check($in, $sale, true)['success']);
            $in['contact_id'] = 7;
            $this->assertNull($this->check($in, $sale, true));
        }
        Http::assertNothingSent();
    }

    public function test_order_fulfilment_checks_the_invoice_amount_and_customer_before_posting(): void
    {
        $this->salesUser(true);
        DB::statement('CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, contact_id INTEGER,
            type TEXT, status TEXT, final_total NUMERIC, deleted_at TEXT)');
        DB::statement("INSERT INTO transactions VALUES
            (11,3,6,'sales_order','ordered',100,NULL),
            (12,3,6,'sales_order','partial',80,NULL),
            (13,3,7,'sales_order','ordered',50,NULL)");
        DB::statement("INSERT INTO transaction_payments (id,transaction_id,method,amount) VALUES (1,11,'cash',100)");
        $before = DB::table('transactions')->orderBy('id')->get();
        $payments = DB::table('transaction_payments')->get();
        $draft = $this->edit();
        $draft->status = 'draft';
        $draft->sales_order_ids = [11, 12];
        foreach ([null, $draft] as $sale) {
            $in = $this->input(0, 0) + ['sales_order_ids' => ['11', '12']];
            foreach ([[0, 0], [10.27, 0], [10.28, 1]] as [$cash, $credit]) {
                $in['payment'][0]['amount'] = $cash;
                $in['is_credit_sale'] = $credit;
                $this->assertStringContainsString('Credit Limit', $this->check($in, $sale, true)['msg']);
            }
            // Only the invoiced portion is due. The payment on order 11 is not an invoice payment.
            $in['is_credit_sale'] = 0;
            $this->assertNull($this->check($in, $sale, true));
            $in['payment'][0]['amount'] = 0;
            $in['contact_id'] = 7;
            $in['sales_order_ids'] = [13, 11];
            $this->assertSame('sales_order_ids', $this->check($in, $sale, true)['field']);
            $in['sales_order_ids'] = [13];
            $this->assertNull($this->check($in, $sale, true));
        }
        $this->assertEquals($before, DB::table('transactions')->orderBy('id')->get());
        $this->assertEquals($payments, DB::table('transaction_payments')->get());
        Http::assertNothingSent();
    }

    public function test_order_exemption_cannot_be_used_to_post_a_final_sale(): void
    {
        $in = $this->input(0, 0) + ['type' => 'sales_order'];
        $order = $this->edit();
        $order->type = 'sales_order';
        $util = app(\App\Utils\TransactionUtil::class);
        foreach (['ordered', 'partial'] as $status) {
            $in['status'] = $status;
            $this->assertNull($this->check($in, $order, true));
            $this->assertFalse($util->isCustomerCreditLimitExeeded($in));
        }
        $in['status'] = 'final';
        $this->assertNotSame(false, $util->isCustomerCreditLimitExeeded($in));
        $this->assertSame(0, $this->check($in, null, true)['success']);
        $in['type'] = 'sell';
        $this->assertSame(0, $this->check($in, $order, true)['success']);
    }

    public function test_direct_sale_without_payment_permission_only_counts_the_saved_net_payment(): void
    {
        $this->salesUser(false);
        DB::connection()->getPdo()->sqliteCreateFunction('IF', fn ($condition, $yes, $no) => $condition ? $yes : $no, 3);
        DB::statement('ALTER TABLE transaction_payments ADD is_return INTEGER DEFAULT 0');
        DB::statement('INSERT INTO transaction_payments (id,transaction_id,amount,is_return) VALUES (1,8,11,0),(2,8,0.72,1)');
        $in = $this->input(10.28, 0);
        $this->assertSame(0, $this->check($in, null, true)['success']);
        $this->assertSame([], $in['payment']);
        $sale = $this->edit();
        $sale->contact_id = 6;
        $this->assertNull($this->check($in, $sale, true));
        $in['final_total'] = '10.29';
        $this->assertSame(0, $this->check($in, $sale, true)['success']);
        $this->assertSame(2, DB::table('transaction_payments')->count());
    }

    private function setUpExchangeTables(): void
    {
        Event::fake();
        session(['business.enabled_modules' => []]);
        DB::statement('ALTER TABLE transaction_payments ADD updated_at TEXT');
        DB::connection()->getPdo()->sqliteCreateFunction('IF', fn ($condition, $yes, $no) => $condition ? $yes : $no, 3);
        DB::statement('ALTER TABLE transaction_payments ADD is_return INTEGER DEFAULT 0');
        DB::statement('CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, contact_id INTEGER,
            type TEXT, sub_type TEXT, status TEXT, payment_status TEXT, exchange_rate NUMERIC, total_before_tax NUMERIC, tax_amount NUMERIC,
            final_total NUMERIC, updated_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE transaction_sell_lines (id INTEGER PRIMARY KEY, transaction_id INTEGER,
            parent_sell_line_id, children_type, product_id, variation_id, quantity, foc_quantity, unit_price_before_discount,
            unit_price, line_discount_type, line_discount_amount, line_discount2_type, line_discount2_amount, item_tax,
            tax_id, unit_price_inc_tax, sell_line_note, user_product_name, foc_sub_unit_id, sub_unit_id, discount_id,
            res_service_staff_id, res_line_order_status, so_line_id, stock_pl_id, serial_number, imei_numbers,
            secondary_unit_quantity, product_set_name, product_set_order, custom_blind_data, product_bookings, created_at, updated_at, deleted_at)');
    }

    private function exchangeProducts(): array
    {
        $line = ['unit_price' => '550.00', 'unit_price_inc_tax' => '550.00', 'item_tax' => 0, 'tax_id' => null,
            'product_type' => 'single', 'foc_quantity' => 0, 'foc_base_unit_multiplier' => 1];
        return [
            ['product_id' => 1, 'variation_id' => 1, 'quantity' => '1'] + $line,
            ['product_id' => 2, 'variation_id' => 2, 'quantity' => '-1'] + $line,
        ];
    }

    public function test_equal_exchange_stays_paid_without_collecting_cash_or_split_payments(): void
    {
        $this->setUpExchangeTables();
        $util = app(\App\Utils\TransactionUtil::class);
        $products = $this->exchangeProducts();
        foreach ([1 => ['cash'], 2 => ['cash', 'card', 'bank_transfer']] as $id => $methods) {
            $input = $this->input(0, 0);
            $input['products'] = $products;
            $input['final_total'] = '0.00';
            $input['payment'] = array_map(fn ($method) => ['method' => $method, 'amount' => '0.00'], $methods);
            $this->assertNull($this->check($input));
            DB::table('transactions')->insert(['id' => $id, 'type' => 'sell', 'status' => 'final',
                'contact_id' => 6, 'business_id' => 3, 'total_before_tax' => 0, 'final_total' => 0]);
            $sale = Transaction::findOrFail($id);
            $util->createOrUpdateSellLines($sale, $products, 3);
            $sale->refresh();
            $this->assertEquals([1, -1], $sale->sell_lines()->orderBy('id')->pluck('quantity')->all());
            $this->assertEquals(0, $sale->total_before_tax);
            $this->assertEquals(0, $sale->final_total);
            $util->createOrUpdatePaymentLines($sale, $input['payment'], 3, 4);
            $this->assertSame(0, $sale->payment_lines()->count());
            $sale->payment_status = $util->calculatePaymentStatus($id, $sale->final_total);
            $this->assertSame('paid', $sale->payment_status);
            $guard = new \ReflectionMethod(SellPosController::class, 'savedSaleCreditError');
            $this->assertNull($guard->invoke(app(SellPosController::class), $sale));
        }

        // Equal item counts alone do not settle a higher-priced replacement.
        $input['products'][0]['unit_price'] = $input['products'][0]['unit_price_inc_tax'] = '551.00';
        $input['final_total'] = '1.00';
        $this->assertSame(0, $this->check($input)['success']);
    }

    public function test_direct_sale_creates_and_edits_a_zero_balance_exchange(): void
    {
        $this->setUpExchangeTables();
        $this->salesUser(true);
        DB::statement('CREATE TABLE products (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE warranties (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE sell_line_warranties (sell_line_id INTEGER, warranty_id INTEGER)');

        $util = app(\App\Utils\TransactionUtil::class);
        $products = $this->exchangeProducts();
        $sale = null;
        $credit = app(ContactController::class);
        $controller = app(SellPosController::class);
        $calculate = new \ReflectionMethod($controller, 'setCalculatedFinalTotal');
        foreach (['create', 'edit'] as $action) {
            $input = ['status' => 'final', 'is_direct_sale' => 1, 'contact_id' => 6, 'location_id' => 3,
                'products' => $products, 'final_total' => '0.00', 'payment' => [['method' => 'cash', 'amount' => '0.00']]];
            $totals = app(\App\Utils\ProductUtil::class)->calculateInvoiceTotal($products, null);
            $this->assertEquals(0, $totals['final_total']);
            request()->replace(['contact_id' => 6, 'final_amount' => '0.00', 'amount' => '0.00',
                'exclude_transaction_id' => $sale?->id ?? 0]);
            $this->assertNull($credit->checkCreditLimit(request())->getData()->msg);
            $calculate->invokeArgs($controller, [&$input, $totals]);
            $this->assertEquals(0, $input['final_total']);
            $this->assertNull($this->check($input, $sale, true));
            if ($action === 'create') {
                DB::table('transactions')->insert(['id' => 1, 'type' => 'sell', 'status' => 'final', 'exchange_rate' => 1,
                    'contact_id' => 6, 'business_id' => 3, 'total_before_tax' => $totals['total_before_tax'],
                    'final_total' => $input['final_total']]);
                $sale = Transaction::findOrFail(1);
                $util->createOrUpdateSellLines($sale, $products, 3);
            } else {
                $this->assertSame([], $util->createOrUpdateSellLines($sale, $products, 3, true, 'final'));
            }
            $util->createOrUpdatePaymentLines($sale, $input['payment'], 3, 4);
            $sale->refresh();
            $lines = $sale->sell_lines()->orderBy('id')->get();
            $this->assertEquals([1, -1], $lines->pluck('quantity')->all());
            $this->assertEquals(0, $sale->final_total);
            $this->assertSame('paid', $util->calculatePaymentStatus($sale->id, $sale->final_total));
            $this->assertSame(0, $sale->payment_lines()->count());
            $input['products'][0]['unit_price'] = $input['products'][0]['unit_price_inc_tax'] = '551.00';
            $unbalanced = app(\App\Utils\ProductUtil::class)->calculateInvoiceTotal($input['products'], null);
            $calculate->invokeArgs($controller, [&$input, $unbalanced]);
            $this->assertEquals(1, $input['final_total']);
            $this->assertSame(0, $this->check($input, $action === 'create' ? null : $sale, true)['success']);
            if ($action === 'create') {
                foreach ($lines as $i => $line) {
                    $products[$i]['transaction_sell_lines_id'] = $line->id;
                }
                $products[1]['sell_line_note'] = 'Exchange return';
            } else {
                $this->assertSame('Exchange return', $lines[1]->sell_line_note);
            }
        }
    }

    public function test_zero_draft_review_counts_returns_and_excludes_free_units(): void
    {
        $draft = $this->edit();
        $draft->status = 'draft';
        $draft->final_total = 0;
        $sale = (object) ['quantity' => 2, 'foc_quantity' => 1, 'unit_price_inc_tax' => 550];
        $return = (object) ['quantity' => -1, 'foc_quantity' => 0, 'unit_price_inc_tax' => 550];
        $draft->setRelation('sell_lines', collect([$sale, $return]));
        $util = app(\App\Utils\TransactionUtil::class);
        $this->assertFalse($util->draftNeedsTotalReview($draft));
        $return->unit_price_inc_tax = 549;
        $this->assertTrue($util->draftNeedsTotalReview($draft));
    }

    public function test_precommit_guard_uses_recorded_payments_net_of_change(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('IF', fn ($condition, $yes, $no) => $condition ? $yes : $no, 3);
        DB::statement('ALTER TABLE transaction_payments ADD is_return INTEGER DEFAULT 0');
        $sale = $this->edit();
        $sale->contact_id = 6;
        $sale->status = 'final';
        $sale->final_total = '10.28';
        $sale->payment_status = 'due';
        $guard = new \ReflectionMethod(SellPosController::class, 'savedSaleCreditError');
        $controller = app(SellPosController::class);
        $this->assertSame(0, $guard->invoke($controller, $sale)['success']);
        DB::statement('INSERT INTO transaction_payments (id,transaction_id,amount,is_return) VALUES (1,8,11,0),(2,8,0.73,1)');
        $sale->payment_status = 'partial';
        $this->assertSame(0, $guard->invoke($controller, $sale)['success']);
        $sale->contact_id = 7;
        $this->assertNull($guard->invoke($controller, $sale));
    }

    public function test_equal_exchange_converts_from_both_draft_and_quotation_without_payment(): void
    {
        $this->setUpExchangeTables();
        $user = $this->createMock(\App\User::class);
        $user->method('can')->with('sell.create')->willReturn(true);
        auth()->setUser($user);
        session(['business.enabled_modules' => ['pos_sale']]);
        foreach (['is_direct_sale', 'is_quotation', 'sub_status', 'location_id', 'invoice_no', 'transaction_date'] as $column) {
            DB::statement("ALTER TABLE transactions ADD $column");
        }
        DB::statement('CREATE TABLE system (key TEXT, value TEXT)');
        DB::statement('CREATE TABLE users (business_id INTEGER, crm_contact_id INTEGER, cmmsn_percent NUMERIC, deleted_at TEXT)');
        DB::statement('CREATE TABLE crm_contact_person_commissions (transaction_id INTEGER)');
        DB::statement('CREATE TABLE products (id INTEGER PRIMARY KEY, business_id INTEGER, type TEXT, enable_stock INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE variations (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE variation_location_details (id INTEGER PRIMARY KEY, location_id INTEGER,
            product_id INTEGER, variation_id INTEGER, qty_available NUMERIC, updated_at TEXT, deleted_at TEXT)');
        DB::statement("INSERT INTO products VALUES (1,3,'single',1,NULL),(2,3,'single',1,NULL)");
        DB::statement('INSERT INTO variations VALUES (1,NULL),(2,NULL)');
        DB::statement('INSERT INTO variation_location_details VALUES (1,3,1,1,10,NULL,NULL),(2,3,2,2,10,NULL,NULL)');

        // Exercise the real conversion, credit checks, payment status and stock changes in SQLite.
        $this->partialMock(\App\Utils\TransactionUtil::class, function ($mock) {
            $mock->shouldReceive('getInvoiceNumber')->twice()->andReturn('INV-1', 'INV-2');
            $mock->shouldReceive('mapPurchaseSell')->twice();
            $mock->shouldReceive('activityLog')->twice();
        });
        $this->mock(\App\Utils\BusinessUtil::class, function ($mock) {
            $mock->shouldReceive('getDetails')->andReturn((object) ['pos_settings' => '{}']);
            $mock->shouldReceive('normalizePosSettings')->andReturn([]);
        });
        $this->mock(\App\Utils\CashRegisterUtil::class)->shouldReceive('countOpenedRegister')->andReturn(1);
        $this->mock(\App\Utils\NotificationUtil::class)->shouldReceive('autoSendNotification')->twice();
        $controller = app(SellPosController::class);

        foreach ([1 => false, 2 => true] as $id => $quotation) {
            DB::table('transactions')->insert([
                'id' => $id, 'business_id' => 3, 'location_id' => 3, 'contact_id' => 6, 'type' => 'sell',
                'status' => 'draft', 'is_direct_sale' => $quotation, 'is_quotation' => $quotation,
                'sub_status' => $quotation ? 'quotation' : null, 'invoice_no' => $quotation ? 'QT-2' : 'DR-1',
                'total_before_tax' => 0, 'final_total' => 0, 'payment_status' => 'due',
            ]);
            foreach ($this->exchangeProducts() as $product) {
                DB::table('transaction_sell_lines')->insert(['transaction_id' => $id,
                    'product_id' => $product['product_id'], 'variation_id' => $product['variation_id'],
                    'quantity' => $product['quantity'], 'unit_price_inc_tax' => $product['unit_price_inc_tax']]);
            }
            $before = Transaction::findOrFail($id)->sell_lines()->orderBy('id')->get()->toArray();
            session()->forget('status');
            $controller->convertToInvoice($id);
            $this->assertSame(1, session('status.success'), session('status.msg', 'Conversion failed'));
            $sale = Transaction::findOrFail($id);
            $this->assertSame('final', $sale->status);
            $this->assertSame("INV-$id", $sale->invoice_no);
            $this->assertEquals(0, $sale->is_quotation);
            $this->assertNull($sale->sub_status);
            $this->assertEquals(0, $sale->final_total);
            $this->assertSame('paid', $sale->payment_status);
            $this->assertSame(0, $sale->payment_lines()->count());
            $this->assertSame($before, $sale->sell_lines()->orderBy('id')->get()->toArray());
            $this->assertEquals([10 - $id, 10 + $id], DB::table('variation_location_details')
                ->orderBy('id')->pluck('qty_available')->all());
            $this->assertSame(0, DB::transactionLevel());
        }
    }

    public function test_one_click_conversion_checks_recorded_payments_and_leaves_rejected_documents_alone(): void
    {
        $user = $this->createMock(\App\User::class);
        $user->method('can')->with('sell.create')->willReturn(true);
        auth()->setUser($user);
        DB::connection()->getPdo()->sqliteCreateFunction('IF', fn ($condition, $yes, $no) => $condition ? $yes : $no, 3);
        DB::statement('ALTER TABLE transaction_payments ADD is_return INTEGER DEFAULT 0');
        DB::statement('CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, contact_id INTEGER,
            type TEXT, status TEXT, is_quotation INTEGER, invoice_no TEXT, payment_status TEXT, final_total NUMERIC, deleted_at TEXT)');
        DB::statement('CREATE TABLE transaction_sell_lines (id INTEGER PRIMARY KEY, transaction_id INTEGER,
            quantity NUMERIC, unit_price_inc_tax NUMERIC, deleted_at TEXT)');
        DB::statement("INSERT INTO transactions VALUES
            (1,3,6,'sell','draft',0,'DR-1','paid',10,NULL),
            (2,3,6,'sell','draft',1,'QT-2','paid',10,NULL),
            (3,3,6,'sell','draft',0,'DR-3',NULL,0,NULL),
            (4,3,6,'sales_order','partial',0,'SO-4','paid',100,NULL),
            (5,3,6,'sell','draft',0,'DR-5','paid',10,NULL),
            (6,3,7,'sell','draft',0,'DR-6',NULL,10,NULL),
            (7,3,6,'sell','draft',0,'DR-7',NULL,1,NULL),
            (8,3,6,'sell','draft',1,'QT-8',NULL,0,NULL)");
        DB::statement('ALTER TABLE transactions ADD sales_order_ids TEXT');
        DB::table('transactions')->whereIn('id', [5, 6])->update(['sales_order_ids' => '[4]']);
        DB::statement('INSERT INTO transaction_sell_lines VALUES (1,3,2,5,NULL),
            (2,7,1,551,NULL),(3,7,-1,550,NULL),(4,8,1,551,NULL),(5,8,-1,550,NULL)');
        DB::statement('INSERT INTO transaction_payments (id,transaction_id,amount,is_return) VALUES (1,2,11,0),(2,2,1.01,1)');
        $controller = app(SellPosController::class);
        request()->replace(['amount' => 10, 'final_amount' => 10, 'payment' => [['amount' => 10]]]);
        $before = DB::table('transactions')->orderBy('id')->get();
        $payments = DB::table('transaction_payments')->orderBy('id')->get();
        foreach ([1 => 'Credit Limit', 2 => 'Credit Limit', 3 => 'saved total is zero',
            5 => 'Credit Limit', 6 => 'invoice customer', 7 => 'Credit Limit', 8 => 'saved total is zero'] as $id => $message) {
            session()->forget('status');
            $controller->convertToInvoice($id);
            $this->assertSame(0, session('status.success'));
            $this->assertStringContainsString($message, session('status.msg'));
            $this->assertSame(0, DB::transactionLevel());
        }
        $this->assertEquals($before, DB::table('transactions')->orderBy('id')->get());
        $this->assertEquals($payments, DB::table('transaction_payments')->orderBy('id')->get());

        DB::statement('INSERT INTO transaction_payments (id,transaction_id,amount,is_return) VALUES (3,2,0.01,0)');
        $check = new \ReflectionMethod(SellPosController::class, 'recordedSaleCreditError');
        $this->assertNull($check->invoke($controller, Transaction::findOrFail(2)));
    }

    public function test_free_and_fully_discounted_drafts_do_not_require_a_payment(): void
    {
        $draft = $this->edit();
        $draft->status = 'draft';
        $draft->final_total = 0;
        $line = (object) ['quantity' => 1, 'foc_quantity' => 1, 'unit_price_inc_tax' => 10];
        $draft->setRelation('sell_lines', collect([$line]));
        $util = app(\App\Utils\TransactionUtil::class);
        $this->assertFalse($util->draftNeedsTotalReview($draft));
        $line->foc_quantity = 0;
        $draft->discount_type = 'percentage';
        $draft->discount_amount = 100;
        $this->assertFalse($util->draftNeedsTotalReview($draft));
        $draft->discount_amount = 99;
        $this->assertTrue($util->draftNeedsTotalReview($draft));
    }
}
