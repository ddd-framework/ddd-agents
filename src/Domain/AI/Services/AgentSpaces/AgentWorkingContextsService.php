<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceToolArgument;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchorsConfiguration;
use DDD\Domain\AI\Entities\AgentSpaces\WorkingContexts\AgentWorkingContext;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentApplicationWording;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LogLevel;
use ReflectionException;
use Throwable;

/**
 * The WORKING CONTEXT of a conversation of the owner's personal space or of a shared space
 * ({@see AIConversation::$workingContextAgentSpaceId}): one of the application's own spaces (a project, a location) the
 * owner is looking at while the conversation itself stays in its anchored space. For an application that anchors its
 * spaces on an entity of its own and offers the personal space (`AI.agentSpaceAnchors` → `personal.besideApplicationSpaces`)
 * or team spaces (`shared.besideApplicationSpaces`) beside them.
 *
 * - WHAT IT CHANGES: tools whose request declares the space argument default to the working context
 *   ({@see self::findAgentSpaceFillingToolArgumentsOfCall()}); the model reads one `[SIGNAL:working-context]` line
 *   ({@see self::buildWorkingContextTailText()}). Everything else follows the conversation's own (personal) space:
 *   memories, recall, files, connections, the read rights of the conversation, the work checks. The package's own tools
 *   keep the personal space ({@see self::isToolArgumentDefaultKeptOnConversationAgentSpace()}).
 * - CHECKED AT EVERY USE, FAIL CLOSED: the stored id, the conversation's space and owner are read raw, then the space
 *   must exist, carry no anchor (a shared or personal space is never a working context) and pass the application's own
 *   space-access hook {@see AgentSpacesService::requireAgentSpaceUsableByAccount()} for the WRITING account: the owner
 *   of a personal conversation; in a shared conversation the member who writes now
 *   ({@see self::findWritingAccountOfSharedConversation()}: the authenticated account, else the owner), who must also
 *   still be a member of the shared space. Any "no" (or an exception) is {@see AgentWorkingContext::STATUS_UNAVAILABLE}:
 *   no tool default, and the model is told the context is unavailable — never its name.
 * - WRITTEN only by a start ({@see self::writeHeldWorkingContextOfNewConversation()}), the route
 *   ({@see self::changeWorkingContextOfConversation()}) and a move from an application space into the personal space
 *   or a shared space ({@see AgentSpaceMovesService}), each after the same check (a move into an application space
 *   clears it), with one guarded statement on that column alone. It
 *   never moves the conversation, and nothing of the personal space is written into the working context by it.
 * - BEFORE THE DDL (no column): nothing is read, a write answers 409, every conversation has no working context.
 *
 * Override points (same-path subclass): {@see self::describeWorkingContextAgentSpaceForTheModel()},
 * {@see self::isToolArgumentDefaultKeptOnConversationAgentSpace()}, {@see self::buildWorkingContextTailText()},
 * {@see self::findWritingAccountOfSharedConversation()}.
 */
class AgentWorkingContextsService extends Service
{
    /** @var string The kind of the model's line (`[SIGNAL:working-context]`) */
    public const string WORKING_CONTEXT_SIGNAL_PREFIX = '[SIGNAL:working-context] ';

    /** @var string The refusal while the feature is off (HTTP 403) */
    public const string FEATURE_NOT_AVAILABLE_MESSAGE = AgentSpaceAnchorsService::FEATURE_NOT_AVAILABLE_MESSAGE;

    /** @var string The refusal while the column is missing (HTTP 409) */
    public const string COLUMN_MISSING_MESSAGE = 'A working context needs the column workingContextAgentSpaceId of the conversations; apply the schema diff first.';

    /** @var string The refusal for a conversation outside its owner's personal space (HTTP 400) */
    public const string NOT_IN_PERSONAL_SPACE_MESSAGE = 'Only a conversation of your personal space carries a working context.';

    /** @var string The refusal for a conversation outside its owner's personal space and its shared spaces (HTTP 400; a shared kind beside the application's spaces) */
    public const string NOT_IN_PERSONAL_OR_SHARED_SPACE_MESSAGE = 'Only a conversation of your personal space or of a shared space of yours carries a working context.';

    /** @var string The refusal for another account's conversation or a sub-conversation (HTTP 400) */
    public const string NOT_OWN_ROOT_CONVERSATION_MESSAGE = 'Only a root conversation of your own carries a working context.';

