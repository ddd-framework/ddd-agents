<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\MCPPackages\Probes;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;

/** A package whose tool takes the service locator as a parameter. */
class ProbeLocatorParameterMCPPackage extends MCPPackage
{
    public static ?string $name = 'ProbeLocatorParameter';

    public static ?string $description = 'A probe package.';

    /** Reads the notes. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    public function probeReadNotesThroughTheLocator(ProbeLocatorSubclass $probeLocatorSubclass): ProbeRequestWithDateParameters
    {
        return new ProbeRequestWithDateParameters();
    }
}
