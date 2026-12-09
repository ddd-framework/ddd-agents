<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The stored step as the owner reads it: what it does, what follows, its status and, once run, its result — and the
 * list of its bundle: every step the click runs, in order, each with its two lines and, once run, its own outcome.
 */
class AIConversationStepConfirmationGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentStepConfirmation $agentStepConfirmation;

    /**
     * @var AgentStepConfirmations The steps the click on the card runs, the head first; a step without a bundle is a
     *     list of itself
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentStepConfirmations $bundleSteps;

    /**
     * @var string The hash of {@see $bundleSteps} as read now: a client that shows the list sends it with the click;
     *     the click answers 409 when the list changed since
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $bundleHash;

    /**
     * @var string|null Who answered the step, by name: filled by a reader that only looks (an admin's inspection, the
     *     transcript of a chat connection) where the application names the account; null in the owner's read
     */
    public ?string $answeredByName = null;

    /**
     * @var string|null How the step was answered where a reader knows it (a chat connection's transcript: `BUTTON` or
     *     `TEXT` of the chat's answer); null in the owner's read
     */
    public ?string $answeredVia = null;
}
