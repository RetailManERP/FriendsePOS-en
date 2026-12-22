<?php

namespace Tests\Unit;

use App\Utils\ContactUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class ContactLedgerCancellationTest extends TestCase
{
    public function test_payment_selection_with_a_newly_cancelled_sale_is_rejected_before_posting(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::unprepared("
            CREATE TABLE transactions (id INTEGER PRIMARY KEY, contact_id INTEGER, type TEXT,
                fbr_di_status TEXT, transaction_date TEXT, deleted_at TEXT);
            INSERT INTO transactions VALUES (1,62,'sell',NULL,'2026-12-10',NULL),
                (2,62,'sell','cancelled','2026-12-12',NULL);
        ");
        $payment = (object) ['payment_for' => 62, 'contact_type' => 'customer', 'method' => 'cash'];
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(__('lang_v1.contact_payment_balance_changed'));
        app(TransactionUtil::class)->payAtOnce($payment, 'sell', [1 => 100, 2 => 50]);
    }

    public function test_customer_list_excludes_cancelled_sales_and_their_payments_without_hiding_customers(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('IF', fn ($test, $yes, $no) => $test ? $yes : $no, 3);
        request()->setLaravelSession(session()->driver());
        session()->put('business.common_settings', ['cheque_posting_ledger' => 'all']);
        DB::unprepared("
            CREATE TABLE contacts (id INTEGER PRIMARY KEY, business_id INTEGER, type TEXT,
                customer_group_id INTEGER, default_currency_id INTEGER, deleted_at TEXT);
            CREATE TABLE customer_groups (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE location_currencies (id INTEGER PRIMARY KEY, symbol TEXT);
            CREATE TABLE transactions (id INTEGER PRIMARY KEY, contact_id INTEGER, type TEXT,
                sub_type TEXT, status TEXT, fbr_di_status TEXT, transaction_date TEXT, final_total REAL,
                deleted_at TEXT);
            CREATE TABLE transaction_payments (transaction_id INTEGER, amount REAL, is_return INTEGER, deleted_at TEXT);
            INSERT INTO contacts (id,business_id,type) VALUES (62,2,'customer'),(63,2,'customer'),(64,2,'both');
            INSERT INTO transactions (id,contact_id,type,status,fbr_di_status,final_total) VALUES
                (1,62,'sell','final',NULL,100),
                (2,62,'sell','final','cancelled',79425),
                (3,63,'sell','final','cancelled',200),
                (4,64,'sell','final','submitted',300),
                (5,64,'sell','final','cancelled',400);
            INSERT INTO transaction_payments VALUES (1,25,0,NULL),(2,50,0,NULL);
        ");

        $util = app(ContactUtil::class);
        $customers = $util->getContactQuery(2, 'customer')->get()->keyBy('id');
        $this->assertCount(2, $customers);
        $this->assertEquals(75, $customers[62]->sale_due_amount);
        $this->assertEquals(75, $customers[62]->net_due_amount);
        $this->assertEquals(0, $customers[63]->sale_due_amount);
        $this->assertEquals(0, $customers[63]->net_due_amount);
        $both = $util->getContactQuery(2, 'both')->first();
        $this->assertEquals(300, $both->sale_due_amount);
        $this->assertEquals(300, $both->net_due_amount);

        DB::table('transactions')->where('id', 2)->update(['fbr_di_status' => null]);
        $this->assertEquals(79450, $util->getContactQuery(2, 'customer', [62])->first()->sale_due_amount);
    }

    public function test_cancelled_invoices_are_excluded_from_current_and_prior_ledger_queries(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        request()->setLaravelSession(session()->driver());
        session()->put('user.business_id', 2);
        DB::unprepared("
            CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, contact_id INTEGER,
                location_id INTEGER, type TEXT, status TEXT, fbr_di_status TEXT, transaction_date TEXT,
                final_total REAL, deleted_at TEXT);
            CREATE TABLE business_locations (id INTEGER PRIMARY KEY);
            CREATE TABLE transaction_payments (id INTEGER PRIMARY KEY, transaction_id INTEGER,
                payment_for INTEGER, payment_to INTEGER, paid_on TEXT, is_advance INTEGER, deleted_at TEXT);
            INSERT INTO transactions VALUES
                (1,2,62,2,'sell','final',NULL,'2026-12-10',100,NULL),
                (2,2,62,2,'sell','final','cancelled','2026-12-12',79425,NULL),
                (3,2,62,2,'sell','final','submitted','2026-12-12',200,NULL);
            INSERT INTO transaction_payments VALUES
                (1,1,62,NULL,'2026-12-10',0,NULL),
                (2,2,62,NULL,'2026-12-12',0,NULL),
                (3,NULL,62,NULL,'2026-12-12',1,NULL);
        ");

        $util = app(TransactionUtil::class);
        $transactions = new ReflectionMethod($util, '__transactionQuery');
        $payments = new ReflectionMethod($util, '__paymentQuery');
        $transactions->setAccessible(true);
        $payments->setAccessible(true);
        foreach ([['2026-12-01', '2026-12-31'], ['2026-12-13', null], [null, null]] as [$start, $end]) {
            $this->assertEquals(300, $transactions->invoke($util, 62, $start, $end, 2)->sum('final_total'));
            $this->assertSame([1, 3], $payments->invoke($util, 62, $start, $end, 2)
                ->orderBy('transaction_payments.id')->pluck('transaction_payments.id')->all());
        }

        DB::table('transactions')->where('id', 2)->update(['fbr_di_status' => null]);
        $this->assertEquals(79725, $transactions->invoke($util, 62, null, null, 2)->sum('final_total'));
    }
}
