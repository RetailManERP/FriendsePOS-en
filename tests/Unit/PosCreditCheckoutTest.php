<?php

namespace Tests\Unit;

use App\Http\Controllers\DojoPaymentController;
use App\Http\Controllers\SellPosController;
use App\Transaction;
use Illuminate\Support\Facades\DB;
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
            (6,3,7,'sell','draft',0,'DR-6',NULL,10,NULL)");
        DB::statement('ALTER TABLE transactions ADD sales_order_ids TEXT');
        DB::table('transactions')->whereIn('id', [5, 6])->update(['sales_order_ids' => '[4]']);
        DB::statement('INSERT INTO transaction_sell_lines VALUES (1,3,2,5,NULL)');
        DB::statement('INSERT INTO transaction_payments (id,transaction_id,amount,is_return) VALUES (1,2,11,0),(2,2,1.01,1)');
        $controller = app(SellPosController::class);
        request()->replace(['amount' => 10, 'final_amount' => 10, 'payment' => [['amount' => 10]]]);
        $before = DB::table('transactions')->orderBy('id')->get();
        $payments = DB::table('transaction_payments')->orderBy('id')->get();
        foreach ([1 => 'Credit Limit', 2 => 'Credit Limit', 3 => 'saved total is zero',
            5 => 'Credit Limit', 6 => 'invoice customer'] as $id => $message) {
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
