<?php

namespace Tests\Unit;

use App\Business;
use App\Media;
use App\Product;
use App\User;
use App\VariationTemplate;
use Modules\Essentials\Entities\EssentialsUserShift;
use Tests\TestCase;

// Reproduce what Laravel sees when ionCube hides a caller in debug_backtrace().
trait HiddenRelationshipCaller
{
    protected function guessBelongsToRelation()
    {
        return 'unknown';
    }

    protected function guessBelongsToManyRelation()
    {
        return 'unknown';
    }
}

class EncodedModelRelationshipsTest extends TestCase
{
    public function test_login_and_shift_assignments_resolve_the_saved_owner(): void
    {
        $user = new class extends User {
            use HiddenRelationshipCaller;
        };
        $shift = new class extends EssentialsUserShift {
            use HiddenRelationshipCaller;
        };
        $business = new Business;
        $business->id = 17;
        $user->business()->associate($business);
        $user->id = 25;
        $shift->user()->associate($user);

        $this->assertSame(17, $user->business_id);
        $this->assertSame(25, $shift->user_id);
        $this->assertSame($business, $user->getRelation('business'));
        $this->assertSame($user, $shift->getRelation('user'));
    }

    public function test_an_explicit_foreign_key_also_keeps_the_correct_relation_name(): void
    {
        $product = new class extends Product {
            use HiddenRelationshipCaller;
        };
        $template = new class extends VariationTemplate {
            use HiddenRelationshipCaller;
        };

        $this->assertSame('second_unit', $product->second_unit()->getRelationName());
        $this->assertSame('secondary_unit_id', $product->second_unit()->getForeignKeyName());
        $this->assertSame('sub_templates', $template->sub_templates()->getRelationName());
    }

    public function test_media_uses_the_existing_model_columns(): void
    {
        $media = new class extends Media {
            use HiddenRelationshipCaller;
        };
        $product = new Product;
        $product->id = 42;
        $media->mediable()->associate($product);

        $this->assertSame(42, $media->model_id);
        $this->assertSame($product->getMorphClass(), $media->model_type);
        $this->assertSame($product, $media->getRelation('mediable'));
    }
}
