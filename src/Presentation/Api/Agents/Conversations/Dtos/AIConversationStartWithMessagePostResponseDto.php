<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The conversation a start returned: the new one with its first message, or — a start with an `entryPointKey` — the
 * recent conversation that entry point opened, without its messages (the client loads them through the messages
 * endpoint) and without a new turn.
 */
class AIConversationStartWithMessagePostResponseDto extends AIConversationGetResponseDto
{
    /** @var bool True when the start reopened the recent conversation of its entry point: nothing was appended and no turn started. */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $reopenedExistingConversation = false;

    /**
     * @var string[] The optimisation goals the conversation runs under: the goals the start named, else the host's
     * default (a start whose goals the account may not set runs on the default; nothing of them is stored).
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $optimisationGoals = [];

    /** @var string[] The goals set on the conversation itself (the goals the start named and the account may set); empty = the host's default applies */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $conversationOptimisationGoals = [];

    /** @var string[] The host's default goals (`AI.optimisationGoals.default`) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $defaultOptimisationGoals = [];

    /** @var bool Whether the caller may change the goals (what the goals route answers as `mayChange`) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $mayChangeOptimisationGoals = false;
}