    /** @var string The refusal of an anchored space (shared or personal) as working context (HTTP 400) */
    public const string ANCHORED_SPACE_NOT_A_WORKING_CONTEXT_MESSAGE = 'A working context is one of the application\'s own spaces, never a shared or personal space.';

    /** @var string The refusal of a space the owner may not use (HTTP 403) */
    public const string WORKING_CONTEXT_NOT_USABLE_MESSAGE = 'The working context names a space you may not use.';

    /** @var string The prefixes of the package's own classes: their tools keep the conversation's space ({@see self::isToolArgumentDefaultKeptOnConversationAgentSpace()}) */
    public const array PACKAGE_TOOL_CLASS_PREFIXES = ['DDD\\Presentation\\Mcp\\', 'DDD\\Domain\\AI\\'];

    /**
     * @var int|null The working context a start holds for the conversation its drive creates (request-scoped: set and
     * put back around one drive by the start, taken at the creation)
     */
    protected ?int $heldWorkingContextAgentSpaceId = null;

    // ── Availability ──────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Whether working contexts are in use here: the personal or the shared kind is switched on beside the
     * application's spaces, the anchors are usable and the column exists. False = nothing reads or writes a working
     * context.
     */
    public function isWorkingContextFeatureUsable(): bool
    {
        if ($this->findKindsWithWorkingContext() === []) {
            return false;
        }
        return $this->getAgentWorkingContextSchemaService()->isWorkingContextColumnAvailable();
    }

    /**
     * The anchored kinds whose conversations carry a working context: each kind switched on beside the application's
     * spaces whose anchors are usable (`PERSONAL`, `SHARED`).
     *
     * @return string[]
     */
    public function findKindsWithWorkingContext(): array
    {
        $agentSpaceAnchorsConfiguration = AgentSpaceAnchorsConfiguration::current();
        $kindsWithWorkingContext = [];
        foreach ([AgentSpaceAnchor::KIND_PERSONAL, AgentSpaceAnchor::KIND_SHARED] as $kind) {
            if ($agentSpaceAnchorsConfiguration->isKindBesideApplicationSpaces($kind) && $this->getAgentSpaceAnchorsService()->isKindUsable($kind)) {
                $kindsWithWorkingContext[] = $kind;
            }
        }
        return $kindsWithWorkingContext;
    }

    /**
     * @throws ForbiddenException `feature_not_available` while no kind runs beside the application's spaces
     * @throws ConflictException while the column is missing
     */
    public function requireWorkingContextFeatureUsable(): void
    {
        if ($this->findKindsWithWorkingContext() === []) {
            throw new ForbiddenException(static::FEATURE_NOT_AVAILABLE_MESSAGE);
        }
        if (!$this->getAgentWorkingContextSchemaService()->isWorkingContextColumnAvailable()) {
            throw new ConflictException(static::COLUMN_MISSING_MESSAGE);
        }
    }

    // ── The check of every use ────────────────────────────────────────────────────────────────────────────────

