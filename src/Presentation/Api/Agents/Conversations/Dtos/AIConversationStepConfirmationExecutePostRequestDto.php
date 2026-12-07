<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The owner's click on "Run": runs the stored step once, when the hash the widget carried still matches it — the head
 * of a bundle runs its whole list, when the list's hash still matches the list the owner read.
 */
class AIConversationStepConfirmationExecutePostRequestDto extends AIConversationStepConfirmationGetRequestDto
{
    /** @var string The hash of the step as the widget showed it */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $contentHash;

    /**
     * @var string|null The hash of the list the owner read (`bundleHash` of the read). Required when the step heads a
     *     list of several steps (409 without it: the client did not show the list); 409 when the list changed since
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $bundleHash = null;
}
