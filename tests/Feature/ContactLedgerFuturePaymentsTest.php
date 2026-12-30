<?php

namespace Tests\Feature;

use App\Contact;
use App\Exports\LedgerExport;
use App\Http\Controllers\ContactController;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ContactLedgerFuturePaymentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::unprepared("
            CREATE TABLE business_locations (id INTEGER PRIMARY KEY);
            CREATE TABLE transactions (id INTEGER PRIMARY KEY, business_id INTEGER, location_id INTEGER,
                type TEXT, invoice_no TEXT, ref_no TEXT, fbr_di_status TEXT, deleted_at TEXT);
            CREATE TABLE transaction_payments (id INTEGER PRIMARY KEY, business_id INTEGER DEFAULT 1,
                location_id INTEGER, transaction_id INTEGER, payment_for INTEGER DEFAULT 10, payment_to INTEGER,
                payment_ref_no TEXT, method TEXT DEFAULT 'cash', sub_method TEXT, cheque_number TEXT,
                created_at TEXT DEFAULT '2026-12-01', paid_on TEXT DEFAULT '2027-01-01 15:00:00',
                parent_id INTEGER, is_return INTEGER DEFAULT 0, amount REAL DEFAULT 100, deleted_at TEXT);
            INSERT INTO transactions VALUES
                (1,1,2,'sell','INV-1',NULL,NULL,NULL),
                (2,1,2,'sell','INV-2',NULL,'cancelled',NULL),
                (3,1,2,'sell','INV-3',NULL,NULL,'2026-12-01'),
                (4,9,2,'sell','INV-4',NULL,NULL,NULL);
        ");
        request()->setLaravelSession(session()->driver());
        session(['user.business_id' => 1, 'business.time_zone' => 'Asia/Karachi', 'business.date_format' => 'd/m/Y',
            'currency' => ['symbol' => 'Rs', 'thousand_separator' => ',', 'decimal_separator' => '.']]);
        $this->actingAs(new class extends User {
            public function permitted_locations($business_id = null) { return [2, 3]; }
        });
        $this->travelTo(Carbon::parse('2026-12-31 18:59:59', 'UTC'));
    }

    public function test_future_payments_use_business_midnight_independently_of_statement_dates(): void
    {
        request()->merge(['end_date' => '2026-12-01']);
        DB::unprepared("
            INSERT INTO transaction_payments (id, location_id, paid_on, method) VALUES
                (1,2,'2026-12-31 23:59:59','cash'), (2,2,'2027-01-01 00:00:00','card'),
                (3,3,'2027-01-02 14:00:00','cheque'), (4,2,NULL,'cash');
        ");
        $util = app(TransactionUtil::class);
        $this->assertSame([2, 3], $util->getLedgerFuturePayments(10)->pluck('id')->all());
        $this->travelTo(Carbon::parse('2026-12-31 19:00:00', 'UTC'));
        $this->assertSame([3], $util->getLedgerFuturePayments(10)->pluck('id')->all());
        $this->travelTo(Carbon::parse('2027-01-01 19:00:00', 'UTC'));
        $this->assertTrue($util->getLedgerFuturePayments(10)->isEmpty());
    }

    public function test_only_permitted_contact_payments_are_shown_without_counting_allocations_twice(): void
    {
        DB::unprepared("
            INSERT INTO transaction_payments (id, transaction_id, location_id) VALUES
                (1,1,NULL), (2,2,2), (3,3,2), (4,4,2), (5,99,2), (6,NULL,4);
            INSERT INTO transaction_payments (id, location_id, business_id, payment_for, payment_to) VALUES
                (7,2,9,10,NULL), (8,2,1,11,NULL), (9,3,1,11,10);
            INSERT INTO transaction_payments (id, location_id, parent_id, deleted_at) VALUES
                (10,2,1,NULL), (11,2,NULL,'2026-12-30');
        ");
        $util = app(TransactionUtil::class);
        $this->assertSame([1, 9], $util->getLedgerFuturePayments(10)->pluck('id')->all());
        $this->assertSame([1], $util->getLedgerFuturePayments(10, 2)->pluck('id')->all());
        $this->assertTrue($util->getLedgerFuturePayments(10, 4)->isEmpty());
    }

    public function test_print_filters_only_hide_the_table_when_selected(): void
    {
        $controller = (new \ReflectionClass(ContactController::class))->newInstanceWithoutConstructor();
        $filters = new \ReflectionMethod($controller, 'getContactPrintFilters');
        foreach (['false' => false, 'true' => true, '0' => false, '1' => true] as $value => $hidden) {
            $request = new Request(['hide_future_payments' => $value, 'hide_clearing' => 'true']);
            $this->assertSame($hidden, $filters->invoke($controller, $request)['hide_future_payments']);
        }
        $this->assertFalse($filters->invoke($controller, new Request())['hide_future_payments']);
    }

    public static function emailLedgerFormats(): array
    {
        return array_map(fn ($number) => ['format_'.$number], range(1, 6));
    }

    /** @dataProvider emailLedgerFormats */
    public function test_send_ledger_modal_preselects_the_visible_format_and_preserves_footer_visibility(string $format): void
    {
        $contact = new Contact();
        $contact->id = 10;
        $offerClearing = in_array($format, ['format_2', 'format_3', 'format_4'], true);
        foreach (['false' => '0', 'true' => '1'] as $selection => $expected) {
            request()->merge(['hide_future_payments' => $selection]);
            $html = view('notification.show_template', [
                'notification_template' => [
                    'template_for' => 'send_ledger', 'subject' => 'Ledger', 'email_body' => '',
                    'cc' => '', 'bcc' => '',
                ],
                'template_name' => 'Send Ledger', 'tags' => [], 'contact' => $contact,
                'ledger_format' => $format, 'location_id' => 2,
                'offer_clearing_choice' => $offerClearing, 'hide_clearing' => $selection === 'false',
                'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
            ])->render();
            $dom = new \DOMDocument();
            $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $options = '//form[@id="send_notification_form"]//select[@name="ledger_format"]/option';
            $this->assertSame(6, $xpath->query($options)->length);
            $this->assertSame($format, $xpath->evaluate('string('.$options.'[@selected]/@value)'));
            $this->assertStringContainsString('name="hide_future_payments" value="'.$expected.'"', $html);
            $this->assertSame(1, substr_count($html, 'name="hide_future_payments"'));
            $clearing = $xpath->query('//form[@id="send_notification_form"]//input[@name="hide_clearing"]');
            $this->assertSame(1, $clearing->length);
            $field = $clearing->item(0);
            $this->assertSame($offerClearing ? 'checkbox' : 'hidden', $field->getAttribute('type'));
            $this->assertSame($selection === 'false', $offerClearing
                ? $field->hasAttribute('checked')
                : $field->getAttribute('value') === '1');
        }
    }

    public function test_clearing_in_ledger_emails_uses_the_cheque_posting_setting(): void
    {
        $this->assertFalse(BusinessUtil::ledgerClearingEnabled([]));
        $this->assertFalse(BusinessUtil::ledgerClearingEnabled(['cheque_posting_ledger' => 'issue_date']));
        foreach (['posting_date', 'clearance_date'] as $mode) {
            $this->assertTrue(BusinessUtil::ledgerClearingEnabled(['cheque_posting_ledger' => $mode]));
        }
    }

    public function test_email_clearing_table_shows_cheque_details_and_a_separate_total_without_controls(): void
    {
        $html = view('contact.cheque_clearance_report', [
            'for_pdf' => true, 'for_email' => true, 'business_locations' => [2 => 'North', 3 => 'South'],
            'clearing_details' => collect([(object) [
                'payment_ref_no' => 'PAY-1', 'paid_on' => '2026-12-01', 'contact_id' => 'C-1',
                'contact' => 'Shop & Co', 'invoice_no' => 'INV-2', 'cheque_number' => '001234',
                'amount' => 1250, 'location' => 'North', 'clearance_date' => '2027-01-05', 'status' => 'pending',
            ]]),
        ])->render();
        foreach (['Clearing Details', 'PAY-1', 'INV-2', '001234', '05/01/2027', 'North', 'Pending', 'Rs 1,250.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertSame(2, substr_count($html, '1,250.00'));
        foreach (['Hide Clearing Details', 'data-href=', 'update_pdc_payment_status', '<input'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
    }

    public function test_no_table_is_built_when_the_location_has_no_future_payments(): void
    {
        DB::unprepared('INSERT INTO transaction_payments (id, location_id) VALUES (1, 2)');
        $contact = new Contact();
        $contact->id = 10;
        $this->assertSame([], app(TransactionUtil::class)->getLedgerFuturePaymentsTable($contact, 3, null));
    }

    private function futureTable(): array
    {
        DB::unprepared("
            INSERT INTO transaction_payments (id, transaction_id, payment_ref_no, method, sub_method, amount, is_return)
                VALUES (1,1,'REF-1','contact','cash',100,0), (2,1,'REF-1','cash',NULL,15,1);
        ");
        $contact = new Contact(['entity_type' => 'business', 'supplier_business_name' => 'Shop & Co']);
        $contact->id = 10;
        $contact->contact_id = '0001';
        $util = $this->partialMock(TransactionUtil::class);
        $util->shouldReceive('payment_types')->andReturn(['contact' => 'Contact', 'cash' => 'Cash']);

        return $util->getLedgerFuturePaymentsTable($contact, null, null, [2 => 'North', 3 => 'South']);
    }

    public function test_footer_shows_dates_references_and_payment_total_less_change(): void
    {
        $table = $this->futureTable();
        $html = view('contact.partials.ledger_future_payments', ['table' => $table, 'for_output' => false])->render();
        foreach (['Future Payments', 'Hide Future Payments', 'REF-1', 'INV-1', '01/12/2026', '01/01/2027',
            'Shop &amp; Co', 'North', '(Cash)', '-15.00', '85.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('South', $html);
        $this->assertStringContainsString('data-href=', $html);

        $print = view('contact.partials.ledger_future_payments', ['table' => $table, 'for_output' => true])->render();
        foreach (['Future Payments', 'REF-1', 'INV-1', 'Shop &amp; Co', '01/01/2027', '(Cash)', '-15.00', '85.00'] as $text) {
            $this->assertStringContainsString($text, $print);
        }
        foreach (['Hide Future Payments', 'data-href=', 'no-print', '<button', '<input'] as $text) {
            $this->assertStringNotContainsString($text, $print);
        }
    }

    public function test_excel_footer_keeps_text_and_amounts_separate_from_the_statement(): void
    {
        $table = $this->futureTable();
        $table['rows'][0]['cells']['contact_name'] = '=1+2';
        $sheet = (new Spreadsheet())->getActiveSheet();
        $sheet->setCellValue('A1', 'Ledger');
        $sheet->setCellValue('I2', 987);
        $export = (new \ReflectionClass(LedgerExport::class))->newInstanceWithoutConstructor();
        (new \ReflectionMethod($export, 'appendFuturePayments'))->invoke($export, $sheet, $table);
        $this->assertSame(987, $sheet->getCell('I2')->getValue());
        $this->assertSame('Future Payments', $sheet->getCell('A4')->getValue());
        $this->assertSame('0001', $sheet->getCell('D6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('E6')->getDataType());
        $this->assertSame('North', $sheet->getCell('H6')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('I7')->getDataType());
        $this->assertEquals(-15, $sheet->getCell('I7')->getValue());
        $this->assertEquals(85, $sheet->getCell('I8')->getValue());
    }
}
