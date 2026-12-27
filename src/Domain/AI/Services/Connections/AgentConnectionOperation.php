<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Entities\Conversations\Widgets\StepProposalConversationWidget;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;

/**
 * One step through a connection as the gate sees it: who acts, in which conversation, which capability and
 * operation, and for an outward step its exact content (what a person approves), its recipients (the stage guard) and
 * the arguments it runs with (stored with an approval request; the approved step runs with exactly these).
 */
#[Exclude]
class AgentConnectionOperation
{
    /** @var string The tool name of a step a person triggers in a management screen starts with it (audit; outside the agent's send limits) */
    public const string PERSON_TOOL_NAME_PREFIX = 'person.';

    public AgentConnection $agentConnection;
    public string $capability = '';
    public string $operation = '';
    public string $toolName = '';
    public ?int $actingAccountId = null;
    public ?AgentToolCallProvenance $callProvenance = null;
    /** @var int|null The space of the conversation the step runs in: only a release to it reaches the connection */
    public ?int $agentSpaceId = null;
    /** @var string[] lower-case addresses or user ids the step reaches */
    public array $recipients = [];
    /**
     * @var string[] What a person reads for each recipient in the consent line ("It reaches #support."), escaped; empty
     * = the recipients themselves. Never checked, never hashed: the rules and the stage guard read `$recipients`
     */
    public array $recipientLabels = [];
    public string $approvalSummary = '';
    public string $approvalContent = '';
    /** @var string|null The owner-consent step in the owner's terms; null = the approval summary is the step ({@see AgentConnectionOperationsService::applyFileConsentLines()}) */
    public ?string $consentStepLine = null;
    /** @var string|null What the step means for the owner; null = the recipients it reaches, else the approval content */
    public ?string $consentConsequenceLine = null;
    /** @var AgentConnectionFileTargetPlace|null Where a file step acts, read once from the provider ({@see AgentConnectionOperationsService::resolveFileTargetPlace()}) */
    public ?AgentConnectionFileTargetPlace $fileTargetPlace = null;
    public AgentConnectionStepArguments $stepArguments;
    /** @var int|null Set when an approved request is executed: its hash must match */
    public ?int $approvedRequestId = null;
    /**
     * @var int|null The conversation a step without a call belongs to: an approved request's, set when it is executed
     *     (the eval block at the outward call reads that conversation's run)
     */
    public ?int $originConversationId = null;

    /** @var int|null The permission row of an approved order that covers this step (set by the gate, written to the audit) */
    public ?int $coveringMandateId = null;

    /** @var int|null The REFUSED history entry this step wrote (the refusal's link names it, so the page tells who, where and when) */
    public ?int $refusalChangeId = null;

    /**
     * @var bool The post is the agent's answer in the chat thread its conversation runs in (the person asked there, e.g.
     * "poste mir die Bilder hier"): it goes out like the agent's text answer there, without an approval; limits hold
     */
    public bool $isAnswerInOwnChatThread = false;
    /** @var AgentConnectionReach|null The reach the step is checked with when it is set (a person's request); else the call's */
    public ?AgentConnectionReach $reach = null;
    /**
     * @var StepProposalConversationWidget|null The step as a typed proposal (an event, a contact change): the owner's
     *     screen shows it instead of the generic step confirmation (attended), or bound to the approval request (unattended)
     */
    public ?StepProposalConversationWidget $stepProposalWidget = null;
    /** @var AgentStepPreview|null A typed picture of the step beside its two lines (a drive change); stored on the step */
    public ?AgentStepPreview $stepPreview = null;
    /**
     * @var bool Set by the gate when it would have shown the owner a button (to the settings, or to continue in the
     *     personal space) but the call runs as a parallel call, which writes no conversation row
     *     ({@see AgentToolCallProvenance::$isInParallelToolCallChild}); set only when the same call on its own would show
     *     it (the writer's checks run without writing: no chat thread, phone line, delegation child or evaluation
     *     harness, not yet shown for this owner message)
     */
    public bool $isOwnerButtonWithheldInParallelCall = false;
    /**
     * @var bool The gate writes no owner button for this operation (no settings button, no continue-in-personal-space
     *     button) and only refuses: set by a drive search for a connection it leaves out while another connected drive
     *     serves the same search ({@see AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()})
     */
    public bool $withholdsOwnerButtons = false;

    /**
     * @var bool The tool call named this connection in its `connection` argument (the model passes the account the owner
     * named: "mit meinem Account", "von meiner Adresse"). With a creating or sending step of the call's own turn, the
     * reach carries the owner's request ({@see getReach()}); the gate then checks ownership, purpose and the switch
     * ({@see AgentConnectionsService::getAccessOfAccount()}), never the wording. Since 0.47.0.
     */
    public bool $isConnectionNamedByCall = false;

    /** @var string|null How the acting account reaches the connection for this step ({@see AgentConnectionAccess} kinds), set by the gate */
    public ?string $accessKind = null;

    /** @var AgentConnectionAccess|null The access the gate found ({@see $accessKind}) */
    public ?AgentConnectionAccess $accessOfOperation = null;

