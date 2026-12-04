<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\ComposedViewSchema;

use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeSchemaParts;

/** The schema split of a host where the sister package of the tests ({@see ComposedViewSchemaSisterModule}) is installed. */
class ComposedViewNodeSchemaPartsWithSisterModule extends ComposedViewNodeSchemaParts
{
    public static function findModuleClasses(): array
    {
        return array_values(array_unique([...parent::findModuleClasses(), ComposedViewSchemaSisterModule::class]));
    }
}
