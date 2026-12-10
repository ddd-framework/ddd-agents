<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The filters of the list of inspected conversations and of its metrics
 * ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService}). A filter that is null does not
 * narrow. The agent spaces are the application's scope: it resolves its own filters (a client, a site, a campaign) to
 * agent space ids and passes the ids the caller may read.
 */
class AgentInspectFilters extends ValueObject
{
    /** @var string Every root conversation */
    public const string SEGMENT_ALL = 'ALL';

    /** @var string Conversations with a live turn (running, queued or waiting for their sub-agents) */
    public const string SEGMENT_RUNNING = 'RUNNING';

    /** @var string Conversations at rest whose newest held write waits for the owner's consent */
    public const string SEGMENT_AWAITING_OWNER = 'AWAITING_OWNER';

    /** @var string Conversations with a failed run, a failed tool call or an error row */
    public const string SEGMENT_WITH_PROBLEMS = 'WITH_PROBLEMS';

    /** @var string Conversations a schedule started */
    public const string SEGMENT_SCHEDULED = 'SCHEDULED';

    /** @var string The conversations of sub-agents (left out of every other segment) */
    public const string SEGMENT_SUB_AGENTS = 'SUB_AGENTS';

    /** @var string[] The segments */
    public const array SEGMENTS = [
        self::SEGMENT_ALL, self::SEGMENT_RUNNING, self::SEGMENT_AWAITING_OWNER, self::SEGMENT_WITH_PROBLEMS,
        self::SEGMENT_SCHEDULED, self::SEGMENT_SUB_AGENTS,
    ];

    /** @var string Last activity first (the default order of the list) */
    public const string SORT_LAST_ACTIVITY = 'LAST_ACTIVITY';

    /** @var string Newest conversation first */
    public const string SORT_CREATED = 'CREATED';

    /** @var string The costliest tree first (message costs; overhead left out) */
    public const string SORT_COST = 'COST';

    /** @var string[] The orders of the list */
    public const array SORT_ORDERS = [self::SORT_LAST_ACTIVITY, self::SORT_CREATED, self::SORT_COST];

    /** @var string The origin of a conversation the owner started in the chat (no initiator type) */
    public const string ORIGIN_OWNER = 'OWNER';

    /** @var string The origin of a sub-agent's conversation */
    public const string ORIGIN_DELEGATION = 'DELEGATION';

    /** @var string The origin of a conversation the agent holds in a Slack channel, thread or direct message (no initiator type either) */
    public const string ORIGIN_SLACK = 'SLACK';

    /** @var DateTime|null Only conversations with activity at or after this moment */
    public ?DateTime $activeFrom = null;

    /** @var DateTime|null Only conversations with activity before this moment */
    public ?DateTime $activeUntil = null;

    /** @var int[]|null Only the conversations of these accounts */
    public ?array $accountIds = null;

    /**
     * @var int[]|null Only the conversations of these agent spaces; null = every space. An empty list answers no
     *     conversation of a space (the caller's scope holds none).
     */
    public ?array $agentSpaceIds = null;

    /**
     * @var bool Whether conversations at account level (without a space) are listed beside those of
     *     {@see $agentSpaceIds}; without a space filter they always are
     */
    public bool $includesAccountLevelConversations = true;

    /** @var string|null Only conversations of this purpose */
    public ?string $purposeName = null;

    /** @var string[]|null Only conversations in one of these run states */
    public ?array $runStates = null;

    /**
     * @var string|null Only conversations of this origin: {@see self::ORIGIN_OWNER} (without a Slack conversation),
     *     {@see self::ORIGIN_SLACK}, {@see self::ORIGIN_DELEGATION} or
     *     an initiator type of the conversation (`SCHEDULE`, `ADMIN_TASK`, `PHONE_CALL`, `EXTERNAL_AGENT`, one of the
     *     application's own)
     */
    public ?string $origin = null;

    /** @var string|null With {@see self::ORIGIN_SLACK}: only the conversations of this channel */
    public ?string $chatChannelId = null;

    /** @var string|null Only conversations with a model call of this model */
    public ?string $modelName = null;

    /** @var string|null Only conversations that called this tool */
    public ?string $toolName = null;

    /** @var string|null Only conversations that had this skill loaded */
    public ?string $loadedSkillName = null;

    /** @var float|null Only conversations whose tree cost at least this much (message costs; overhead left out) */
    public ?float $minimumCostInUSD = null;

    /** @var string|null Free text: found in the title, the text or the outcome of the conversation's summary; a number also finds the conversation of that id */
    public ?string $searchTerm = null;

    /** @var string One of the SEGMENT_* constants */
    public string $segment = self::SEGMENT_ALL;

    /** @var string The order of the list: one of the SORT_* constants (the metrics ignore it) */
    public string $sortOrder = self::SORT_LAST_ACTIVITY;

    /**
     * @var bool Whether evaluation runs are listed and counted. False by default: the list and its metrics show the
     *     same conversations as the other admin figures. Read on the root of a conversation's tree.
     */
    public bool $includesEvalRuns = false;

    /**
     * @var string|null Only the conversations of this environment (the name they are stamped with); null = every
     *     environment. Read on the root of a conversation's tree.
     */
    public ?string $environment = null;

    /** @return bool Whether the list shows the conversations of sub-agents instead of root conversations */
    public function listsSubAgentConversations(): bool
    {
        return $this->segment === self::SEGMENT_SUB_AGENTS || $this->origin === self::ORIGIN_DELEGATION;
    }

    /**
     * The same filters for the period of equal length right before this one; null when the period is open.
     *
     * @return static|null
     */
    public function buildFiltersOfPreviousPeriod(): ?static
    {
        if ($this->activeFrom === null || $this->activeUntil === null) {
            return null;
        }
        $periodSeconds = $this->activeUntil->getTimestamp() - $this->activeFrom->getTimestamp();
        if ($periodSeconds <= 0) {
            return null;
        }
        $previousFilters = clone $this;
        $previousFilters->activeUntil = DateTime::fromTimestamp($this->activeFrom->getTimestamp());
        $previousFilters->activeFrom = DateTime::fromTimestamp($this->activeFrom->getTimestamp() - $periodSeconds);
        return $previousFilters;
    }
}
