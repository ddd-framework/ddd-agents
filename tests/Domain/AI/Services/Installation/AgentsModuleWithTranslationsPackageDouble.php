<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation;

use DDD\Modules\Agents\AgentsModule;

/** The agents module of a host that has the translations package: its library class names a class that exists. */
class AgentsModuleWithTranslationsPackageDouble extends AgentsModule
{
    public const string APP_TRANSLATIONS_LIBRARY_CLASS = \stdClass::class;
}
