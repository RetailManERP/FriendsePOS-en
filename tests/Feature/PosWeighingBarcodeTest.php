<?php

namespace Tests\Feature;

use App\Http\Controllers\SellPosController;
use App\Utils\ProductUtil;
use Tests\TestCase;

class PosWeighingBarcodeTest extends TestCase
{
    public function test_invalid_scale_labels_never_run_a_product_search(): void
    {
        $this->mock(ProductUtil::class)->shouldNotReceive('filterProduct');
        $controller = app(SellPosController::class);
        request()->setLaravelSession(session()->driver());
        session()->put('business.weighing_scale_setting', [
            'label_prefix' => '22',
            'product_sku_length' => '4',
            'qty_length' => '1',
            'qty_length_decimal' => '2',
        ]);

        foreach ([
            '22',             // Prefix alone
            '2220001',        // Missing weight
            '2200000012504',  // SKU becomes empty after removing padding
            '2220001000004',  // Zero weight
            '2220001012X04',  // Non-numeric weight
        ] as $code) {
            request()->query->set('weighing_scale_barcode', $code);
            $row = $controller->getProductRow('null', 3);

            $this->assertFalse($row['success'], $code);
            $this->assertTrue($row['invalid_weighing_barcode'], $code);
            $this->assertArrayNotHasKey('html_content', $row);
        }
    }
}
