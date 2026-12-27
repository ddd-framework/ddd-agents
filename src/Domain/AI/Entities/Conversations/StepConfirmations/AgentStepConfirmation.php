<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\StepConfirmations;

use Throwable;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * One step of an attended chat that waits for the owner's click: a tool that needs the owner's confirmation stores exactly the call it was asked to make — tool, arguments, their
 * hash — and the chat shows it in a tool-built widget with "Ausführen". The click runs the STORED step, once, after a
 * compare-and-set on the row; nothing the model writes afterwards can change what runs. Replaces the decision model's
 * reading of the chat for the chat channel; a phone call keeps the decision model.
 *
 * @property AgentStepConfirmations $parent
 * @method AgentStepConfirmations getParent()
 * @method static AgentStepConfirmationsService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['aiConversationId', 'status'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['accountId', 'status'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentStepConfirmation::class)]
class AgentStepConfirmation extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string Waits for the owner's click */
    public const string STATUS_OPEN = 'OPEN';

    /** @var string Clicked: the stored step is running */
    public const string STATUS_RUNNING = 'RUNNING';

    /** @var string Clicked and run */
    public const string STATUS_EXECUTED = 'EXECUTED';

    /** @var string Clicked, but the step failed when it ran */
    public const string STATUS_FAILED = 'FAILED';

    /** @var string The owner discarded it */
    public const string STATUS_DISCARDED = 'DISCARDED';

    /** @var string Not clicked in time */
    public const string STATUS_EXPIRED = 'EXPIRED';

    /** @var string A later call of the same tool in the conversation asked again; this one no longer runs */
    public const string STATUS_SUPERSEDED = 'SUPERSEDED';

    /** @var int Minutes after which a RUNNING step without an outcome counts as failed (a run of one tool call is far shorter) */
    public const int RUNNING_TIMEOUT_MINUTES = 15;

    /**
     * @var string How a run step was confirmed: the owner's own typed agreement in the chat
     *     (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`); a step without a channel was clicked
     */
    public const string CONFIRMATION_CHANNEL_TYPED = 'TYPED';

    /**
     * @var string The line of a waiting step the model reads ({@see buildWaitingStepShortLine()}): number, tool, target
     *     line, short form of the stored arguments
     */
    public const string WAITING_STEP_SHORT_LINE = '#%d %s (%s) — arguments: %s';

    /** @var int Characters of the stored arguments in {@see WAITING_STEP_SHORT_LINE} */
    public const int SHORT_TOOL_ARGUMENTS_CHARS = 200;

    /** @var int Characters of the target line in {@see WAITING_STEP_SHORT_LINE} */
    public const int SHORT_TARGET_LINE_CHARS = 160;

    public const array STATUSES = [
        self::STATUS_OPEN, self::STATUS_RUNNING, self::STATUS_EXECUTED, self::STATUS_FAILED, self::STATUS_DISCARDED,
        self::STATUS_EXPIRED, self::STATUS_SUPERSEDED,
    ];

    /** @var int|null The owner of the conversation: the only account whose click runs the step */
    public ?int $accountId;

    /** @var int|null The conversation the step was asked in */
    public ?int $aiConversationId;

    #[LazyLoad(repoType: LazyLoadRepo::DB)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AIConversation $aiConversation;

    /** @var string|null The tool call that asked (the model's call id) */
    #[Length(max: 120)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolCallId;

    #[Length(max: 120)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolName;

    /** @var string|null The package class the tool belongs to (the click runs it through this package only) */
    #[HideProperty]
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolPackageClass;

    /** @var string|null The exact arguments the step runs with, JSON */
    #[HideProperty]
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_MEDIUMTEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolArgumentsJson;

    /** @var string|null sha256 over the tool and its canonical arguments: the click sends it back */
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $contentHash;

    /** @var string|null What the step does, in one line (the tool's consent request) */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $targetLine;

    /** @var string|null What follows from it (the tool's consent request) */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $consequenceLine;

    /**
     * @var OwnerConsentLine|null The target line as a text key for the owner's screen (the tool's consent request);
     *     null = the tool passed a free line, the screen shows {@see $targetLine}
     */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?OwnerConsentLine $targetText;

    /** @var OwnerConsentLine|null The consequence line as a text key for the owner's screen; null = a free line */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?OwnerConsentLine $consequenceText;

    /**
     * @var AgentStepPreview|null A typed picture of what the step changes (the consent request's `stepPreview`): the
     *     widget draws a body per kind beside the two lines; null = the two lines alone. No column of its own: the
     *     repository keeps it under the key {@see DBAgentStepConfirmation::TARGET_TEXT_STEP_PREVIEW_KEY} of the
     *     {@see $targetText} JSON column, so it needs no schema change; a row without the key reads null
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?AgentStepPreview $preview;

    /**
     * @var string|null The stable key of the step's target (the consent request's `targetKey`: the record ids, the new
     *     value): a newer step of the same tool replaces an open one only when it means the same target
     */
    #[Length(max: 255)]
    #[HideProperty]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $targetKey;

    /**
     * @var string|null sha256 over the target key and the two lines the owner saw ({@see computeLinesHash()}): the click
     *     runs the step only while the tool, building its consent request again, still describes it the same way
     */
    #[Length(max: 64)]
    #[HideProperty]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $linesHash;

    /**
     * @var int|null The head of the bundle this step joined (the first step of the bundle, the one whose card the owner
     *     clicks); null on the head itself and on a step without a bundle. No column of its own: the repository keeps it
     *     under the key {@see DBAgentStepConfirmation::TARGET_TEXT_STEP_BUNDLE_KEY} of the `targetText` JSON column, so
     *     bundling needs no schema change and a row written before reads as a step without a bundle
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?int $bundleStepConfirmationId;

    /**
     * @var string|null The bundle key of the step (the consent request's `bundleKey`); null = no bundle. Stored like
     *     {@see $bundleStepConfirmationId}
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $bundleKey;

    /**
     * @var string|null The turn the step was asked in (the owner message that started it): only a step of the same turn
     *     joins a bundle. Stored like {@see $bundleStepConfirmationId}
     */
    #[HideProperty]
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $bundleTurnKey;

    /**
     * @var AgentStepChatCard|null The approval card of the step in a chat thread (Slack), with the token of its buttons;
     *     null while none was posted. No column of its own: the repository keeps it under the key
     *     {@see DBAgentStepConfirmation::TARGET_TEXT_CHAT_CARD_KEY} of the `targetText` JSON column. Never shown by the API
     */
    #[HideProperty]
    #[DatabaseColumn(ignoreProperty: true)]
    public ?AgentStepChatCard $chatCard;

    /**
     * @var string|null How the step was confirmed: {@see CONFIRMATION_CHANNEL_TYPED} when the owner's typed message in
     *     the chat confirmed it; null for a click (and every row written before). No column of its own: the repository
     *     keeps it under the key {@see DBAgentStepConfirmation::TARGET_TEXT_CONFIRMATION_KEY} of the `targetText` JSON
     *     column, so it needs no schema change
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $confirmationChannel;

    /**
     * @var int|null The owner's message row (its index in the conversation) that confirmed the step
     *     ({@see CONFIRMATION_CHANNEL_TYPED}); null for a click. Stored like {@see $confirmationChannel}
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?int $confirmingOwnerMessageIndex;

    /**
     * @var int|null The row of the step's tool call in the conversation (its index), where the step's card stands; set
     *     when the step is stored, null for a step stored before (its row is then read by its tool call id,
     *     {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService::findToolCallMessageIndexOfStep()}).
     *     Independent of the rows a turn has loaded: a compacted conversation no longer loads it. No column of its own:
     *     the repository keeps it under the key {@see DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY} of the
     *     `targetText` JSON column, so it needs no schema change
     */
    #[HideProperty]
    #[DatabaseColumn(ignoreProperty: true)]
    public ?int $toolCallMessageIndex;

    #[Length(max: 16)]
    #[Choice(choices: self::STATUSES)]
    public string $status = self::STATUS_OPEN;

    public ?DateTime $expiresAt;

    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $answeredByAccountId;

    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $answeredAt;

    /** @var string|null The first lines of the step's result (or its failure), as the owner and the agent read them */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $resultExcerpt;

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN && !$this->isExpired();
    }

    /** Whether the owner's typed message in the chat confirmed the step (not a click) */
    public function isConfirmedByTypedAgreement(): bool
    {
        return ($this->confirmationChannel ?? null) === self::CONFIRMATION_CHANNEL_TYPED;
    }

    public function isExpired(): bool
    {
        $expiresAt = $this->expiresAt ?? null;
        return $expiresAt !== null && $expiresAt < new DateTime();
    }

    /**
     * Whether a RUNNING step stopped without an outcome (the worker or the request died during the run): its claim is
     * older than {@see RUNNING_TIMEOUT_MINUTES}.
     */
    public function isRunningPastTimeout(): bool
    {
        $answeredAt = $this->answeredAt ?? null;
        return $this->status === self::STATUS_RUNNING
            && $answeredAt !== null
            && $answeredAt < (new DateTime())->modify('-' . static::RUNNING_TIMEOUT_MINUTES . ' minutes');
    }

    /** Whether the step heads a bundle: it carries a bundle key and points at no other step */
    public function isBundleHead(): bool
    {
        return ($this->bundleKey ?? null) !== null && ($this->bundleStepConfirmationId ?? null) === null;
    }

    /** Whether the step joined the bundle of another step */
    public function isBundleMember(): bool
    {
        return ($this->bundleStepConfirmationId ?? null) !== null;
    }

    /** The id of the step whose card shows the bundle: the head's id for a member, the own id otherwise */
    public function getBundleHeadStepConfirmationId(): ?int
    {
        return $this->bundleStepConfirmationId ?? (isset($this->id) ? (int)$this->id : null);
    }

    /**
     * The hash of a bundle as the owner saw it: the id and the lines hash of every step, in order. The click sends it
     * back; a step that joined (or left) since then changes it.
     */
    public static function computeBundleHash(AgentStepConfirmations $bundleSteps): string
    {
        $stepParts = [];
        foreach ($bundleSteps->getElements() as $bundleStep) {
            $stepParts[] = (int)($bundleStep->id ?? 0) . ':' . ($bundleStep->linesHash ?? $bundleStep->contentHash ?? '');
        }
        return hash('sha256', implode("\n", $stepParts));
    }

    /**
     * The hash of what the owner saw: the target key and the two English lines of the consent request.
     *
     * @param OwnerConsentRequest $ownerConsentRequest
     * @return string
     */
    public static function computeLinesHash(OwnerConsentRequest $ownerConsentRequest, ?int $aiConversationId = null): string
    {
        return static::keyHashForPrivateConversation(
            $aiConversationId,
            hash('sha256', $ownerConsentRequest->targetKey . "\n" . $ownerConsentRequest->targetLine . "\n" . $ownerConsentRequest->consequenceLine)
        );
    }

    /**
     * A hash or key of a step as stored for the conversation: unchanged for an open conversation (or none given), the
     * keyed hash of the codec for a private one ({@see AIConversationContentCodecService::calculateContentKeyHash()}),
     * so a stored hash of a private step cannot be checked against guessed texts.
     */
    public static function keyHashForPrivateConversation(?int $aiConversationId, string $hashOrKey): string
    {
        if ($aiConversationId === null) {
            return $hashOrKey;
        }
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        try {
            $isContentPrivate = $aiConversationContentCodecService->isConversationContentPrivate($aiConversationId);
        } catch (Throwable) {
            // the setting of the conversation could not be read (no database): nothing is stored without it either
            return $hashOrKey;
        }
        // the keyed hash itself never falls back to the plain value
        return $isContentPrivate ? $aiConversationContentCodecService->calculateContentKeyHash($aiConversationId, $hashOrKey, $hashOrKey) : $hashOrKey;
    }

    /**
     * The hash of a step: the tool and its arguments with the keys sorted at every level.
     *
     * @param string $toolName
     * @param array<array-key, mixed> $toolArguments
     * @return string
     */
    public static function computeContentHash(string $toolName, array $toolArguments, ?int $aiConversationId = null): string
    {
        return static::keyHashForPrivateConversation(
            $aiConversationId,
            hash('sha256', $toolName . "\n" . (string)json_encode(static::sortKeysDeep($toolArguments), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
        );
    }

    /**
     * @param array<array-key, mixed> $toolArguments
     * @return array<array-key, mixed>
     */
    protected static function sortKeysDeep(array $toolArguments): array
    {
        if (!array_is_list($toolArguments)) {
            ksort($toolArguments);
        }
        foreach ($toolArguments as $key => $value) {
            if (is_array($value)) {
                $toolArguments[$key] = static::sortKeysDeep($value);
            }
        }
        return $toolArguments;
    }

    /** @return array<array-key, mixed> The stored arguments */
    public function getToolArguments(): array
    {
        $decoded = json_decode($this->toolArgumentsJson ?? '', true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The short form of the stored arguments the model reads beside a waiting step's number (the step list at the turn
     * start, the answer to a call that met a waiting step of its tool): the arguments as compact JSON, cut at
     * `$maximumCharacters` with "…". Pure; '' without stored arguments.
     */
    public function buildShortToolArguments(int $maximumCharacters = self::SHORT_TOOL_ARGUMENTS_CHARS): string
    {
        $toolArguments = $this->getToolArguments();
        if ($toolArguments === []) {
            return '';
        }
        $argumentsJson = (string)json_encode($toolArguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return mb_strlen($argumentsJson) > $maximumCharacters ? rtrim(mb_substr($argumentsJson, 0, max(1, $maximumCharacters - 1))) . '…' : $argumentsJson;
    }

    /**
     * The line of a waiting step the model reads ({@see WAITING_STEP_SHORT_LINE}): number, tool, target line (cut at
     * {@see SHORT_TARGET_LINE_CHARS}) and the short form of the stored arguments ({@see buildShortToolArguments()}).
     */
    public function buildWaitingStepShortLine(): string
    {
        $targetLine = trim((string)($this->targetLine ?? ''));
        if (mb_strlen($targetLine) > static::SHORT_TARGET_LINE_CHARS) {
            $targetLine = rtrim(mb_substr($targetLine, 0, static::SHORT_TARGET_LINE_CHARS - 1)) . '…';
        }
        $shortToolArguments = $this->buildShortToolArguments();
        return sprintf(
            static::WAITING_STEP_SHORT_LINE,
            (int)($this->id ?? 0),
            (string)($this->toolName ?? ''),
            $targetLine !== '' ? $targetLine : '-',
            $shortToolArguments !== '' ? $shortToolArguments : '{}'
        );
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
