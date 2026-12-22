<?php

namespace Tests\Unit;

use App\Utils\Util;
use Carbon\Carbon;
use Tests\TestCase;

class WorkstationCashRegisterNumberTest extends TestCase
{
    public function test_workstation_cash_register_number_includes_location_and_station(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22'));
        config(['constants.is_offline' => true, 'constants.location_id' => '01', 'constants.station_id' => '01', 'constants.invoice_scheme_separator' => '-']);
        $util = new class extends Util {
            protected function resolveLocationId($business_id = null, $location_id = null) { return null; }
            protected function getReferenceNumberFormat($business_id = null, $location_id = null) { return 'year'; }
        };

        try {
            $this->assertSame('CR01012026-000002', $util->generateReferenceNumber('cash_register', 2, null, 'CR'));
            config(['constants.station_id' => '02']);
            $this->assertSame('CR01022026-000002', $util->generateReferenceNumber('cash_register', 2, null, 'CR'));
            config(['constants.is_offline' => false]);
            $this->assertSame('CR2026-0002', $util->generateReferenceNumber('cash_register', 2, null, 'CR'));
            config(['constants.is_offline' => true]);
            config(['constants.station_id' => '']);
            $this->expectException(\RuntimeException::class);
            $util->generateReferenceNumber('cash_register', 2, null, 'CR');
        } finally {
            Carbon::setTestNow();
        }
    }
}
