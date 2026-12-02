<?php

namespace Tests\Unit;

use App\Utils\ProductUtil;
use Tests\TestCase;

class ProductUtilInvoiceTotalTest extends TestCase
{
    public function testInvoiceTotalRoundsEachLineToBusinessCurrencyPrecision(): void
    {
        session(['business.currency_precision' => 2]);

        $total = (new ProductUtil())->calculateInvoiceTotal([
            ['quantity' => 1, 'unit_price_inc_tax' => '10.005'],
            ['quantity' => 1, 'unit_price_inc_tax' => '10.005'],
            ['quantity' => 1, 'unit_price_inc_tax' => '10.005'],
        ], null);

        $this->assertEqualsWithDelta(30.03, $total['total_before_tax'], 0.00001);
        $this->assertEqualsWithDelta(30.03, $total['final_total'], 0.00001);
    }

    public function testInvoiceTotalAppliesSecondInvoiceDiscountBeforeTax(): void
    {
        session(['business.currency_precision' => 2]);

        $total = (new ProductUtil())->calculateInvoiceTotal(
            [
                ['quantity' => 2, 'unit_price_inc_tax' => '100'],
            ],
            null,
            ['discount_type' => 'percentage', 'discount_amount' => 10],
            true,
            ['discount_type' => 'fixed', 'discount_amount' => 15]
        );

        $this->assertEqualsWithDelta(200, $total['total_before_tax'], 0.00001);
        $this->assertEqualsWithDelta(20, $total['discount'], 0.00001);
        $this->assertEqualsWithDelta(15, $total['discount2'], 0.00001);
        $this->assertEqualsWithDelta(165, $total['final_total'], 0.00001);
    }

    public function testStockHistoryProfitExcludesSchemeRevenueButKeepsItsCost(): void
    {
        $util = new ProductUtil();
        $method = new \ReflectionMethod(ProductUtil::class, 'calculateSellHistoryAmounts');
        $method->setAccessible(true);

        $scheme_only = $method->invoke($util, 1, 1, 2000, 0, 500);
        $this->assertSame(0.0, $scheme_only['sell_total']);
        $this->assertSame(500.0, $scheme_only['cost_total']);
        $this->assertSame(1.0, $scheme_only['scheme_quantity']);
        $this->assertSame(-500.0, $scheme_only['sell_total'] - $scheme_only['cost_total']);

        $paid_and_scheme = $method->invoke($util, 3, 1, 100, 10, 60);
        $this->assertSame(200.0, $paid_and_scheme['sell_total']);
        $this->assertSame(180.0, $paid_and_scheme['cost_total']);
        $this->assertSame(20.0, $paid_and_scheme['tax_total']);
        $this->assertSame(1.0, $paid_and_scheme['scheme_quantity']);
        $this->assertSame(20.0, $paid_and_scheme['sell_total'] - $paid_and_scheme['cost_total']);

        $paid_only = $method->invoke($util, 1, 0, 100, 10, 60);
        $this->assertSame(0.0, $paid_only['scheme_quantity']);
    }

