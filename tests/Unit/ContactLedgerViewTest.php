<?php

namespace Tests\Unit;

use Tests\TestCase;

class ContactLedgerViewTest extends TestCase
{
    public function test_contact_page_compiles_to_valid_php(): void
    {
        $view = file_get_contents(resource_path('views/contact/show.blade.php'));
        $compiled = app('blade.compiler')->compileString($view);

        $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE));
    }
}
