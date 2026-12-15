<?php

namespace Tests\Unit;

use App\Support\DraftLabel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use PHPUnit\Framework\TestCase;

class DraftLabelTest extends TestCase
{
    public function test_settings_and_layout_defaults(): void
    {
        foreach ([null, [], 'invalid json', ['draft_label' => '  '], ['draft_label' => 'Draft'], ['draft_label' => '<b>']] as $settings) {
            $this->assertNull(DraftLabel::custom($settings));
        }

        $label = DraftLabel::custom('{"draft_label":"  Hold $1  "}');
        $this->assertSame('Hold $1', $label);
        $this->assertSame($label, DraftLabel::layoutText('Draft', $label));
        $this->assertSame('Hold $1 No.', DraftLabel::layoutText('Draft No.', $label));
        $this->assertSame('Kitchen Draft', DraftLabel::layoutText('Kitchen Draft', $label));
        $this->assertNull(DraftLabel::layoutText(null, $label));
    }

    public function test_custom_label_applies_to_display_text_only_for_the_current_request(): void
    {
        $root = dirname(__DIR__, 2);
        $loader = new FileLoader(new Filesystem(), $root.'/resources/lang');
        $loader->addNamespace('rental', $root.'/Modules/Rental/Resources/lang');
        foreach (['en', 'ar', 'ur', 'ru'] as $locale) {
            $translator = new Translator($loader, $locale);
            $translator->setFallback('en');
            $original = $translator->get('sale.draft');
            $other = $translator->get('sale.sale');
            DraftLabel::withTranslations($translator, 'Hold Ticket', function () use ($translator, $other) {
                foreach (['sale.draft', 'sale.draft_added', 'sale.all_drafts', 'lang_v1.list_drafts',
                    'lang_v1.disable_draft', 'invoice.draft_heading', 'rental::lang.status_draft'] as $key) {
                    $this->assertStringContainsString('Hold Ticket', $translator->get($key), $key);
                }
                $this->assertSame($other, $translator->get('sale.sale'));
            });
            $this->assertSame($original, $translator->get('sale.draft'));
        }
    }
}
