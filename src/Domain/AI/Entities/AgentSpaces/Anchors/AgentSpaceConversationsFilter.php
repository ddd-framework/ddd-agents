<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The space filter of the conversations list (the history): one space by id, and/or one history kind. ROOT
 * conversations only unless {@see self::$includeDelegatedConversations} (a sub-agent's conversation is part of its
 * root's tree, never a row of the history); no eval run (`runSettings.evalRun`) unless
 * {@see self::$includeEvalRunConversations} (an evaluation's simulated conversations would bury the real history).
 *
 * The kinds are the chips of the history ({@see AgentSpaceKindConversationCounts} counts the same rows):
 * - SHARED: the conversations in the shared spaces whose audience the caller belongs to (every member's);
 * - PERSONAL: the caller's OWN conversations in its personal space and its own conversations without a space (the
 *   account level from before the anchored spaces) — never another account's, also for a reader of every row;
 * - ALL: SHARED and PERSONAL together;
 * - RECORD: reserved for the record spaces of a later release (the anchored spaces of that kind, and of one record
 *   kind with {@see self::$recordKind}).
 * The read rights apply on top. No kind = every conversation the caller may read (the list before the history kinds).
 */
class AgentSpaceConversationsFilter extends ValueObject
{
    /** @var string The history kind of SHARED and PERSONAL together */
    public const string KIND_ALL = 'ALL';

    /** @var string[] Every history kind of the list request */
    public const array HISTORY_KINDS = [
        self::KIND_ALL,
        AgentSpaceAnchor::KIND_SHARED,
        AgentSpaceAnchor::KIND_PERSONAL,
        AgentSpaceAnchor::KIND_RECORD,
    ];

    /** @var int|null Only the conversations of this space */
    public ?int $agentSpaceId = null;

    /** @var string|null Only the conversations of this history kind (ALL, SHARED, PERSONAL; RECORD reserved) */
    public ?string $kind = null;

    /** @var string|null RESERVED: with the record kind, only spaces of this record kind */
    public ?string $recordKind = null;

    /** @var bool Also the delegation sub-conversations (default: root conversations only) */
    public bool $includeDelegatedConversations = false;

    /** @var bool Also the eval-run conversations (`runSettings.evalRun`; default: left out) */
    public bool $includeEvalRunConversations = false;

    /** Whether the filter restricts nothing: every conversation the caller may read, sub-conversations and eval runs included */
    public function isEmpty(): bool
    {
        return $this->agentSpaceId === null
            && $this->kind === null
            && $this->includeDelegatedConversations
            && $this->includeEvalRunConversations;
    }
}