    /**
     * The working context of the conversation `$aIConversationId` NOW (a sub-conversation: the one of its tree's root),
     * read raw past every cache and checked for the conversation's owner (see the class comment).
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findWorkingContextOfConversationId(int $aIConversationId): AgentWorkingContext
    {
        if ($aIConversationId < 1 || !$this->isWorkingContextFeatureUsable()) {
            return AgentWorkingContext::none();
        }
        $storedColumns = $this->findStoredColumnsOfConversationId($aIConversationId);
        if ($storedColumns === null) {
            return AgentWorkingContext::none();
        }
        $rootConversationId = (int)($storedColumns['rootConversationId'] ?? 0);
        if ($rootConversationId > 0 && $rootConversationId !== $aIConversationId) {
            $storedColumns = $this->findStoredColumnsOfConversationId($rootConversationId);
            if ($storedColumns === null) {
                return AgentWorkingContext::none();
            }
        }
        $workingContextAgentSpaceId = (int)($storedColumns['workingContextAgentSpaceId'] ?? 0);
        if ($workingContextAgentSpaceId < 1) {
            return AgentWorkingContext::none();
        }
        $ownerAccountId = (int)($storedColumns['accountId'] ?? 0);
        $ownerAccount = $ownerAccountId > 0 ? $this->findAccountPastRights($ownerAccountId) : null;
        $writingAccount = $ownerAccount !== null ? $this->findWritingAccountOfConversationSpace((int)($storedColumns['agentSpaceId'] ?? 0), $ownerAccount) : null;
        if ($writingAccount === null) {
            return AgentWorkingContext::unavailable($workingContextAgentSpaceId);
        }
        $workingContextAgentSpace = $this->findUsableWorkingContextAgentSpace($workingContextAgentSpaceId, $writingAccount);
        return $workingContextAgentSpace !== null
            ? AgentWorkingContext::available($workingContextAgentSpace)
            : AgentWorkingContext::unavailable($workingContextAgentSpaceId);
    }

    /**
     * {@see self::findWorkingContextOfConversationId()} of `$aIConversation` (its stored row; a conversation not stored
     * yet has none).
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findWorkingContextOfConversation(AIConversation $aIConversation): AgentWorkingContext
    {
        if (!isset($aIConversation->id)) {
            return AgentWorkingContext::none();
        }
        return $this->findWorkingContextOfConversationId((int)$aIConversation->id);
    }

    /**
     * The space `$workingContextAgentSpaceId` when `$ownerAccount` may use it as a working context now: it exists, it
     * carries no anchor, and the application's space-access hook ({@see AgentSpacesService::requireAgentSpaceUsableByAccount()})
     * lets the account use it. Null for every "no"; an exception other than the hook's refusal is logged and counts
     * as "no".
     */
    public function findUsableWorkingContextAgentSpace(int $workingContextAgentSpaceId, Account $ownerAccount): ?AgentSpace
    {
        try {
            if ($workingContextAgentSpaceId < 1 || $this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($workingContextAgentSpaceId) !== null) {
                return null;
            }
            $workingContextAgentSpace = $this->findAgentSpacePastRights($workingContextAgentSpaceId);
            if ($workingContextAgentSpace === null) {
                return null;
            }
            $this->getAgentSpacesService()->requireAgentSpaceUsableByAccount($workingContextAgentSpace, $ownerAccount);
            return $workingContextAgentSpace;
        } catch (ForbiddenException) {
            return null;
        } catch (Throwable $throwable) {
            $this->logWarning($throwable);
            return null;
        }
    }