    /** Whether the access admits this operation (an owner's request only its one creating or sending step); true before the gate ran */
    public function isOperationAdmittedByAccess(): bool
    {
        return $this->accessOfOperation === null || $this->accessOfOperation->admitsOperation($this->operation);
    }

    public static function create(AgentConnection $agentConnection, string $capability, string $operation, string $toolName, ?int $actingAccountId, ?AgentToolCallProvenance $callProvenance): static
    {
        $agentConnectionOperation = new static();
        $agentConnectionOperation->agentConnection = $agentConnection;
        $agentConnectionOperation->capability = $capability;
        $agentConnectionOperation->operation = $operation;
        $agentConnectionOperation->toolName = $toolName;
        $agentConnectionOperation->actingAccountId = $actingAccountId;
        $agentConnectionOperation->callProvenance = $callProvenance;
        $agentConnectionOperation->stepArguments = AgentConnectionStepArguments::newInstance();
        $agentConnectionOperation->agentSpaceId = $callProvenance?->agentSpaceId;
        return $agentConnectionOperation;
    }

    /**
     * A step a person triggers in a management screen: no tool call (no call provenance), the tool name
     * `person.<actionName>`, checked with the person's reach ({@see AgentConnectionReach::ofPerson()}).
     */
    public static function createForPerson(AgentConnection $agentConnection, string $capability, string $operation, string $actionName, int $actingAccountId, AgentConnectionReach $agentConnectionReach): static
    {
        $agentConnectionOperation = static::create($agentConnection, $capability, $operation, static::PERSON_TOOL_NAME_PREFIX . $actionName, $actingAccountId, null);
        $agentConnectionOperation->reach = $agentConnectionReach;
        return $agentConnectionOperation;
    }

    /** Whether a person triggered the step in a management screen ({@see createForPerson()}): never a tool call */
    public function isPersonStep(): bool
    {
        return $this->callProvenance === null && $this->reach !== null && str_starts_with($this->toolName, static::PERSON_TOOL_NAME_PREFIX);
    }

    public function getContentHash(): string
    {
        $contentText = $this->capability . '|' . $this->operation . '|' . $this->stepArguments->toStoredJson();
        $plainContentHash = hash('sha256', $contentText);
        $conversationId = $this->getConversationId();
        if ($conversationId === null || $conversationId <= 0) {
            return $plainContentHash;
        }
        // a private conversation keys the hash: the content cannot be confirmed by guessing
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aIConversationContentCodecService->calculateContentKeyHash($conversationId, $contentText, $plainContentHash);
    }

    public function getReach(): AgentConnectionReach
    {
        if ($this->reach !== null) {
            return $this->reach;
        }
        if ($this->callProvenance === null) {
            $agentConnectionReach = AgentConnectionReach::inSpace($this->agentSpaceId);
            // a step approved after a chat turn (Slack) runs on the conversation's own chat connection like its turn did
            if ($this->approvedRequestId !== null && $this->capability === AgentConnectionPermission::CAPABILITY_CHAT) {
                $agentConnectionReach->originChatConversationId = $this->originConversationId;
            }
            return $agentConnectionReach;
        }
        $agentConnectionReach = AgentConnectionReach::ofCall($this->callProvenance);
        if ($this->isOwnerRequestCandidate()) {
            return $agentConnectionReach->withOwnerRequest((int)$this->agentConnection->id, $this->capability, $this->operation);
        }
        return $agentConnectionReach;
    }

    /**
     * Whether this step may run on the owner's explicit request: the call named the connection, the step creates or
     * sends something new, and the turn's message is the acting account's own text (a message the injection check
     * blocked never counts). Who owns the connection, its purpose and the switch are checked by the gate.
     *
     * The invariant this rests on: only the account a conversation belongs to writes its user TEXT rows
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage::isOwnerText()}). In a chat thread
     * every person has a conversation of their own, and another person's message, a read-along line, a signal or a
     * platform row is never a user TEXT row there. Anything that lets another author write such a row turns their words
     * into this request.
     */
    public function isOwnerRequestCandidate(): bool
    {
        if (!$this->isConnectionNamedByCall || $this->callProvenance === null || !isset($this->agentConnection->id)
            || !in_array($this->operation, AgentConnectionAccess::OWNER_REQUEST_OPERATIONS, true)) {
            return false;
        }
        // the owner's click on the stored step (only the step's owner runs it, AgentStepConfirmationsService::execute())
        if ($this->callProvenance->stepConfirmationId !== null) {
            return $this->callProvenance->conversationOwnerAccountId !== null && (int)$this->callProvenance->conversationOwnerAccountId === (int)$this->actingAccountId;
        }
        $sourceUserMessage = $this->callProvenance->sourceUserMessage;
        if ($sourceUserMessage === null || !$sourceUserMessage->isOwnerText()) {
            return false;
        }
        $conversation = $this->callProvenance->conversation;
        $agentWorkingState = $conversation instanceof AIConversation ? $conversation->getAgentWorkingState() : null;
        return $agentWorkingState === null || !$agentWorkingState->isOwnerMessageSecurityFiltered($sourceUserMessage->indexInConversation ?? null);
    }

    public function getConversationId(): ?int
    {
        return $this->callProvenance?->conversationId ?? $this->callProvenance?->rootConversationId ?? $this->originConversationId;
    }
}
