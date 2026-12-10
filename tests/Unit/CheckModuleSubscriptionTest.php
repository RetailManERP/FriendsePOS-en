<?php

namespace Tests\Unit;

use App\Http\Middleware\CheckModuleSubscription;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CheckModuleSubscriptionTest extends TestCase
{
    public function test_license_only_access_without_an_encoded_license(): void
    {
        $moduleUtil = Mockery::mock(ModuleUtil::class)->makePartial();
        $moduleUtil->shouldReceive('getPackageDetailsFromLicense')->once()->andReturnNull();
        $moduleUtil->shouldNotReceive('hasThePermissionInSubscription');

        $response = (new CheckModuleSubscription($moduleUtil))
            ->handle($this->settingsRequest(), fn () => 'allowed', 'aiassistance_module', 'license-only');

        $this->assertSame('allowed', $response);
    }

    public function test_license_only_access_denies_an_encoded_license_without_the_module(): void
    {
        $moduleUtil = Mockery::mock(ModuleUtil::class)->makePartial();
        $moduleUtil->shouldReceive('getPackageDetailsFromLicense')->andReturn([]);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Your license does not include access to this module.');

        (new CheckModuleSubscription($moduleUtil))
            ->handle($this->settingsRequest(), fn () => $this->fail('Denied request reached the settings handler'), 'aiassistance_module', 'license-only');
    }

    public function test_license_only_access_allows_an_encoded_license_with_the_module(): void
    {
        $moduleUtil = Mockery::mock(ModuleUtil::class)->makePartial();
        $moduleUtil->shouldReceive('getPackageDetailsFromLicense')->andReturn(['aiassistance_module' => 1]);

        $response = (new CheckModuleSubscription($moduleUtil))
            ->handle($this->settingsRequest(), fn () => 'allowed', 'aiassistance_module', 'license-only');

        $this->assertSame('allowed', $response);
    }

    private function settingsRequest(): Request
    {
        $request = Request::create('/aiassistance/settings');
        $session = new Store('testing', new ArraySessionHandler(120));
        $session->put('user.business_id', 3);
        $request->setLaravelSession($session);

        return $request;
    }
}
