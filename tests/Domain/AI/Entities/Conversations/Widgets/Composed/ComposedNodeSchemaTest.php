<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Composed;

use DDD\Modules\Agents\AgentsModule;
use DDD\Testing\Agents\ComposedView\ComposedNodeSchemaTestCase;

/**
 * The module's schema this package ships (`web/src/renderer/widget-tree/composed-node-schema.json`) is the export of
 * its classes. Rewrite it with `REGENERATE_COMPOSED_NODE_SCHEMA=1` and this test.
 */
class ComposedNodeSchemaTest extends ComposedNodeSchemaTestCase
{
    protected function getModuleClass(): string
    {
        return AgentsModule::class;
    }
}
