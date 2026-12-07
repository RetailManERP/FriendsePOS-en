<?php

namespace Tests\Feature;

use App\Business;
use App\BusinessLocation;
use App\BusinessLocationPayment;
use App\Exceptions\LocationLicenseExpiredException;
use App\InvoiceLayout;
use App\InvoiceScheme;
use App\Services\LocationLicenseGuard;
use App\Services\LocationLicenseService;
use App\Transaction;
use App\TransactionPayment;
use App\User;
use App\Utils\ModuleUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LocationLicenseActivationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        LocationLicenseService::clearCache();
        LocationLicenseGuard::$bypass = false;
    }

    protected function tearDown(): void
    {
        LocationLicenseService::clearCache();
        LocationLicenseGuard::$bypass = false;
        parent::tearDown();
    }

    private function createTestContext(int $locationCount = 1, int $userCount = 2, ?Carbon $subStart = null, ?Carbon $subEnd = null): array
    {
        $subStart = $subStart ?? Carbon::today()->subMonths(2);
        $subEnd = $subEnd ?? Carbon::today()->addMonths(10);

        $owner = User::create([
            'surname' => 'Mr',
            'first_name' => 'Test',
            'last_name' => 'Owner',
            'username' => 'loc_test_owner_' . uniqid(),
            'email' => 'owner_' . uniqid() . '@example.test',
            'password' => Hash::make('secret123'),
            'allow_login' => 1,
            'user_type' => 'user',
        ]);

        $currencyId = DB::table('currencies')->value('id') ?? 1;

        $business = Business::create([
            'name' => 'Test Business ' . uniqid(),
            'currency_id' => $currencyId,
            'owner_id' => $owner->id,
            'start_date' => $subStart->toDateString(),
            'accounting_method' => 'fifo',
            'is_active' => 1,
        ]);

        $owner->business_id = $business->id;
        $owner->save();

        $scheme = InvoiceScheme::create([
            'business_id' => $business->id,
            'name' => 'Default',
            'scheme_type' => 'blank',
            'is_default' => 1,
        ]);

        $layout = InvoiceLayout::create([
            'business_id' => $business->id,
            'name' => 'Default',
            'is_default' => 1,
            'design' => 'classic',
        ]);

        $package = Package::create([
            'name' => 'Test Pkg ' . uniqid(),
            'description' => 'Test',
            'location_count' => $locationCount,
            'user_count' => $userCount,
            'product_count' => 0,
            'invoice_count' => 0,
            'interval' => 'years',
            'interval_count' => 1,
            'trial_days' => 0,
            'price' => 100,
            'is_active' => 1,
            'created_by' => $owner->id,
        ]);

        $subscription = Subscription::create([
            'business_id' => $business->id,
            'package_id' => $package->id,
            'start_date' => $subStart->toDateString(),
            'end_date' => $subEnd->toDateString(),
            'trial_end_date' => $subStart->toDateString(),
            'package_price' => 100,
            'original_price' => 100,
            'status' => 'approved',
            'package_details' => [
                'location_count' => $locationCount,
                'user_count' => $userCount,
                'name' => $package->name,
                'accounting_module' => 1,
            ],
            'created_id' => $owner->id,
        ]);

        $loc1 = BusinessLocation::create([
            'business_id' => $business->id,
            'name' => 'Main Branch',
            'location_type' => 'location',
            'invoice_scheme_id' => $scheme->id,
            'invoice_layout_id' => $layout->id,
            'sale_invoice_layout_id' => $layout->id,
            'is_active' => 1,
        ]);
        app(LocationLicenseService::class)->applyLicenseState($loc1, LocationLicenseService::STATUS_ACTIVE, $subEnd, false, true);

        return compact('owner', 'business', 'scheme', 'layout', 'package', 'subscription', 'loc1');
    }

    public function test_prepaid_location_count_auto_approves_and_excess_requires_activation()
    {
        DB::beginTransaction();
        try {
            $ctx = $this->createTestContext(2, 4);
            $service = app(LocationLicenseService::class);

            // 2nd location fits inside location_count = 2 -> auto-approved with subscription end_date
            $state2 = $service->determineInitialStateForNewLocation($ctx['business']->id);
            $this->assertSame(LocationLicenseService::STATUS_ACTIVE, $state2['status']);
            $this->assertFalse($state2['is_addon']);

            $loc2 = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Branch 2',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($loc2, $state2['status'], $state2['expiry'], $state2['is_addon'], true);

            // 3rd location exceeds location_count = 2 -> activation_needed
            $state3 = $service->determineInitialStateForNewLocation($ctx['business']->id);
            $this->assertSame(LocationLicenseService::STATUS_ACTIVATION_NEEDED, $state3['status']);
            $this->assertTrue($state3['is_addon']);
            $this->assertNull($state3['expiry']);

            // Passing excludeLocationId excludes the newly created row from coveredCount
            $loc2->activation_status = LocationLicenseService::STATUS_ACTIVE;
            $state2Excluded = $service->determineInitialStateForNewLocation($ctx['business']->id, $loc2->id);
            $this->assertSame(LocationLicenseService::STATUS_ACTIVE, $state2Excluded['status']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_backfilled_addon_locations_count_against_package_limit_and_post_approval_does_not_auto_approve_next()
    {
        DB::beginTransaction();
        try {
            // Package has location_count = 5, business already has 1 primary + 3 backfilled is_addon_location=1 (total 4)
            $ctx = $this->createTestContext(5, 10);
            $service = app(LocationLicenseService::class);

            for ($i = 2; $i <= 4; $i++) {
                $addon = BusinessLocation::create([
                    'business_id' => $ctx['business']->id,
                    'name' => 'Backfilled Branch ' . $i,
                    'location_type' => 'location',
                    'invoice_scheme_id' => $ctx['scheme']->id,
                    'invoice_layout_id' => $ctx['layout']->id,
                    'is_active' => 1,
                ]);
                $service->applyLicenseState($addon, LocationLicenseService::STATUS_ACTIVE, Carbon::today()->addMonths(6), true, true);
            }

            // 5th location fits inside location_count = 5 -> auto-approved
            $state5 = $service->determineInitialStateForNewLocation($ctx['business']->id);
            $this->assertSame(LocationLicenseService::STATUS_ACTIVE, $state5['status']);

            $loc5 = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Branch 5',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($loc5, $state5['status'], $state5['expiry'], $state5['is_addon'], true);

            // 6th location exceeds location_count = 5 -> activation_needed
            $state6 = $service->determineInitialStateForNewLocation($ctx['business']->id);
            $this->assertSame(LocationLicenseService::STATUS_ACTIVATION_NEEDED, $state6['status']);
            $this->assertTrue($state6['is_addon']);

            $loc6 = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Branch 6',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($loc6, $state6['status'], $state6['expiry'], $state6['is_addon'], true);

            // Approve loc6 -> increments location_count from 5 to 6, and loc6 becomes active.
            // A 7th location must STILL require activation_needed (not auto-approved).
            $service->approveLocation($loc6, [
                'amount' => '10000',
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateTimeString(),
            ], $ctx['owner']->id);

            $state7 = $service->determineInitialStateForNewLocation($ctx['business']->id);
            $this->assertSame(LocationLicenseService::STATUS_ACTIVATION_NEEDED, $state7['status']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_superadmin_approval_encrypts_payment_increments_quota_once_and_sets_one_year_expiry()
    {
        DB::beginTransaction();
        try {
            $ctx = $this->createTestContext(1, 2);
            $service = app(LocationLicenseService::class);

            $loc2 = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Addon Branch',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($loc2, LocationLicenseService::STATUS_ACTIVATION_NEEDED, null, true, true);

            $payment = $service->approveLocation($loc2, [
                'amount' => '25000',
                'payment_method' => 'Meezan Bank Transfer',
                'payment_date' => '2026-12-05 18:00:00',
                'notes' => 'Secret Ref #9988',
            ], $ctx['owner']->id);

            $loc2->refresh();
            $ctx['subscription']->refresh();
            $ctx['package']->refresh();

            // 1 year expiry & active status
            $this->assertSame(LocationLicenseService::STATUS_ACTIVE, $service->getEffectiveStatus($loc2));
            $this->assertSame(Carbon::today()->addYear()->toDateString(), $loc2->license_expiry_date);
            $this->assertTrue((bool) $loc2->quota_incremented);

            // Encrypted in raw DB, decrypted on Eloquent model
            $rawRow = DB::table('business_location_payments')->where('id', $payment->id)->first();
            $this->assertStringNotContainsString('25000', $rawRow->amount);
            $this->assertStringNotContainsString('Meezan Bank Transfer', $rawRow->payment_method);
            $this->assertStringNotContainsString('Secret Ref #9988', $rawRow->notes);

            $this->assertSame('25000', $payment->amount);
            $this->assertSame('Meezan Bank Transfer', $payment->payment_method);
            $this->assertSame('Secret Ref #9988', $payment->notes);

            // Subscription incremented (+1 location, +2 users), shared Package untouched
            $this->assertSame(2, (int) $ctx['subscription']->package_details['location_count']);
            $this->assertSame(4, (int) $ctx['subscription']->package_details['user_count']);
            $this->assertSame(1, (int) $ctx['package']->location_count);
            $this->assertSame(2, (int) $ctx['package']->user_count);

            // Renewal does NOT double-increment quota, and extends expiry by +1 year
            $service->approveLocation($loc2, [
                'amount' => '25000',
                'payment_method' => 'Cash',
                'payment_date' => '2027-12-05 18:00:00',
                'notes' => 'Year 2 renewal',
            ], $ctx['owner']->id);

            $loc2->refresh();
            $ctx['subscription']->refresh();
            $this->assertSame(2, (int) $ctx['subscription']->package_details['location_count']);
            $this->assertSame(4, (int) $ctx['subscription']->package_details['user_count']);
            $this->assertSame(Carbon::today()->addYears(2)->toDateString(), $loc2->license_expiry_date);
        } finally {
            DB::rollBack();
        }
    }

    public function test_tampering_or_cross_row_copy_paste_of_license_payload_fails_closed()
    {
        DB::beginTransaction();
        try {
            $ctx = $this->createTestContext(2, 4);
            $service = app(LocationLicenseService::class);

            $loc2 = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Branch 2',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($loc2, LocationLicenseService::STATUS_ACTIVATION_NEEDED, null, true, true);

            // Copy loc1's valid signed payload onto loc2 in DB directly
            DB::table('business_locations')
                ->where('id', $loc2->id)
                ->update([
                    'license_payload' => $ctx['loc1']->license_payload,
                    'activation_status' => 'active',
                    'license_expiry_date' => '2099-12-31',
                ]);

            $loc2->refresh();
            $this->assertFalse($service->isLocationLicensed($loc2));
            $this->assertSame(LocationLicenseService::STATUS_EXPIRED, $service->getEffectiveStatus($loc2));
        } finally {
            DB::rollBack();
        }
    }

    public function test_expired_base_sub_keeps_working_with_active_location_and_blocks_expired_location_writes()
    {
        DB::beginTransaction();
        try {
            // Base subscription expired yesterday
            $ctx = $this->createTestContext(
                2,
                4,
                Carbon::today()->subYear(),
                Carbon::yesterday()
            );
            $service = app(LocationLicenseService::class);
            $moduleUtil = app(ModuleUtil::class);

            // Loc1 is expired
            $service->applyLicenseState($ctx['loc1'], LocationLicenseService::STATUS_ACTIVE, Carbon::yesterday(), false, true);

            // Loc2 is valid for 6 more months
            $loc2 = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'June Branch',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($loc2, LocationLicenseService::STATUS_ACTIVE, Carbon::today()->addMonths(6), true, true);

            $this->actingAs($ctx['owner']);
            $this->assertTrue($moduleUtil->isSubscribed($ctx['business']->id));
            $this->assertTrue($moduleUtil->hasThePermissionInSubscription($ctx['business']->id, 'accounting_module'));

            // Dropdown hides expired Loc1 by default, includes it for Reports ($include_expired = true)
            Permission::findOrCreate('access_all_locations');
            $ctx['owner']->givePermissionTo('access_all_locations');

            $createDropdown = BusinessLocation::forDropdown($ctx['business']->id, false, false, true, false, false);
            $this->assertFalse($createDropdown->has($ctx['loc1']->id));
            $this->assertTrue($createDropdown->has($loc2->id));

            $reportDropdown = BusinessLocation::forDropdown($ctx['business']->id, false, false, true, false, true);
            $this->assertTrue($reportDropdown->has($ctx['loc1']->id));
            $this->assertTrue($reportDropdown->has($loc2->id));

            // Write guard blocks creating a transaction on expired Loc1
            $blocked = false;
            try {
                Transaction::create([
                    'business_id' => $ctx['business']->id,
                    'location_id' => $ctx['loc1']->id,
                    'type' => 'sell',
                    'status' => 'final',
                    'transaction_date' => now(),
                    'created_by' => $ctx['owner']->id,
                ]);
            } catch (LocationLicenseExpiredException $e) {
                $blocked = true;
            }
            $this->assertTrue($blocked, 'Expected LocationLicenseExpiredException on expired location.');

            // Creating a transaction on active Loc2 succeeds
            $tx2 = Transaction::create([
                'business_id' => $ctx['business']->id,
                'location_id' => $loc2->id,
                'type' => 'sell',
                'status' => 'final',
                'transaction_date' => now(),
                'created_by' => $ctx['owner']->id,
            ]);
            $this->assertNotNull($tx2->id);

            // Seed a historical transaction on Loc1 bypassing guard, then verify edit/delete/payment are blocked
            $historicalTx = LocationLicenseGuard::withoutGuard(function () use ($ctx) {
                return Transaction::create([
                    'business_id' => $ctx['business']->id,
                    'location_id' => $ctx['loc1']->id,
                    'type' => 'sell',
                    'status' => 'final',
                    'transaction_date' => now()->subDays(10),
                    'created_by' => $ctx['owner']->id,
                ]);
            });

            $editBlocked = false;
            try {
                $historicalTx->additional_notes = 'Tampered';
                $historicalTx->save();
            } catch (LocationLicenseExpiredException $e) {
                $editBlocked = true;
            }
            $this->assertTrue($editBlocked, 'Editing historical transaction on expired location must be blocked.');

            $deleteBlocked = false;
            try {
                $historicalTx->delete();
            } catch (LocationLicenseExpiredException $e) {
                $deleteBlocked = true;
            }
            $this->assertTrue($deleteBlocked, 'Deleting historical transaction on expired location must be blocked.');

            $paymentBlocked = false;
            try {
                TransactionPayment::create([
                    'transaction_id' => $historicalTx->id,
                    'business_id' => $ctx['business']->id,
                    'amount' => 50,
                    'method' => 'cash',
                    'paid_on' => now(),
                    'created_by' => $ctx['owner']->id,
                ]);
            } catch (LocationLicenseExpiredException $e) {
                $paymentBlocked = true;
            }
            $this->assertTrue($paymentBlocked, 'Adding payment to historical transaction on expired location must be blocked.');
        } finally {
            DB::rollBack();
        }
    }

    public function test_remove_guard_and_superadmin_invoice_access()
    {
        DB::beginTransaction();
        try {
            $ctx = $this->createTestContext(1, 2);
            $service = app(LocationLicenseService::class);

            $unusedLoc = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Unused Branch',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $this->assertTrue($service->canRemoveLocation($unusedLoc)['can_remove']);

            $usedLoc = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Used Branch',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($usedLoc, LocationLicenseService::STATUS_ACTIVE, Carbon::today()->addYear(), true, true);
            $payment = $service->approveLocation($usedLoc, [
                'amount' => '12000',
                'payment_method' => 'Bank',
                'payment_date' => '2026-12-05 18:00:00',
                'notes' => 'Invoice check',
            ], $ctx['owner']->id);

            Transaction::create([
                'business_id' => $ctx['business']->id,
                'location_id' => $usedLoc->id,
                'type' => 'sell',
                'status' => 'final',
                'transaction_date' => now(),
                'created_by' => $ctx['owner']->id,
            ]);

            $this->assertFalse($service->canRemoveLocation($usedLoc)['can_remove']);
            $service->removeLocation($unusedLoc);
            $this->assertNull(BusinessLocation::find($unusedLoc->id));

            // Non-superadmin gets 403 on invoice print; Superadmin gets 200 with decrypted details
            $this->actingAs($ctx['owner'])
                ->get(route('superadmin.location.payment.invoice', [$payment->id]))
                ->assertStatus(403);

            Permission::findOrCreate('superadmin');
            $ctx['owner']->givePermissionTo('superadmin');
            config(['constants.administrator_usernames' => $ctx['owner']->username]);

            $this->actingAs($ctx['owner'])
                ->get(route('superadmin.location.payment.invoice', [$payment->id]))
                ->assertStatus(200)
                ->assertSee('12,000.00')
                ->assertSee('Invoice check');
        } finally {
            DB::rollBack();
        }
    }

    public function test_backfill_calculates_anniversary_for_old_multi_year_addon_locations()
    {
        DB::beginTransaction();
        try {
            $ctx = $this->createTestContext(2, 4, Carbon::today()->subMonths(2), Carbon::today()->addMonths(10));
            $service = app(LocationLicenseService::class);

            $oldAddon = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Old Addon Branch',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            DB::table('business_locations')->where('id', $oldAddon->id)->update([
                'created_at' => Carbon::today()->subYears(2)->addMonths(3)->toDateTimeString(),
                'license_payload' => null,
            ]);

            $service->backfillBusinessLocations($ctx['business']->id, true);
            $oldAddon->refresh();

            $verifiedExpiry = $service->getVerifiedExpiryDate($oldAddon);
            $this->assertNotNull($verifiedExpiry);
            $this->assertTrue($verifiedExpiry->gte(Carbon::today()));
            $this->assertSame(LocationLicenseService::STATUS_ACTIVE, $service->getEffectiveStatus($oldAddon));
        } finally {
            DB::rollBack();
        }
    }

    public function test_superadmin_revoke_blocks_location_writes_hides_from_dropdown_keeps_reports_and_prevents_free_slot_bypass()
    {
        DB::beginTransaction();
        try {
            $ctx = $this->createTestContext(2, 4);
            $service = app(LocationLicenseService::class);

            $loc2 = BusinessLocation::create([
                'business_id' => $ctx['business']->id,
                'name' => 'Revocable Branch',
                'location_type' => 'location',
                'invoice_scheme_id' => $ctx['scheme']->id,
                'invoice_layout_id' => $ctx['layout']->id,
                'is_active' => 1,
            ]);
            $service->applyLicenseState($loc2, LocationLicenseService::STATUS_ACTIVE, Carbon::today()->addYear(), false, true);

            // Non-superadmin cannot hit revoke route
            $this->actingAs($ctx['owner'])
                ->postJson(route('superadmin.location.revoke', [$loc2->id]), ['reason' => 'Unauthorized'])
                ->assertStatus(403);

            // Superadmin revokes loc2 via HTTP route
            Permission::findOrCreate('superadmin');
            $ctx['owner']->givePermissionTo('superadmin');
            config(['constants.administrator_usernames' => $ctx['owner']->username]);

            $this->actingAs($ctx['owner'])
                ->postJson(route('superadmin.location.revoke', [$loc2->id]), ['reason' => 'Non-payment'])
                ->assertStatus(200)
                ->assertJson(['success' => true]);

            $loc2->refresh();
            $this->assertSame(LocationLicenseService::STATUS_REVOKED, $service->getEffectiveStatus($loc2));
            $this->assertNull($loc2->license_expiry_date);
            $this->assertFalse($service->isLocationLicensed($loc2));
            $this->assertSame('Non-payment', $loc2->activation_rejected_reason);

            // Encrypted revocation audit entry recorded
            $audit = BusinessLocationPayment::where('location_id', $loc2->id)
                ->where('action_type', 'revocation')
                ->where('status', 'revoked')
                ->first();
            $this->assertNotNull($audit);
            $this->assertSame('Non-payment', $audit->notes);

            // Dropdown hides revoked location by default, keeps it in Reports ($include_expired = true)
            Permission::findOrCreate('access_all_locations');
            $ctx['owner']->givePermissionTo('access_all_locations');

            $createDropdown = BusinessLocation::forDropdown($ctx['business']->id, false, false, true, false, false);
            $this->assertTrue($createDropdown->has($ctx['loc1']->id));
            $this->assertFalse($createDropdown->has($loc2->id));

            $reportDropdown = BusinessLocation::forDropdown($ctx['business']->id, false, false, true, false, true);
            $this->assertTrue($reportDropdown->has($loc2->id));

            // Write guard blocks transactions on revoked location for regular business user
            $regularUser = User::create([
                'surname' => 'Ms',
                'first_name' => 'Cashier',
                'last_name' => 'User',
                'username' => 'cashier_' . uniqid(),
                'email' => 'cashier_' . uniqid() . '@example.test',
                'password' => Hash::make('secret123'),
                'business_id' => $ctx['business']->id,
                'allow_login' => 1,
                'user_type' => 'user',
            ]);
            $this->actingAs($regularUser);

            $blocked = false;
            try {
                Transaction::create([
                    'business_id' => $ctx['business']->id,
                    'location_id' => $loc2->id,
                    'type' => 'sell',
                    'status' => 'final',
                    'transaction_date' => now(),
                    'created_by' => $regularUser->id,
                ]);
            } catch (LocationLicenseExpiredException $e) {
                $blocked = true;
            }
            $this->assertTrue($blocked, 'Expected LocationLicenseExpiredException on revoked location.');

            // Revoked location still counts as an occupied slot so user cannot bypass via creating a 3rd auto-approved location
            $state3 = $service->determineInitialStateForNewLocation($ctx['business']->id);
            $this->assertSame(LocationLicenseService::STATUS_ACTIVATION_NEEDED, $state3['status']);

            // Re-approving later restores active status for +1 year
            $service->approveLocation($loc2, [
                'amount' => '15000',
                'payment_method' => 'Bank Transfer',
                'payment_date' => now()->toDateTimeString(),
                'notes' => 'Re-activated',
            ], $ctx['owner']->id);
            $loc2->refresh();
            $this->assertSame(LocationLicenseService::STATUS_ACTIVE, $service->getEffectiveStatus($loc2));
            $this->assertSame(Carbon::today()->addYear()->toDateString(), $loc2->license_expiry_date);
        } finally {
            DB::rollBack();
        }
    }
}
