<?php

namespace Tests\Unit;

use App\Http\Controllers\OfflineSyncController;
use App\Utils\TransactionUtil;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

class OfflineSyncPaymentStatusTest extends TestCase
{
    private $previousFacade;
    private $previousConnectionResolver;

    protected function setUp(): void
    {
        $this->previousFacade = Facade::getFacadeApplication();
        $this->previousConnectionResolver = Model::getConnectionResolver();
        $capsule = new Manager(new Container());
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $capsule->getContainer()->instance('db', $capsule->getDatabaseManager());
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($capsule->getContainer());
        $capsule->getConnection()->getPdo()->sqliteCreateFunction(
            'IF',
            static function ($condition, $ifTrue, $ifFalse) {
                return $condition ? $ifTrue : $ifFalse;
            }
        );

        DB::statement('CREATE TABLE transactions (
            id INTEGER PRIMARY KEY, business_id INTEGER, invoice_no TEXT, type TEXT, status TEXT,
            payment_status TEXT, final_total NUMERIC, round_off_amount NUMERIC, deleted_at TEXT, sync_date TEXT,
            created_at TEXT, updated_at TEXT
        )');
        DB::statement('CREATE TABLE transaction_sell_lines (
            id INTEGER PRIMARY KEY, transaction_id INTEGER, line_discount_amount NUMERIC,
            line_discount2_amount NUMERIC, deleted_at TEXT
        )');
        DB::statement('CREATE TABLE transaction_payments (
            id INTEGER PRIMARY KEY, business_id INTEGER, transaction_id INTEGER, payment_ref_no TEXT,
            amount NUMERIC, is_return INTEGER, deleted_at TEXT, sync_date TEXT,
            created_at TEXT, updated_at TEXT
        )');

        DB::table('transactions')->insert([
            'id' => 1,
            'business_id' => 2,
            'invoice_no' => 'INV-1',
            'type' => 'sell',
            'status' => 'final',
            'payment_status' => 'paid',
            'final_total' => 447.04,
        ]);
        DB::table('transaction_payments')->insert([
            'id' => 1,
            'business_id' => 2,
            'transaction_id' => 1,
            'payment_ref_no' => 'PAY-1',
            'amount' => 379,
            'is_return' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->previousConnectionResolver === null) {
            Model::unsetConnectionResolver();
        } else {
            Model::setConnectionResolver($this->previousConnectionResolver);
        }
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousFacade);
    }

    public function test_successful_sync_reconciles_workstation_sale_payment_status(): void
    {
        $this->markSynced([[
            'invoice_no' => 'INV-1',
            'payment_lines' => [['payment_ref_no' => 'PAY-1']],
        ]]);

        $this->assertSame('partial', DB::table('transactions')->where('id', 1)->value('payment_status'));
        $this->assertNotNull(DB::table('transactions')->where('id', 1)->value('sync_date'));
        $this->assertNotNull(DB::table('transaction_payments')->where('id', 1)->value('sync_date'));
    }

    public function test_manual_sync_targets_legacy_invoices_once_and_keeps_pending_payments(): void
    {
        $controller = (new ReflectionClass(OfflineSyncController::class))->newInstanceWithoutConstructor();
        $history = new ReflectionMethod($controller, 'historicalSaleRepairIds');
        $pending = new ReflectionMethod($controller, 'pendingSalesQuery');
        $timestamp = '2026-01-01 12:00:00';
        DB::table('transactions')->update(['sync_date' => $timestamp, 'updated_at' => $timestamp]);
        DB::table('transaction_payments')->update(['sync_date' => $timestamp, 'updated_at' => $timestamp]);
        foreach ([2, 3, 4, 5, 6, 7, 8, 9] as $id) {
            DB::table('transactions')->insert([
                'id' => $id, 'business_id' => $id === 8 ? 3 : 2, 'type' => 'sell',
                'status' => $id === 9 ? 'draft' : 'final', 'invoice_no' => "INV-$id",
                'round_off_amount' => in_array($id, [2, 7, 8, 9]) ? -0.32 : 0,
                'sync_date' => $id === 5 ? null : $timestamp,
                'updated_at' => $id === 6 ? '2026-01-02 12:00:00' : $timestamp,
                'deleted_at' => $id === 7 ? $timestamp : null,
            ]);
            DB::table('transaction_payments')->insert([
                'transaction_id' => $id, 'sync_date' => $id === 4 ? null : $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
        DB::table('transaction_sell_lines')->insert(['transaction_id' => 3, 'line_discount_amount' => 2]);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => 4, 'line_discount2_amount' => 1]);

        $ids = $history->invoke($controller, 2);
        $this->assertEqualsCanonicalizing([2, 3, 4], $ids);
        $select = static function (array $repairs) use ($controller, $pending) {
            return $pending->invoke($controller, 2, $repairs, false)->orderBy('id')->pluck('id')->all();
        };
        $this->assertSame([2, 3, 4, 5, 6], $select($ids));
        $this->assertSame([3, 4, 5, 6], $select([3]));
        $this->assertSame([4, 5, 6], $select([]));

        DB::table('transactions')->update(['sync_date' => '2026-01-03 12:00:00']);
        DB::table('transaction_payments')->update(['sync_date' => '2026-01-03 12:00:00']);
        $this->assertSame([], $select([]));
        DB::table('transaction_payments')->where('transaction_id', 2)->update(['updated_at' => '2026-01-04 12:00:00']);
        $this->assertSame([2], $select([]));
    }

    private function markSynced(array $responseData): void
    {
        $controller = (new ReflectionClass(OfflineSyncController::class))->newInstanceWithoutConstructor();
        $transactionUtil = new ReflectionProperty(OfflineSyncController::class, 'transactionUtil');
        $transactionUtil->setAccessible(true);
        $transactionUtil->setValue($controller, new TransactionUtil());

        $method = new ReflectionMethod(OfflineSyncController::class, 'markSyncedInBulk');
        $method->setAccessible(true);
        $method->invoke($controller, 2, $responseData);
    }
}