    public function testStockHistorySplitsSaleAndSchemeIntoConsecutiveMovements(): void
    {
        $util = new ProductUtil();
        $sale = [
            'type' => 'sell',
            'ref_no' => 'SI-1',
            'quantity_change' => -2.0,
            'scheme_quantity_change' => -1.0,
            'stock_before_scheme' => 9.0,
            'stock' => 8.0,
            'cost_price' => 3020.0,
            'cost_total' => 6040.0,
            'sell_price' => 3630.0,
            'sell_total' => 3630.0,
            'tax_total' => 100.0,
            'profit' => -2410.0,
            'total_profit' => -2410.0,
            'sell_secondary_unit_quantity' => 2.0,
        ];

        [$paid, $scheme] = $util->splitStockHistorySchemeQuantities([$sale]);

        $this->assertSame([-1.0, -1.0], [$paid['quantity_change'], $scheme['quantity_change']]);
        $this->assertSame([9.0, 8.0], [$paid['stock'], $scheme['stock']]);
        $this->assertSame(['SI-1', 'SI-1'], [$paid['ref_no'], $scheme['ref_no']]);
        $this->assertSame('SALE SCHEME', $scheme['display_type_label']);
        $this->assertSame([3020.0, 3020.0], [$paid['cost_total'], $scheme['cost_total']]);
        $this->assertSame([3630.0, 0], [$paid['sell_total'], $scheme['sell_total']]);
        $this->assertSame([100.0, 0], [$paid['tax_total'], $scheme['tax_total']]);
        $this->assertSame([610.0, -3020.0], [$paid['profit'], $scheme['profit']]);
        $this->assertSame([610.0, -2410.0], [$paid['total_profit'], $scheme['total_profit']]);
        $this->assertSame([2.0, 0], [$paid['sell_secondary_unit_quantity'], $scheme['sell_secondary_unit_quantity']]);

        $scheme_only = $util->splitStockHistorySchemeQuantities([array_replace($sale, ['quantity_change' => -1.0])]);
        $this->assertCount(1, $scheme_only);
        $this->assertSame('SALE SCHEME', $scheme_only[0]['display_type_label']);

        $paid_only = array_replace($sale, ['scheme_quantity_change' => 0.0]);
        $this->assertSame([$paid_only], $util->splitStockHistorySchemeQuantities([$paid_only]));
    }

    public function testStockHistorySplitsPaidAndSchemeReturnsWithoutChangingFinalStockOrProfit(): void
    {
        $util = new ProductUtil();
        $return = [
            'type' => 'sell_return',
            'type_label' => __('lang_v1.sell_return'),
            'ref_no' => 'SR-1',
            'quantity_change' => 2.0,
            'scheme_quantity_change' => 1.0,
            'stock_before_scheme' => 8.0,
            'stock' => 9.0,
            'cost_price' => 3020.0,
            'cost_total' => 6040.0,
            'sell_price' => 3630.0,
            'sell_total' => 3630.0,
            'tax_total' => -100.0,
            'profit' => 2410.0,
            'total_profit' => 610.0,
        ];

        [$paid, $scheme] = $util->splitStockHistorySchemeQuantities([$return]);

        $this->assertSame([1.0, 1.0], [$paid['quantity_change'], $scheme['quantity_change']]);
        $this->assertSame([8.0, 9.0], [$paid['stock'], $scheme['stock']]);
        $this->assertSame(['SR-1', 'SR-1'], [$paid['ref_no'], $scheme['ref_no']]);
        $this->assertSame('RETURN SCHEME', $scheme['display_type_label']);
        $this->assertSame([3020.0, 3020.0], [$paid['cost_total'], $scheme['cost_total']]);
        $this->assertSame([3630.0, 0], [$paid['sell_total'], $scheme['sell_total']]);
        $this->assertSame([-100.0, 0], [$paid['tax_total'], $scheme['tax_total']]);
        $this->assertSame([-610.0, 3020.0], [$paid['profit'], $scheme['profit']]);
        $this->assertSame([-2410.0, 610.0], [$paid['total_profit'], $scheme['total_profit']]);

        $scheme_only = array_replace($return, [
            'quantity_change' => 1.0,
            'cost_total' => 3020.0,
            'sell_price' => 0,
            'sell_total' => 0,
            'tax_total' => 0,
            'profit' => 3020.0,
        ]);
        $rows = $util->splitStockHistorySchemeQuantities([$scheme_only]);

        $this->assertCount(1, $rows);
        $this->assertSame('RETURN SCHEME', $rows[0]['display_type_label']);
        $this->assertSame(3020.0, $rows[0]['profit']);
        $this->assertSame(9.0, $rows[0]['stock']);
    }
}
