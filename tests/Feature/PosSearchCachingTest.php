<?php

namespace Tests\Feature;

use App\Business;
use App\BusinessLocation;
use App\Product;
use App\User;
use App\Utils\BusinessUtil;
use App\Variation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosSearchCachingTest extends TestCase
{
    public function test_default_and_per_location_pos_settings_include_enable_search_caching()
    {
        $businessUtil = app(BusinessUtil::class);
        $defaults = $businessUtil->defaultPosSettings();

        $this->assertArrayHasKey('enable_search_caching', $defaults);
        $this->assertSame(0, $defaults['enable_search_caching']);
        $this->assertContains('enable_search_caching', Business::PER_LOCATION_POS_SETTINGS_KEYS);

        $normalized = $businessUtil->normalizePosSettings([
            10 => ['enable_search_caching' => 1],
            20 => ['enable_search_caching' => 0],
        ], 10, [10, 20]);

        $this->assertSame(1, $normalized[10]['enable_search_caching']);
        $this->assertSame(0, $normalized[20]['enable_search_caching']);
        $this->assertSame(1, $normalized['enable_search_caching']);
    }

    public function test_get_product_row_as_template_and_preindex_endpoint()
    {
        $user = User::first();
        if (!$user) {
            $this->markTestSkipped('No user record in local database.');
        }

        $location = BusinessLocation::where('business_id', $user->business_id)->first();
        if (!$location) {
            $this->markTestSkipped('No business location in local database.');
        }

        $variation = Variation::join('products as p', 'p.id', '=', 'variations.product_id')
            ->where('p.business_id', $user->business_id)
            ->where('p.is_inactive', 0)
            ->where('p.not_for_selling', 0)
            ->where('p.type', '!=', 'modifier')
            ->where('p.enable_sr_no', 0)
            ->where('p.enable_imei_no', 0)
            ->where('p.enable_booking_hourly', 0)
            ->whereNull('variations.deleted_at')
            ->whereNull('p.deleted_at')
            ->select('variations.*')
            ->first();

        if (!$variation) {
            $this->markTestSkipped('No eligible variation in local database.');
        }

        DB::beginTransaction();
        try {
            $business = Business::find($user->business_id);
            $posSettings = json_decode($business->pos_settings, true) ?: [];
            $posSettings['enable_search_caching'] = 1;
            $posSettings[$location->id]['enable_search_caching'] = 1;
            $business->pos_settings = json_encode($posSettings);
            $business->save();

            $this->actingAs($user)
                ->withSession([
                    'user.business_id' => $user->business_id,
                    'business.id' => $user->business_id,
                    'business.pos_settings' => $business->pos_settings,
                    'currency' => [
                        'symbol' => '$',
                        'precision' => 2,
                        'decimal_separator' => '.',
                        'thousand_separator' => ',',
                    ],
                ]);

            $rowResponse = $this->getJson('/sells/pos/get_product_row/' . $variation->id . '/' . $location->id . '?as_template=1&product_row=0');
            $rowResponse->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'is_template' => true,
                ]);

            $rowData = $rowResponse->json();
            $this->assertStringContainsString('__POS_ROW_INDEX__', $rowData['html_content']);
            $this->assertArrayHasKey('cache_meta', $rowData);
            $this->assertSame((int) $variation->id, $rowData['cache_meta']['variation_id']);

            $preindexResponse = $this->getJson('/sells/pos/search-cache/preindex?location_id=' . $location->id . '&offset=0&limit=10&force=1');
            $preindexResponse->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'enabled' => true,
                ]);

            $preindexData = $preindexResponse->json();
            $this->assertArrayHasKey('items', $preindexData);
            $this->assertArrayHasKey('cache_version', $preindexData);
            if (!empty($preindexData['items'])) {
                $firstItem = $preindexData['items'][0];
                $this->assertTrue($firstItem['is_template']);
                $this->assertStringContainsString('__POS_ROW_INDEX__', $firstItem['html_content']);
                $this->assertTrue($firstItem['cache_meta']['is_cacheable']);
            }

            $catalogResponse = $this->getJson('/sells/pos/search-cache/catalog?location_id=' . $location->id);
            $catalogResponse->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'enabled' => true,
                ]);
            $catalogData = $catalogResponse->json();
            $this->assertArrayHasKey('complete', $catalogData);
            $this->assertArrayHasKey('items', $catalogData);
            $this->assertNotEmpty($catalogData['items']);
        } finally {
            DB::rollBack();
        }
    }
}
