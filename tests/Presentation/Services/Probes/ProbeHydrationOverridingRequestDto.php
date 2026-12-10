<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\HttpFoundation\Request;

/** A request DTO with a step of its own after the framework's hydration (as `DtoQueryOptionsTrait` has one). */
class ProbeHydrationOverridingRequestDto extends RequestDto
{
    /** @var string|null The whole content */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $content = null;

    /** @var bool Whether the DTO's own step ran */
    public bool $isOwnHydrationStepRun = false;

    public function setPropertiesFromRequest(Request $request): void
    {
        parent::setPropertiesFromRequest($request);
        $this->isOwnHydrationStepRun = true;
    }
}
