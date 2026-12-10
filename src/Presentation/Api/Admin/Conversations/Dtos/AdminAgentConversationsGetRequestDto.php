<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The list of inspected agent conversations: its filters and its page. A filter of the application's own (a client, a
 * site) is no field here: the controller's scope hook reads it from the request and answers the agent spaces it stands for.
 */
class AdminAgentConversationsGetRequestDto extends RequestDto
{
    /** @var string|null The first day of the period of last activity (`YYYY-MM-DD`, UTC, inclusive); omitted = no lower bound */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $from = null;

    /** @var string|null The last day of the period of last activity (`YYYY-MM-DD`, UTC, inclusive); omitted = no upper bound */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $to = null;

    /** @var string|null Only the conversations of these accounts: account ids separated by commas */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $accountIds = null;

    /** @var string|null Only the conversations of these agent spaces: agent space ids separated by commas */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $agentSpaceIds = null;

    /** @var string|null Only conversations of this purpose */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $purposeName = null;

    /** @var string|null Only conversations in one of these run states (`IDLE`, `RUNNING`, `AWAITING_DELEGATES`, `QUEUED`, `FAILED`, `COMPLETED`, `CANCELLED`), separated by commas */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $runStates = null;

    /** @var string|null Only conversations of this origin: `OWNER` (started in the chat), `SLACK` (held in a Slack channel, thread or direct message), `DELEGATION` (a sub-agent's) or an initiator type (`SCHEDULE`, `ADMIN_TASK`, `PHONE_CALL`, `EXTERNAL_AGENT`, one of the application's own) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $origin = null;

    /** @var string|null With origin `SLACK`: only the conversations of this channel (its id) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $chatChannelId = null;

    /** @var string|null Only conversations with a model call of this model */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $modelName = null;

    /** @var string|null Only conversations that called this tool */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $toolName = null;

    /** @var string|null Only conversations that had this skill loaded */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $loadedSkillName = null;

    /** @var float|null Only conversations whose tree cost at least this much in USD */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?float $minimumCostInUSD = null;

    /** @var string|null Free text: found in the title, the text or the outcome of the conversation's summary; a number also finds the conversation of that id */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $search = null;

    /** @var string|null The segment: `ALL`, `RUNNING`, `AWAITING_OWNER`, `WITH_PROBLEMS`, `SCHEDULED`, `SUB_AGENTS`; omitted = `ALL`. Sub-agent conversations are listed in `SUB_AGENTS` only. */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $segment = null;

    /** @var string|null The order of the list: `LAST_ACTIVITY` (last activity first), `CREATED` (newest first), `COST` (costliest tree first); omitted = `LAST_ACTIVITY` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $sortBy = null;

    /** @var bool Whether evaluation runs are listed and counted too; omitted = they are left out, as in every other admin figure */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeEvalRuns = false;

    /** @var int Conversations of the page (at most 200) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $limit = 50;

    /** @var int Conversations skipped before the page */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $offset = 0;
}