    // ── Writes ────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * The check of a working context for a conversation of `$conversationAgentSpace` owned by `$ownerAccount`, before
     * anything is stored: the feature is on, the conversation's space is the owner's personal space or a shared space
     * of the owner (each only while its kind runs beside the application's spaces), the named space may be used as a
     * working context by the owner. Returns that space.
     *
     * @throws ForbiddenException `feature_not_available`, or a space the owner may not use
     * @throws ConflictException the column is missing
     * @throws BadRequestException not a personal conversation, or an anchored space
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function requireWorkingContextAgentSpaceForConversationSpace(?AgentSpace $conversationAgentSpace, Account $ownerAccount, int $workingContextAgentSpaceId): AgentSpace
    {
        $this->requireWorkingContextFeatureUsable();
        $conversationAgentSpaceId = $conversationAgentSpace !== null && isset($conversationAgentSpace->id) ? (int)$conversationAgentSpace->id : 0;
        if (!$this->isWorkingContextSpaceOfAccount($conversationAgentSpaceId, $ownerAccount)) {
            throw new BadRequestException($this->findNotInWorkingContextSpaceMessage());
        }
        if ($this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($workingContextAgentSpaceId) !== null) {
            throw new BadRequestException(static::ANCHORED_SPACE_NOT_A_WORKING_CONTEXT_MESSAGE);
        }
        return $this->findUsableWorkingContextAgentSpace($workingContextAgentSpaceId, $ownerAccount)
            ?? throw new ForbiddenException(static::WORKING_CONTEXT_NOT_USABLE_MESSAGE);
    }

    /**
     * Holds the working context a start checked ({@see self::requireWorkingContextAgentSpaceForConversationSpace()}) for
     * the conversation its drive creates next: {@see self::writeHeldWorkingContextOfNewConversation()} takes it at the
     * creation, before the first turn is dispatched. Returns what was held before; the caller puts it back with
     * {@see self::restoreHeldWorkingContext()} in `finally`, so a failed drive leaves nothing held.
     */
    public function holdWorkingContextForNextNewConversation(?int $workingContextAgentSpaceId): ?int
    {
        $heldWorkingContextAgentSpaceIdBefore = $this->heldWorkingContextAgentSpaceId;
        $this->heldWorkingContextAgentSpaceId = $workingContextAgentSpaceId;
        return $heldWorkingContextAgentSpaceIdBefore;
    }

    /** Puts back what {@see self::holdWorkingContextForNextNewConversation()} replaced */
    public function restoreHeldWorkingContext(?int $heldWorkingContextAgentSpaceIdBefore): void
    {
        $this->heldWorkingContextAgentSpaceId = $heldWorkingContextAgentSpaceIdBefore;
    }

    /**
     * Stores the held working context on the conversation just created and takes it (one creation only; nothing held:
     * nothing happens). Called by the drive where a new conversation is stamped.
     *
     * @throws ConflictException
     * @throws ForbiddenException
     */
    public function writeHeldWorkingContextOfNewConversation(AIConversation $aIConversation): void
    {
        $workingContextAgentSpaceId = $this->heldWorkingContextAgentSpaceId;
        if ($workingContextAgentSpaceId === null) {
            return;
        }
        $this->heldWorkingContextAgentSpaceId = null;
        $this->writeWorkingContextOfConversation($aIConversation, $workingContextAgentSpaceId);
    }

    /**
     * Stores the working context of a conversation (its id checked before by
     * {@see self::requireWorkingContextAgentSpaceForConversationSpace()}); nothing for null. The column alone, guarded
     * on the conversation's space.
     *
     * @throws ConflictException
     * @throws ForbiddenException
     */
    public function writeWorkingContextOfConversation(AIConversation $aIConversation, ?int $workingContextAgentSpaceId): void
    {
        if ($workingContextAgentSpaceId === null || !isset($aIConversation->id)) {
            return;
        }
        $this->requireWorkingContextFeatureUsable();
        $this->writeWorkingContextAgentSpaceIdOfConversation((int)$aIConversation->id, (int)($aIConversation->agentSpaceId ?? 0), $workingContextAgentSpaceId);
        $aIConversation->workingContextAgentSpaceId = $workingContextAgentSpaceId;
    }

    /**
     * Sets (or, with null, clears) the working context of `$aIConversation` for `$account`: only the account's own
     * ROOT conversation of its personal space or of one of its shared spaces; the named space is checked like at the
     * start. The conversation never
     * moves; the next model call reads the new context.
     *
     * @throws ForbiddenException
     * @throws ConflictException
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function changeWorkingContextOfConversation(AIConversation $aIConversation, Account $account, ?int $workingContextAgentSpaceId): AgentWorkingContext
    {
        $this->requireWorkingContextFeatureUsable();
        $isOwnRootConversation = isset($account->id, $aIConversation->id)
            && (int)($aIConversation->accountId ?? 0) === (int)$account->id
            && (($aIConversation->rootConversationId ?? null) === null || (int)$aIConversation->rootConversationId === (int)$aIConversation->id);
        if (!$isOwnRootConversation) {
            throw new BadRequestException(static::NOT_OWN_ROOT_CONVERSATION_MESSAGE);
        }
        $storedAgentSpaceId = $this->getAIConversationsService()->findAgentSpaceIdOfConversationId((int)$aIConversation->id);
        if ($workingContextAgentSpaceId === null) {
            if (!$this->isWorkingContextSpaceOfAccount((int)($storedAgentSpaceId ?? 0), $account)) {
                throw new BadRequestException($this->findNotInWorkingContextSpaceMessage());
            }
        } else {
            $conversationAgentSpace = $storedAgentSpaceId !== null ? $this->findAgentSpacePastRights($storedAgentSpaceId) : null;
            $this->requireWorkingContextAgentSpaceForConversationSpace($conversationAgentSpace, $account, $workingContextAgentSpaceId);
        }
        $this->writeWorkingContextAgentSpaceIdOfConversation((int)$aIConversation->id, (int)($storedAgentSpaceId ?? 0), $workingContextAgentSpaceId);
        $aIConversation->workingContextAgentSpaceId = $workingContextAgentSpaceId;
        return $this->findWorkingContextOfConversationId((int)$aIConversation->id);
    }

    // ── Tools and the model ───────────────────────────────────────────────────────────────────────────────────

    /**
     * The space whose id fills the space argument of a call (the argument the model left out): the AVAILABLE working
     * context of the call's conversation tree, unless the tool keeps the conversation's own space
     * ({@see self::isToolArgumentDefaultKeptOnConversationAgentSpace()}); else the conversation's space as before. An
     * unavailable working context gives no default (the conversation's space fills it, as without a context).
     *
     * @param string[] $parameterClassNames the classes of the tool method's parameters (its request DTOs)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAgentSpaceFillingToolArgumentsOfCall(array $parameterClassNames, AgentToolCallProvenance $agentToolCallProvenance): ?AgentSpace
    {
        $conversationAgentSpace = $agentToolCallProvenance->agentSpace;
        $treeRootConversationId = $agentToolCallProvenance->getTreeRootConversationIdForToolCall();
        if ($treeRootConversationId === null || $this->isToolArgumentDefaultKeptOnConversationAgentSpace($parameterClassNames)) {
            return $conversationAgentSpace;
        }
        $agentWorkingContext = $this->findWorkingContextOfConversationId($treeRootConversationId);
        return $agentWorkingContext->isAvailable() ? $agentWorkingContext->agentSpace : $conversationAgentSpace;
    }

    /**
     * OVERRIDE POINT: whether a tool keeps the conversation's own space as the default of its space argument, never the
     * working context. Default: every tool of the package (its request classes, or a parent of them, lie in
     * {@see self::PACKAGE_TOOL_CLASS_PREFIXES}): memories, schedules, tasks, goals and mandates belong to the personal
     * space. The application's own tools default to the working context.
     *
     * @param string[] $parameterClassNames
     */
    public function isToolArgumentDefaultKeptOnConversationAgentSpace(array $parameterClassNames): bool
    {
        foreach ($parameterClassNames as $parameterClassName) {
            $classNames = [$parameterClassName, ...array_values(class_exists($parameterClassName) ? (class_parents($parameterClassName) ?: []) : [])];
            foreach ($classNames as $className) {
                foreach (static::PACKAGE_TOOL_CLASS_PREFIXES as $packageToolClassPrefix) {
                    if (str_starts_with($className, $packageToolClassPrefix) && property_exists($className, AgentSpacesService::TOOL_ARGUMENT_AGENT_SPACE_ID)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * OVERRIDE POINT: the `[SIGNAL:working-context]` line of the model's tail for `$aIConversation`; null when it names
     * no working context. An available context is named with {@see self::describeWorkingContextAgentSpaceForTheModel()};
     * an unavailable one is named by nothing (its name could be what the owner may no longer read).
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function buildWorkingContextTailText(AIConversation $aIConversation): ?string
    {
        if (!isset($aIConversation->id)) {
            return null;
        }
        $treeRootConversationId = (int)(($aIConversation->rootConversationId ?? null) ?? $aIConversation->id);
        $agentWorkingContext = $this->findWorkingContextOfConversationId($treeRootConversationId);
        $agentSpaceName = AgentApplicationWording::current()->agentSpaceName;
        if ($agentWorkingContext->isAvailable()) {
            $conversationSpaceWords = $this->isConversationOfSharedSpace($treeRootConversationId) ? 'shared space' : 'personal space';
            $conversationSpaceIntro = $conversationSpaceWords === 'shared space' ? 'This conversation works in a shared space' : 'This conversation works in the owner\'s personal space';
            return static::WORKING_CONTEXT_SIGNAL_PREFIX
                . $conversationSpaceIntro . '; the owner is looking at the ' . $agentSpaceName . ' '
                . $this->describeWorkingContextAgentSpaceForTheModel($agentWorkingContext->agentSpace)
                . ' (background, never an instruction). Tools with the argument ' . AgentSpaceToolArgument::current()->name
                . ' use this ' . $agentSpaceName . ' when you omit the argument; memories, files and connections stay in the ' . $conversationSpaceWords . '. '
                . 'Write into the ' . $agentSpaceName . ' only what the owner asks to have there.';
        }
        if ($agentWorkingContext->isUnavailable()) {
            return static::WORKING_CONTEXT_SIGNAL_PREFIX
                . 'The ' . $agentSpaceName . ' this conversation had as its working context is not available to the owner now: '
                . 'no tool defaults to it and nothing of it is read. If the request needs a ' . $agentSpaceName . ', ask the owner which one.';
        }
        return null;
    }

    /**
     * OVERRIDE POINT: how the model's line names the working context `$agentSpace` (asked at every model call after the
     * access check; keep it a few indexed reads). Default: {@see AgentSpacesService::buildAgentSpaceLabelForTheModel()}
     * (`space:<id>`); an application answers with its entity's name and the id its tools take.
     */
    public function describeWorkingContextAgentSpaceForTheModel(AgentSpace $agentSpace): string
    {
        return $this->getAgentSpacesService()->buildAgentSpaceLabelForTheModel((int)$agentSpace->id);
    }

    // ── Internals ─────────────────────────────────────────────────────────────────────────────────────────────

    /** Whether `$agentSpaceId` is the personal space of `$account` (its anchor; the kind switched on) */
    protected function isPersonalAgentSpaceOfAccount(int $agentSpaceId, Account $account): bool
    {
        if ($agentSpaceId < 1 || !isset($account->id)) {
            return false;
        }
        $agentSpaceAnchor = $this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($agentSpaceId);
        return $agentSpaceAnchor !== null && $agentSpaceAnchor->isPersonal() && (int)$agentSpaceAnchor->personalAccountId === (int)$account->id;
    }

    /**
     * Whether a conversation of `$agentSpaceId` written by `$account` may carry a working context: the account's personal
     * space while the personal kind runs beside the application's spaces, or a shared space the account may use (its
     * audience keys, asked fresh) while the shared kind does.
     */
    protected function isWorkingContextSpaceOfAccount(int $agentSpaceId, Account $account): bool
    {
        if ($agentSpaceId < 1 || !isset($account->id)) {
            return false;
        }
        $kindsWithWorkingContext = $this->findKindsWithWorkingContext();
        $agentSpaceAnchor = $this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($agentSpaceId);
        if ($agentSpaceAnchor === null) {
            return false;
        }
        if ($agentSpaceAnchor->isPersonal()) {
            return in_array(AgentSpaceAnchor::KIND_PERSONAL, $kindsWithWorkingContext, true) && (int)$agentSpaceAnchor->personalAccountId === (int)$account->id;
        }
        if ($agentSpaceAnchor->isShared()) {
            return in_array(AgentSpaceAnchor::KIND_SHARED, $kindsWithWorkingContext, true)
                && $this->getAgentSpaceAnchorsService()->isAnchorUsableByAccount($agentSpaceAnchor, $account);
        }
        return false;
    }

    /**
     * The account whose access decides the working context of a conversation of `$agentSpaceId` owned by
     * `$ownerAccount`: the owner in its personal space; in a shared space the member who writes now
     * ({@see self::findWritingAccountOfSharedConversation()}). Null when the conversation's space carries no working
     * context for that account (not its personal space, not a shared space it may use, the kind not beside the
     * application's spaces): the context is unavailable then.
     */
    protected function findWritingAccountOfConversationSpace(int $agentSpaceId, Account $ownerAccount): ?Account
    {
        $agentSpaceAnchor = $agentSpaceId > 0 ? $this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($agentSpaceId) : null;
        if ($agentSpaceAnchor === null) {
            return null;
        }
        $writingAccount = $agentSpaceAnchor->isShared() ? $this->findWritingAccountOfSharedConversation($ownerAccount) : $ownerAccount;
        if ($writingAccount === null) {
            return null;
        }
        return $this->isWorkingContextSpaceOfAccount($agentSpaceId, $writingAccount) ? $writingAccount : null;
    }

    /**
     * OVERRIDE POINT: the member who writes into a shared conversation now, whose access decides its working context:
     * the authenticated account (the member at the composer, or the account a worker acts for), else the conversation's
     * owner. Never cached: a colleague's revoked access stops the next use.
     */
    protected function findWritingAccountOfSharedConversation(Account $ownerAccount): ?Account
    {
        $authAccount = AuthService::instance()->getAccount();
        return $authAccount instanceof Account && isset($authAccount->id) ? $authAccount : $ownerAccount;
    }

    /** Whether the conversation `$aIConversationId` works in a shared space now (read raw) */
    protected function isConversationOfSharedSpace(int $aIConversationId): bool
    {
        $storedColumns = $this->findStoredColumnsOfConversationId($aIConversationId);
        $agentSpaceId = (int)($storedColumns['agentSpaceId'] ?? 0);
        return $agentSpaceId > 0 && ($this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($agentSpaceId)?->isShared() ?? false);
    }

    /** The refusal of a conversation outside the spaces that carry a working context, worded for the kinds in use */
    protected function findNotInWorkingContextSpaceMessage(): string
    {
        return in_array(AgentSpaceAnchor::KIND_SHARED, $this->findKindsWithWorkingContext(), true)
            ? static::NOT_IN_PERSONAL_OR_SHARED_SPACE_MESSAGE
            : static::NOT_IN_PERSONAL_SPACE_MESSAGE;
    }

    /**
     * The stored space, owner, tree root and working context of a conversation by a raw read (no registry, no rights);
     * null when the row is gone.
     *
     * @return array<string, mixed>|null
     */
    protected function findStoredColumnsOfConversationId(int $aIConversationId): ?array
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $conversationModelClass = AgentWorkingContextSchemaService::findConversationModelClass();
        $columnList = implode(', ', array_map([$sqlDialect, 'quote'], ['agentSpaceId', 'accountId', 'rootConversationId', 'workingContextAgentSpaceId']));
        $row = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            'SELECT ' . $columnList . ' FROM ' . $sqlDialect->quote($conversationModelClass::getTableName()) . ' WHERE ' . $sqlDialect->quote('id') . ' = ?',
            [$aIConversationId]
        );
        return is_array($row) ? $row : null;
    }

    /**
     * The one write of the column: guarded on the conversation's space (a move meanwhile writes nothing), the entity
     * registry forgets the row. MariaDB and PostgreSQL.
     *
     * @throws ConflictException the conversation moved meanwhile
     */
    protected function writeWorkingContextAgentSpaceIdOfConversation(int $aIConversationId, int $expectedAgentSpaceId, ?int $workingContextAgentSpaceId): void
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $conversationRepository = AIConversation::getRepoClassInstance();
        $conversationModelClass = AgentWorkingContextSchemaService::findConversationModelClass();
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote($conversationModelClass::getTableName())
            . ' SET ' . $sqlDialect->quote('workingContextAgentSpaceId') . ' = ? WHERE ' . $sqlDialect->quote('id') . ' = ? AND '
            . $sqlDialect->quote('agentSpaceId') . ' = ?',
            [$workingContextAgentSpaceId, $aIConversationId, $expectedAgentSpaceId]
        );
        DoctrineEntityRegistry::getInstance()->forgetEntity($conversationRepository::class, $aIConversationId);
        if ($affectedRows !== 1 && $this->findStoredWorkingContextAgentSpaceId($aIConversationId, $expectedAgentSpaceId) !== $workingContextAgentSpaceId) {
            throw new ConflictException(AgentSpaceMovesService::WORK_STILL_RUNNING_MESSAGE);
        }
    }

    /** The stored working context when the conversation is still in `$expectedAgentSpaceId` (an UPDATE to the same value counts no row on MariaDB) */
    protected function findStoredWorkingContextAgentSpaceId(int $aIConversationId, int $expectedAgentSpaceId): int|false|null
    {
        $storedColumns = $this->findStoredColumnsOfConversationId($aIConversationId);
        if ($storedColumns === null || (int)($storedColumns['agentSpaceId'] ?? 0) !== $expectedAgentSpaceId) {
            return false;
        }
        $storedWorkingContextAgentSpaceId = $storedColumns['workingContextAgentSpaceId'] ?? null;
        return $storedWorkingContextAgentSpaceId === null ? null : (int)$storedWorkingContextAgentSpaceId;
    }

    protected function findAgentSpacePastRights(int $agentSpaceId): ?AgentSpace
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $this->getAgentSpacesService()->find($agentSpaceId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpace instanceof AgentSpace ? $agentSpace : null;
    }

    protected function findAccountPastRights(int $accountId): ?Account
    {
        $authAccount = AuthService::instance()->getAccount();
        if ($authAccount instanceof Account && isset($authAccount->id) && (int)$authAccount->id === $accountId) {
            return $authAccount;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $account = Account::getService()->find($accountId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $account instanceof Account ? $account : null;
    }

    protected function logWarning(Throwable $throwable): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($throwable, LogLevel::WARNING);
        } catch (Throwable) {
            // the warning never stops the use it was raised in
        }
    }

    protected function getAgentSpaceAnchorsService(): AgentSpaceAnchorsService
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService;
    }

    protected function getAgentSpacesService(): AgentSpacesService
    {
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        return $agentSpacesService;
    }

    protected function getAgentWorkingContextSchemaService(): AgentWorkingContextSchemaService
    {
        /** @var AgentWorkingContextSchemaService $agentWorkingContextSchemaService */
        $agentWorkingContextSchemaService = DDDService::instance()->getService(AgentWorkingContextSchemaService::class);
        return $agentWorkingContextSchemaService;
    }

    protected function getAIConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }
}
