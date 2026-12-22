<?php

namespace Tests\Unit;

use App\Contact;
use Tests\TestCase;

class PosCustomerNameTest extends TestCase
{
    /** @dataProvider customerNames */
    public function test_pos_customer_name(array $fields, string $expected): void
    {
        $contact = new Contact($fields);

        $this->assertSame($expected, $contact->pos_customer_name ?? '');
    }

    public static function customerNames(): array
    {
        return [
            'legacy business' => [
                ['entity_type' => null, 'name' => '', 'supplier_business_name' => 'walk-in'],
                'walk-in',
            ],
            'business with a contact person' => [
                ['entity_type' => 'business', 'name' => 'Alex', 'supplier_business_name' => 'A & B'],
                'A & B',
            ],
            'individual with a company' => [
                ['entity_type' => 'individual', 'name' => 'Alex', 'supplier_business_name' => 'A & B'],
                'Alex',
            ],
            'blank business name' => [
                ['entity_type' => 'business', 'name' => 'Alex', 'supplier_business_name' => '  '],
                'Alex',
            ],
            'only personal name components' => [
                ['first_name' => 'Alex', 'last_name' => 'Smith'],
                'Alex Smith',
            ],
        ];
    }
}
