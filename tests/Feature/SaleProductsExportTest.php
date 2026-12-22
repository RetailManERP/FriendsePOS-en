<?php

namespace Tests\Feature;

use App\Exports\SaleProductsExport;
use App\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class SaleProductsExportTest extends TestCase
{
    public function test_invoice_download_round_trips_through_the_import_reader(): void
    {
        config(['database.default' => 'sale_test', 'database.connections.sale_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE products (id INTEGER PRIMARY KEY, business_id INTEGER, sku TEXT, type TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE variations (id INTEGER PRIMARY KEY, product_id INTEGER, sub_sku TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE transaction_sell_lines (
            id INTEGER PRIMARY KEY, transaction_id INTEGER, product_id INTEGER, variation_id INTEGER,
            quantity NUMERIC, foc_quantity NUMERIC, unit_price_before_discount NUMERIC, unit_price NUMERIC,
            line_discount_type TEXT, line_discount_amount NUMERIC, line_discount2_amount NUMERIC,
            parent_sell_line_id INTEGER, deleted_at TEXT
        )');
        DB::table('products')->insert(['id' => 1, 'business_id' => 2, 'sku' => 'BASE', 'type' => 'variable']);
        DB::table('variations')->insert([
            ['id' => 1, 'product_id' => 1, 'sub_sku' => '000123'],
            ['id' => 2, 'product_id' => 1, 'sub_sku' => '=1+2'],
        ]);
        $line = [
            'transaction_id' => 7, 'product_id' => 1, 'variation_id' => 1, 'quantity' => 2.5,
            'unit_price_before_discount' => 200, 'unit_price' => 180,
            'line_discount_type' => 'percentage', 'line_discount_amount' => 10,
        ];
        DB::table('transaction_sell_lines')->insert($line);
        DB::table('transaction_sell_lines')->insert(['parent_sell_line_id' => 1] + $line);
        DB::table('transaction_sell_lines')->insert(['deleted_at' => '2026-02-23'] + $line);
        DB::table('transaction_sell_lines')->insert([
            'variation_id' => 2, 'quantity' => 3, 'foc_quantity' => 1,
            'line_discount_type' => 'fixed', 'line_discount_amount' => 20,
        ] + $line);

        $sale = new Transaction();
        $sale->setRawAttributes(['id' => 7, 'business_id' => 2, 'invoice_no' => 'SI/123', 'exchange_rate' => 2]);
        $response = (new SaleProductsExport())->download($sale);
        $this->assertStringContainsString('invoice-SI-123.xls', $response->headers->get('Content-Disposition'));
        ob_start();
        $response->sendContent();
        $bytes = ob_get_clean();
        $file = UploadedFile::fake()->createWithContent('invoice.xls', $bytes);
        $rows = Excel::toArray([], $file)[0];
        $this->assertCount(4, $rows);
        $this->assertSame(['SKU', 'Quantity', 'Unit Price', 'Discount Percent'], $rows[0]);
        $this->assertSame('000123', $rows[1][0]);
        $this->assertEquals(['000123', 2.5, 100, 10], $rows[1]);
        $this->assertEquals(['=1+2', 2, 90, 0], $rows[2]);
        $this->assertEquals(['=1+2', 1, 0, 0], $rows[3]);
    }
}
