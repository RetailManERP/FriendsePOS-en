<?php

namespace Tests\Unit;

use App\Transaction;
use App\User;
use App\Utils\ContactUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Connector\Http\Controllers\Api\SellController;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class OfflineSaleTableLinkTest extends TestCase
{
    private SellController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'offline_table_test',
            'database.connections.offline_table_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::statement('CREATE TABLE business (id INTEGER PRIMARY KEY, sales_cmsn_agnt TEXT)');
        DB::statement('CREATE TABLE business_locations (id INTEGER PRIMARY KEY, business_id INTEGER)');
        DB::statement('CREATE TABLE contacts (id INTEGER PRIMARY KEY, business_id INTEGER, type TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE res_tables (id INTEGER PRIMARY KEY, business_id INTEGER, location_id INTEGER, name TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, location_id INTEGER, invoice_no TEXT,
            type TEXT, status TEXT, station_id TEXT, res_table_id INTEGER, final_total DECIMAL, deleted_at TEXT, updated_at TEXT)');

        DB::table('business')->insert(['id' => 119]);
        DB::table('business_locations')->insert(['id' => 130, 'business_id' => 119]);
        DB::table('contacts')->insert(['id' => 3, 'business_id' => 119, 'type' => 'customer']);
        DB::table('res_tables')->insert([
            ['id' => 1000, 'business_id' => 119, 'location_id' => 130, 'name' => 'A Table 2'],
            ['id' => 1018, 'business_id' => 119, 'location_id' => 130, 'name' => 'A Table 20'],
            ['id' => 1019, 'business_id' => 119, 'location_id' => 131, 'name' => 'Other location'],
        ]);
        $this->controller = (new ReflectionClass(SellController::class))->newInstanceWithoutConstructor();
        $contacts = \Mockery::mock(ContactUtil::class);
        $contacts->shouldReceive('getCustomerGroup')->andReturnNull();
        (new ReflectionProperty(SellController::class, 'contactUtil'))->setValue($this->controller, $contacts);
    }

    public function test_workstation_checkout_formats_its_saved_table_id_for_the_cloud_sale(): void
    {
        $this->assertEquals(1018, $this->formatCheckout($this->checkout(1018))['res_table_id']);
        $this->assertEquals(1000, $this->formatCheckout($this->checkout(1018) + ['table_id' => 1000])['res_table_id']);
        $this->assertNull($this->formatCheckout($this->checkout(null))['res_table_id']);
    }

    public function test_checkout_rejects_a_table_from_another_location(): void
    {
        $this->expectExceptionMessage('The table does not belong to the sale location.');
        $this->formatCheckout($this->checkout(1019));
    }

    public function test_workstation_field_uses_the_normal_table_permission_check(): void
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => 12, 'business_id' => 119]);
        $user->shouldReceive('hasRole')->with('Admin#119')->andReturn(false);
        $user->shouldReceive('getAllPermissions')->andReturn(collect());
        $this->actingAs($user);

        $response = $this->controller->store(new Request(['sells' => [$this->checkout(1018)]]));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Your role cannot access tables.', $response->getData(true)['message']);
    }

    public function test_retry_only_fills_a_blank_table_on_the_matching_workstation_invoice(): void
    {
        $sale = ['business_id' => 119, 'location_id' => 130, 'type' => 'sell', 'status' => 'final', 'final_total' => 750];
        DB::table('transactions')->insert([
            $sale + ['id' => 1, 'invoice_no' => 'POS01-1', 'station_id' => '01', 'res_table_id' => null],
            $sale + ['id' => 2, 'invoice_no' => 'POS01-2', 'station_id' => '01', 'res_table_id' => 1000],
            $sale + ['id' => 3, 'invoice_no' => 'POS02-1', 'station_id' => '02', 'res_table_id' => null],
        ]);
        $input = $this->formatCheckout($this->checkout(1018));
        $restore = new ReflectionMethod(SellController::class, 'restoreOfflineTableLink');
        foreach (Transaction::all() as $transaction) {
            $restore->invoke($this->controller, $transaction, $input);
        }

        $this->assertEquals([1 => 1018, 2 => 1000, 3 => null], DB::table('transactions')->orderBy('id')->pluck('res_table_id', 'id')->all());
        $this->assertEquals([750, 750, 750], DB::table('transactions')->orderBy('id')->pluck('final_total')->all());
    }

    private function checkout(?int $table): array
    {
        return ['business_id' => 119, 'location_id' => 130, 'contact_id' => 3, 'is_offline' => true,
            'station_id' => '01', 'status' => 'final', 'res_table_id' => $table];
    }

    private function formatCheckout(array $checkout): array
    {
        $normalize = new ReflectionMethod(SellController::class, 'normalizeOfflineTableId');
        $format = new ReflectionMethod(SellController::class, '__formatSellData');

        return $format->invoke($this->controller, $normalize->invoke($this->controller, $checkout));
    }
}
