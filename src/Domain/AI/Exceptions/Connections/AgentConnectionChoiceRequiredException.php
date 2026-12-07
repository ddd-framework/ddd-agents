<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnections;
use Throwable;

/**
 * Several connections of one capability fit a step, none is the default and the call names none
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::resolveConnectionForCapability()}). A refusal like
 * any other (its message names the choices); it carries the candidates so a connection tool can show the owner a
 * picker ({@see \DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPickerConversationWidget}) instead.
 */
class AgentConnectionChoiceRequiredException extends AgentConnectionRefusedException
{
    /** @var string The capability of the step */
    public string $capability = '';

    /** @var AgentConnections|null The connections that fit, in the order the account reaches them */
    public ?AgentConnections $candidateConnections = null;

    public static function forCandidates(string $message, string $capability, AgentConnections $candidateConnections, ?Throwable $previous = null): static
    {
        $exceptionDetails = null;
        $choiceRequired = new static($message, $exceptionDetails, $previous);
        $choiceRequired->capability = $capability;
        $choiceRequired->candidateConnections = $candidateConnections;
        return $choiceRequired;
    }
}
