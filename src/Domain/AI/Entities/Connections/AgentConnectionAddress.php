<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionAddress;
use DDD\Domain\AI\Services\Connections\AgentConnectionAddressesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * What is reachable through a connection: a mailbox address, a Slack channel. For a channel of mode 2 its
 * behaviour, the right an account needs to be answered there, and what the agent posts there (escalations, reports,
 * approval requests). A channel shared with another organisation is EXTERNAL.
 *
 * @property AgentConnectionAddresses $parent
 * @method AgentConnectionAddresses getParent()
 * @method static AgentConnectionAddressesService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['agentConnectionId', 'externalAddress'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionAddress::class)]
class AgentConnectionAddress extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    public const string ROLE_AGENT_OWN_IDENTITY = 'AGENT_OWN_IDENTITY';
    public const string ROLE_OPERATED_ON_BEHALF = 'OPERATED_ON_BEHALF';

    public const string AUDIENCE_INTERNAL = 'INTERNAL';
    public const string AUDIENCE_EXTERNAL = 'EXTERNAL';

    /** @var string The agent reads a message only when it is mentioned or a reply answers one of its posts */
    public const string BEHAVIOUR_READ_WHEN_ASKED = 'READ_WHEN_ASKED';
    /**
     * @var string A mention or a reply to the agent opens a conversation; while it runs (until
     * {@see $watchCooldownMinutes} after the agent's last own post or mention) the agent reads every message and answers
     * when it is addressed; afterwards the conversation ends and the next mention starts a new one
     */
    public const string BEHAVIOUR_WATCH = 'WATCH';
    /** @var string The agent reads every message of the channel and stays in the same conversation */
    public const string BEHAVIOUR_ALWAYS = 'ALWAYS';
    /** @var string Stored by versions before 0.33: read as {@see BEHAVIOUR_WATCH} ({@see getEffectiveBehaviour()}) */
    public const string BEHAVIOUR_ANSWER_MENTIONS = 'ANSWER_MENTIONS';
    /** @var string Stored by versions before 0.33: read as {@see BEHAVIOUR_WATCH} ({@see getEffectiveBehaviour()}) */
    public const string BEHAVIOUR_MAY_POST = 'MAY_POST';

    /** @var string[] The behaviours a channel is set to now */
    public const array CURRENT_BEHAVIOURS = [self::BEHAVIOUR_READ_WHEN_ASKED, self::BEHAVIOUR_WATCH, self::BEHAVIOUR_ALWAYS];

    /** @var int The default of {@see $watchCooldownMinutes} */
    public const int DEFAULT_WATCH_COOLDOWN_MINUTES = 60;

    /** @var string The refusal of ALWAYS in a channel shared with another organisation */
    public const string ALWAYS_REFUSED_FOR_EXTERNAL = 'A channel shared with another organisation (EXTERNAL) cannot be read always; use WATCH or READ_WHEN_ASKED.';

    /** @var string The refusal of a space for a channel shared with another organisation */
    public const string AGENT_SPACE_REFUSED_FOR_EXTERNAL = 'A channel shared with another organisation (EXTERNAL) cannot work in an agent space: its readers are not the space\'s members.';

    public const string USE_NONE = 'NONE';
    /** @var string Approval requests of unattended runs are posted here */
    public const string USE_APPROVALS = 'APPROVALS';
    /** @var string Reports of scheduled runs are posted here */
    public const string USE_REPORTS = 'REPORTS';
    /** @var string Escalations (support) are posted here */
    public const string USE_ESCALATIONS = 'ESCALATIONS';

    public ?int $agentConnectionId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnection $agentConnection;

    /** @var string|null The mailbox address or the channel id */
    #[Length(max: 255)]
    public ?string $externalAddress = null;

    /** @var string|null What a person reads (the channel name) */
    #[Length(max: 255)]
    public ?string $displayName = null;

    #[Length(max: 32)]
    #[Choice(choices: [self::ROLE_AGENT_OWN_IDENTITY, self::ROLE_OPERATED_ON_BEHALF])]
    public string $role = self::ROLE_OPERATED_ON_BEHALF;

    #[Length(max: 16)]
    #[Choice(choices: [self::AUDIENCE_INTERNAL, self::AUDIENCE_EXTERNAL])]
    public string $audience = self::AUDIENCE_INTERNAL;

    #[Length(max: 32)]
    #[Choice(choices: [self::BEHAVIOUR_READ_WHEN_ASKED, self::BEHAVIOUR_WATCH, self::BEHAVIOUR_ALWAYS, self::BEHAVIOUR_ANSWER_MENTIONS, self::BEHAVIOUR_MAY_POST])]
    public string $behaviour = self::BEHAVIOUR_WATCH;

    /** @var int WATCH: minutes after the agent's last own post or mention during which it keeps reading the channel */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $watchCooldownMinutes = self::DEFAULT_WATCH_COOLDOWN_MINUTES;

    /** @var bool WATCH / ALWAYS: the agent may answer a message that does not mention it when it is clearly meant for it */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public bool $answersWithoutMention = true;

    /**
     * @var int|null The agent space the channel's conversations work in. Set explicitly, INTERNAL channels only; a
     * writer who is no member of the space gets a conversation without a space. Null (and every row of an older
     * version) = no space: each turn runs with the writer's own rights only.
     */
    public ?int $agentSpaceId = null;

    /** @var string What the agent posts there on its own */
    #[Length(max: 32)]
    #[Choice(choices: [self::USE_NONE, self::USE_APPROVALS, self::USE_REPORTS, self::USE_ESCALATIONS])]
    public string $postingUse = self::USE_NONE;

    /** @var string|null The account right a linked account needs to be answered here; null = any linked account */
    #[Length(max: 64)]
    public ?string $requiredAccountRight = null;

    /** @var string|null The purpose a new thread here starts; null = the owner's chat */
    #[Length(max: 128)]
    public ?string $purposeName = null;

    /**
     * Sets both together. Since the Slack colleague mode (behaviours READ_WHEN_ASKED / WATCH / ALWAYS) posting on its
     * own is independent of the behaviour: every behaviour keeps the posting use it is given.
     */
    public function setBehaviourAndPostingUse(string $behaviour, string $postingUse): static
    {
        $this->behaviour = $behaviour;
        $this->postingUse = $postingUse;
        return $this;
    }

    /** The posting use that counts; independent of the behaviour (see setBehaviourAndPostingUse()) */
    public function getEffectivePostingUse(): string
    {
        return $this->postingUse ?? self::USE_NONE;
    }

    /** The behaviour as it acts now: the values of older versions read as WATCH */
    public function getEffectiveBehaviour(): string
    {
        $behaviour = $this->behaviour ?? self::BEHAVIOUR_WATCH;
        return in_array($behaviour, self::CURRENT_BEHAVIOURS, true) ? $behaviour : self::BEHAVIOUR_WATCH;
    }

    /** The cooldown in minutes, never below one */
    public function getWatchCooldownMinutes(): int
    {
        return max(1, (int)($this->watchCooldownMinutes ?? self::DEFAULT_WATCH_COOLDOWN_MINUTES));
    }

    public function isExternal(): bool
    {
        return ($this->audience ?? self::AUDIENCE_INTERNAL) === self::AUDIENCE_EXTERNAL;
    }

    /** The space the channel's conversations work in: only an explicit one of an INTERNAL channel */
    public function findEffectiveAgentSpaceId(): ?int
    {
        $agentSpaceId = $this->agentSpaceId ?? null;
        return $agentSpaceId !== null && $agentSpaceId > 0 && !$this->isExternal() ? (int)$agentSpaceId : null;
    }

    /** Why the settings cannot be stored; null when they can */
    public function findInvalidSettingsReason(): ?string
    {
        if ($this->isExternal() && $this->getEffectiveBehaviour() === self::BEHAVIOUR_ALWAYS) {
            return self::ALWAYS_REFUSED_FOR_EXTERNAL;
        }
        if ($this->isExternal() && ($this->agentSpaceId ?? null) !== null) {
            return self::AGENT_SPACE_REFUSED_FOR_EXTERNAL;
        }
        if (($this->watchCooldownMinutes ?? self::DEFAULT_WATCH_COOLDOWN_MINUTES) < 1 || ($this->watchCooldownMinutes ?? 0) > 10080) {
            return 'The watch cooldown is between 1 minute and 7 days.';
        }
        return null;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(($this->agentConnectionId ?? 0) . '_' . $this->externalAddress);
    }
}
