<?php

namespace Tests\Unit;

use App\Business;
use App\Http\Controllers\SellReturnController;
use App\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class SaleCommissionAgentDefaultsTest extends TestCase
{
    private function renderAgents(array $settings, array $defaults = [], $copy = null, $transaction = null): DOMXPath
    {
        $this->actingAs((new User())->forceFill(['id' => 7]));
        $view = $transaction ? 'edit' : 'create';
        $source = file_get_contents(resource_path("views/sell/{$view}.blade.php"));
        // Render the actual form controls without loading unrelated sale data.
        preg_match('/^\h*@if\s*\(!empty\(\$commission_agent\)\).*?(?=@if\(in_array\(\'upload_documents\')/ms', $source, $match);
        $this->assertNotEmpty($match);
        $agents = collect(['' => 'None', 7 => 'Operator', 8 => 'Saved', 9 => 'Copied']);
        $html = Blade::render($match[0], [
            'commission_agent' => $agents, 'commission_agent2' => $agents,
            'common_settings' => $settings, 'sale_defaults' => $defaults,
            'pos_settings' => ['is_commission_agent_required' => 1],
            'user_settings' => [], 'copy_source' => $copy, 'transaction' => $transaction,
        ]);
        $doc = new DOMDocument();
        $doc->loadHTML($html);

        return new DOMXPath($doc);
    }

    private function selected(DOMXPath $xpath, string $field): string
    {
        $options = $xpath->query("//select[@name='$field']/option");
        $this->assertGreaterThan(0, $options->length);
        foreach ($options as $option) {
            if ($option->hasAttribute('selected')) {
                return $option->getAttribute('value');
            }
        }

        return $options->item(0)->getAttribute('value');
    }

    public function testNoneOverridesLoginAndSavedDefaultsIndependently(): void
    {
        $saved = ['commission_agent' => 8, 'commission_agent2' => 8];
        $first = ['commission_agent_default_none' => 1];
        $second = ['commission_agent2_default_none' => 1];
        foreach ([
            [[], [], '7', ''],
            [[], $saved, '8', '8'],
            [$first, [], '', ''],
            [$first, $saved, '', '8'],
            [$second, $saved, '8', ''],
            [$first + $second, $saved, '', ''],
        ] as [$settings, $defaults, $one, $two]) {
            $xpath = $this->renderAgents($settings, $defaults);
            $this->assertSame($one, $this->selected($xpath, 'commission_agent'));
            $this->assertSame($two, $this->selected($xpath, 'commission_agent2'));
            $this->assertSame(1, $xpath->query("//select[@name='commission_agent' and @required]")->length);
        }
    }

    public function testCopiesAndEditsKeepExistingAssignmentsAndUnassignedSalesStayEmpty(): void
    {
        $settings = ['commission_agent_default_none' => 1, 'commission_agent2_default_none' => 1];
        $existing = (object) ['commission_agent' => 9, 'commission_agent2' => 8];
        foreach ([$this->renderAgents($settings, [], $existing), $this->renderAgents($settings, [], null, $existing)] as $xpath) {
            $this->assertSame('9', $this->selected($xpath, 'commission_agent'));
            $this->assertSame('8', $this->selected($xpath, 'commission_agent2'));
        }
        $empty = (object) ['commission_agent' => null, 'commission_agent2' => null];
        $this->assertSame('', $this->selected($this->renderAgents($settings, [], null, $empty), 'commission_agent'));
    }

    public function testSellEditAppliesEachLocationDefaultOnlyToUnassignedFields(): void
    {
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$first, $second]) {
            $settings = [
                'commission_agent_default_none' => $first, 'commission_agent2_default_none' => $second,
                'commission_agent_label' => 'Seller', 'commission_agent2_label' => 'Assistant',
            ];
            foreach ([[null, null], [0, 0], [null, 8], [9, null], [9, 8]] as [$one, $two]) {
                $sale = (object) ['commission_agent' => $one, 'commission_agent2' => $two];
                $xpath = $this->renderAgents($settings, ['commission_agent' => 8, 'commission_agent2' => 9], null, $sale);
                $this->assertSame((string) ($one ?: ($first ? '' : 7)), $this->selected($xpath, 'commission_agent'));
                $this->assertSame((string) ($two ?: ''), $this->selected($xpath, 'commission_agent2'));
                $this->assertSame(1, $xpath->query("//select[@name='commission_agent' and @required]")->length);
                foreach ([['commission_agent', $first, $one], ['commission_agent2', $second, $two]] as [$field, $enabled, $agent]) {
                    if ($enabled && empty($agent)) {
                        $this->assertSame(1, $xpath->query("//select[@name='$field']/option[@value='' and @selected and text()='None']")->length);
                    }
                }
            }
        }
    }

    public function testPosCreateUsesOneEmptyOptionPerAgentAndRetainsCustomLabels(): void
    {
        $source = file_get_contents(resource_path('views/sale_pos/partials/pos_form.blade.php'));
        $start = strpos($source, '@if(!empty($commission_agent))');
        $this->assertNotFalse($start);
        $end = strpos($source, '<!-- include module fields -->', $start);
        $this->assertNotFalse($end);
        $fragment = substr($source, $start, $end - $start);
        $agents = collect([7 => 'Operator', 8 => 'Agent']);
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$first, $second]) {
            $html = Blade::render('<div>' . $fragment, [
                'commission_agent' => $agents, 'commission_agent2' => $agents,
                'common_settings' => [
                    'commission_agent_label' => 'Seller', 'commission_agent2_label' => 'Assistant',
                    'commission_agent_default_none' => $first, 'commission_agent2_default_none' => $second,
                ],
                'user_settings' => ['commission_agent2_readonly' => true],
                'pos_settings' => ['is_commission_agent_required' => 1],
            ]);
            $doc = new DOMDocument();
            $doc->loadHTML($html);
            $xpath = new DOMXPath($doc);
            foreach ([['commission_agent', 'Seller', $first], ['commission_agent2', 'Assistant', $second]] as [$field, $label, $enabled]) {
                $empty = $xpath->query("//select[@name='$field']/option[@value='']");
                $this->assertSame(1, $empty->length);
                $this->assertSame($enabled ? 'None' : $label, $empty->item(0)->textContent);
                $this->assertSame('', $this->selected($xpath, $field));
                $this->assertStringContainsString($label, $html);
            }
            $this->assertSame(1, $xpath->query("//select[@name='commission_agent' and @required]")->length);
            $this->assertSame(1, $xpath->query("//select[@name='commission_agent2' and contains(@style,'pointer-events: none')]")->length);
        }
    }

    public function testPosEditDefaultsOnlyUnassignedAgentsAndKeepsSavedSelections(): void
    {
        $source = file_get_contents(resource_path('views/sale_pos/partials/pos_form_edit.blade.php'));
        $start = strpos($source, '@if(!empty($commission_agent))');
        $this->assertNotFalse($start);
        $end = strpos($source, "@if(!empty(\$user_settings['enable_transaction_date']))", $start);
        $this->assertNotFalse($end);
        $fragment = substr($source, $start, $end - $start);
        $agents = collect([7 => 'Operator', 8 => 'Saved agent']);
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$first, $second]) {
            foreach ([[null, null], [8, null], [null, 8], [8, 7]] as [$one, $two]) {
                $html = Blade::render($fragment, [
                    'commission_agent' => $agents, 'commission_agent2' => $agents,
                    'transaction' => (object) ['commission_agent' => $one, 'commission_agent2' => $two],
                    'common_settings' => [
                        'commission_agent_label' => 'Seller', 'commission_agent2_label' => 'Assistant',
                        'commission_agent_default_none' => $first, 'commission_agent2_default_none' => $second,
                    ],
                    'user_settings' => ['commission_agent2_readonly' => true],
                    'pos_settings' => ['is_commission_agent_required' => 1],
                ]);
                $doc = new DOMDocument();
                $doc->loadHTML($html);
                $xpath = new DOMXPath($doc);
                $this->assertSame((string) ($one ?? ($first ? '' : 7)), $this->selected($xpath, 'commission_agent'));
                $this->assertSame((string) $two, $this->selected($xpath, 'commission_agent2'));
                foreach ([['commission_agent', 'Seller', $first], ['commission_agent2', 'Assistant', $second]] as [$field, $label, $enabled]) {
                    $this->assertSame((int) $enabled, $xpath->query("//select[@name='$field']/option[@value='' and text()='None']")->length);
                    $this->assertSame((int) $enabled, $xpath->query("//label[@for='$field' and text()='$label']")->length);
                }
                $this->assertSame(1, $xpath->query("//select[@name='commission_agent' and @required]")->length);
                $this->assertSame(1, $xpath->query("//select[@name='commission_agent2' and contains(@style,'pointer-events: none')]")->length);
            }
        }
    }

    public function testDirectReturnsApplyEachDefaultAndKeepSavedAgents(): void
    {
        $business = (new Business())->forceFill([
            'sales_cmsn_agnt' => 'user', 'sales_cmsn_agnt2' => 'cmsn_agnt',
            'common_settings' => ['commission_agent_default_none' => 1, 'commission_agent2_label' => 'Assistant'],
            'pos_settings' => json_encode(['is_commission_agent_required' => 1, 'is_commission_agent2_required' => 1]),
        ]);
        $controller = new \ReflectionClass(SellReturnController::class);
        $fields = $controller->getMethod('directReturnAgentFields');
        $instance = $controller->newInstanceWithoutConstructor();
        $options = ['user' => [7 => 'Operator', 8 => 'Seller'], 'cmsn_agnt' => [9 => 'First', 10 => 'Second']];
        foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$first, $second]) {
            $layout = $fields->invoke($instance, $business, ['common_settings' => [
                'commission_agent_default_none' => $first ?: null, 'commission_agent2_default_none' => $second,
            ]]);
            foreach ([null, (object) ['commission_agent' => 8], (object) ['commission_agent2' => 10]] as $return) {
                $html = view('sell_return.partials.commission_agents', [
                    'agent_fields' => $layout, 'agent_options' => $options, 'sell_return' => $return,
                ])->render();
                $doc = new DOMDocument();
                $doc->loadHTML($html);
                $xpath = new DOMXPath($doc);
                $this->assertSame((string) ($return->commission_agent ?? ($first ? '' : 7)), $this->selected($xpath, 'commission_agent'));
                $this->assertSame((string) ($return->commission_agent2 ?? ($second ? '' : 9)), $this->selected($xpath, 'commission_agent2'));
                $this->assertSame(2, $xpath->query('//select[@required]')->length);
                $this->assertSame($first + $second, $xpath->query("//option[@value='' and text()='None']")->length);
                $this->assertStringContainsString('Assistant', $html);
            }
        }

        $optional = $fields->invoke($instance, $business, [
            'pos_settings' => ['is_commission_agent_required' => null], 'sales_cmsn_agnt2' => 'logged_in_user',
        ]);
        $html = view('sell_return.partials.commission_agents', ['agent_fields' => $optional, 'agent_options' => $options])->render();
        $this->assertSame(1, substr_count($html, '>None</option>'));
        $this->assertStringNotContainsString('required', $html);
        $this->assertStringNotContainsString('commission_agent2', $html);
        $this->assertSame([], $fields->invoke($instance, $business, ['sales_cmsn_agnt' => null, 'sales_cmsn_agnt2' => 'logged_in_user']));
    }

    public function testLocationSettingsShowEachCheckboxIndependently(): void
    {
        $source = file_get_contents(resource_path('views/business/partials/settings_sales.blade.php'));
        $keys = ['commission_agent_default_none', 'commission_agent2_default_none'];
        foreach ($keys as $key) {
            $this->assertContains($key, Business::PER_LOCATION_COMMON_SETTINGS_KEYS);
            $start = strpos($source, "Form::checkbox('common_settings[$key]'");
            $this->assertNotFalse($start);
            $fragment = substr($source, $start - 4, strpos($source, '</div>', $start) - $start + 4);
            foreach ([[], [$keys[0] => 1], [$keys[1] => 1]] as $settings) {
                $html = Blade::render($fragment, ['common_settings' => $settings]);
                $this->assertStringContainsString('Default None', $html);
                $this->assertSame(isset($settings[$key]), str_contains($html, 'checked'));
            }
        }
    }
}
