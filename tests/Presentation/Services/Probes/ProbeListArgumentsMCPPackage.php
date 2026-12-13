<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;

/** Probe tools taking a list: one through a request DTO, one through an `array` parameter. */
class ProbeListArgumentsMCPPackage extends MCPPackage
{
    public static ?string $name = 'probe.listArguments';

    public static ?string $description = 'Probe tools taking a list.';

    /** Looks at files (probe). */
    #[MCPTool]
    public function probeViewFiles(ProbeListArgumentsRequestDto $requestDto): string
    {
        return implode(',', $requestDto->files);
    }

    /**
     * Tags files (probe).
     *
     * @param string[] $tags
     */
    #[MCPTool]
    public function probeTagFiles(array $tags, ?string $label = null): string
    {
        return implode(',', $tags) . ($label !== null ? ':' . $label : '');
    }
}
