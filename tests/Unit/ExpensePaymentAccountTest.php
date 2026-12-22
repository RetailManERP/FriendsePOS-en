<?php

namespace Tests\Unit;

use App\Events\TransactionPaymentAdded;
use App\Listeners\AddAccountTransaction;
use App\TransactionPayment;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

class ExpensePaymentAccountTest extends TestCase
{
    private $resolver;
    private $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = Model::getConnectionResolver();
        $capsule = new Manager();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $this->db = $capsule->getConnection();
        $this->db->statement('CREATE TABLE business_locations (id INTEGER PRIMARY KEY, business_id INTEGER, default_payment_accounts TEXT)');
        $this->db->statement('CREATE TABLE accounts (id INTEGER PRIMARY KEY, business_id INTEGER, is_closed INTEGER DEFAULT 0, deleted_at TEXT)');
        $this->db->statement('CREATE TABLE transactions (id INTEGER PRIMARY KEY, type TEXT, business_id INTEGER, location_id INTEGER, deleted_at TEXT)');
        $this->db->statement('CREATE TABLE transaction_payments (id INTEGER PRIMARY KEY, transaction_id INTEGER, business_id INTEGER,
            account_id INTEGER, amount NUMERIC, method TEXT, created_by INTEGER, paid_on TEXT, deleted_at TEXT, updated_at TEXT, created_at TEXT)');
        $this->db->statement('CREATE TABLE account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, type TEXT, sub_type TEXT,
            transaction_id INTEGER, transaction_payment_id INTEGER, amount NUMERIC, operation_date TEXT, created_by INTEGER,
            note TEXT, transfer_transaction_id INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        $this->db->table('business_locations')->insert([
            'id' => 3, 'business_id' => 1, 'default_payment_accounts' => json_encode([
                'cash' => ['account' => '4', 'is_enabled' => '1', 'is_default' => 0],
                'card' => ['account' => '5', 'is_enabled' => '1', 'is_default' => 1],
                'other' => ['account' => '4', 'is_enabled' => '0'],
            ]),
        ]);
        $this->db->table('accounts')->insert([['id' => 4, 'business_id' => 1], ['id' => 5, 'business_id' => 1]]);
        $this->db->table('transactions')->insert(['id' => 1, 'business_id' => 1, 'type' => 'expense', 'location_id' => 3]);
    }

    protected function tearDown(): void
    {
        if ($this->resolver) {
            Model::setConnectionResolver($this->resolver);
        } else {
            Model::unsetConnectionResolver();
        }
        parent::tearDown();
    }

    private function post(string $method = 'cash', ?int $account = null, bool $enabled = true): TransactionPayment
    {
        $payment = TransactionPayment::create([
            'transaction_id' => 1, 'business_id' => 1, 'method' => $method, 'account_id' => $account,
            'amount' => 200, 'created_by' => 2, 'paid_on' => '2026-12-08 17:32:00',
        ]);
        $modules = $this->createMock(ModuleUtil::class);
        $modules->method('isModuleEnabled')->with('account', 1)->willReturn($enabled);
        $listener = new AddAccountTransaction($this->createMock(TransactionUtil::class), $modules);
        $event = new TransactionPaymentAdded($payment, [
            'transaction_type' => $payment->transaction->type, 'amount' => 200, 'account_id' => $account,
        ]);
        $listener->handle($event);
        $listener->handle($event);

        return $payment->fresh();
    }

    public function test_missing_account_uses_actual_method_and_posts_one_debit(): void
    {
        $payment = $this->post();
        $this->assertEquals(4, $payment->account_id);
        $entries = $this->db->table('account_transactions')->get();
        $this->assertCount(1, $entries);
        $this->assertEquals($payment->id, $entries[0]->transaction_payment_id);
        $this->assertEquals(4, $entries[0]->account_id);
        $this->assertEquals(200, $entries[0]->amount);
        $this->assertSame('debit', $entries[0]->type);
    }

    public function test_preserves_explicit_account_and_credits_refunds(): void
    {
        $this->db->table('transactions')->update(['type' => 'expense_refund']);
        $this->assertEquals(5, $this->post('cash', 5)->account_id);
        $this->assertSame('credit', $this->db->table('account_transactions')->value('type'));
        $this->assertEquals(5, $this->db->table('account_transactions')->value('account_id'));
    }

    public function test_unavailable_mappings_never_post_to_another_account(): void
    {
        $this->assertNull($this->post('cash', null, false)->account_id);
        $this->assertNull($this->post('other')->account_id);
        $this->assertNull($this->post('cheque')->account_id);
        $this->db->table('accounts')->where('id', 4)->update(['is_closed' => 1]);
        $this->assertNull($this->post()->account_id);
        $this->db->table('accounts')->where('id', 5)->update(['business_id' => 2]);
        $this->assertNull($this->post('card')->account_id);
        $this->assertSame(0, $this->db->table('account_transactions')->count());
    }
}
