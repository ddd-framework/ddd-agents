<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One entry of the sandbox chronicle of a conversation: a shell command or a file change, in the order they happened.
 */
class AgentInspectSandboxChronicleEntry extends ValueObject
{
    /** @var string A shell command of a tool call */
    public const string KIND_COMMAND = 'COMMAND';

    /** @var string A recorded file change */
    public const string KIND_FILE_CHANGE = 'FILE_CHANGE';

    /** @var string One of the KIND_* constants */
    public string $kind = self::KIND_COMMAND;

    /** @var DateTime|null When it happened: the start of the call, the recording of the change */
    public ?DateTime $at = null;

    /** @var int|null The conversation of the tool call: the inspected one (the calls of its sub-agents are read on their own conversations) */
    public ?int $aiConversationId = null;

    /** @var int|null The tool-call message */
    public ?int $messageId = null;

    /** @var int|null The position of that message (`indexInConversation`) */
    public ?int $messageIndex = null;

    /** @var string|null The tool */
    public ?string $toolName = null;

    /** @var string|null The stored status of the call */
    public ?string $status = null;

    /** @var AgentTraceTerminal|null The command of a COMMAND entry */
    public ?AgentTraceTerminal $terminal = null;

    /** @var AgentTraceFileChange|null The change of a FILE_CHANGE entry */
    public ?AgentTraceFileChange $fileChange = null;
}
