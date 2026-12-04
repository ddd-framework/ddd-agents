<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeSchemaFilePaths;
use DDD\Symfony\Commands\Agents\ComposedViewNodeSchemaExportCommand;

/** The export command with the schema file paths and (when given) the installed sister modules a test names. */
class ComposedViewNodeSchemaExportProbeCommand extends ComposedViewNodeSchemaExportCommand
{
    /**
     * @param ComposedViewNodeSchemaFilePaths $composedViewNodeSchemaFilePaths
     * @param string[]|null $sisterModuleClasses null = the installed modules
     */
    public function __construct(protected ComposedViewNodeSchemaFilePaths $composedViewNodeSchemaFilePaths, protected ?array $sisterModuleClasses = null)
    {
        parent::__construct('app:agent:export-composed-view-node-schema');
    }

    protected function getSchemaFilePaths(): ComposedViewNodeSchemaFilePaths
    {
        return $this->composedViewNodeSchemaFilePaths;
    }

    protected function findSisterModuleClasses(): array
    {
        return $this->sisterModuleClasses ?? parent::findSisterModuleClasses();
    }
}
