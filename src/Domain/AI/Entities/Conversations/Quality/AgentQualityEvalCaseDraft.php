<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilityLoad;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCounts;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The draft of an evaluation case made from one turn of a stored conversation: the owner's text of that turn as the
 * prompt, the agent space and purpose of the conversation, and what the agent did in the turn as the expectation
 * (the skills it loaded, the tools whose calls completed and were not refused).
 *
 * The draft is a document in the fixture format the evaluation commands read (`cases` list with `id`, `prompt`,
 * `agentSpaceId`, `purposeName`, `expect`). It is text for a person to review and keep in the application's fixture
 * folder: nothing is written by the package, and what the agent did is not necessarily what it should have done.
 *
 * Pure: {@see self::fromTurnRows()} reads the row facts it is given.
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityEvalCaseDraft extends ValueObject
{
    /** @var int The longest case id; a longer one is cut */
    public const int CASE_ID_MAX_LENGTH = 96;

    /** @var string The id of the case */
    public string $caseId = '';

    /** @var int|null The conversation the case was made from */
    public ?int $conversationId = null;

    /** @var int|null The position of the owner message that started the turn */
    public ?int $initiatorMessageIndex = null;

    /** @var string The owner's text of the turn: the prompt of the case */
    public string $prompt = '';

    /** @var int|null The agent space the conversation ran in; null = account level */
    public ?int $agentSpaceId = null;

    /** @var string|null The purpose of the conversation; null = none */
    public ?string $purposeName = null;

    /** @var string[] The skills the agent loaded in the turn, in the order of their first load */
    public array $skillNames = [];

    /** @var string[] The tools whose calls completed in the turn, in the order of their first call */
    public array $toolNames = [];

    /** @var string The case alone as JSON */
    public string $caseJson = '';

    /** @var string A fixture file with this one case as JSON */
    public string $fixtureJson = '';

    /**
     * The draft of the turn that holds the message at `$messageIndex`, or null when no owner text starts a turn at
     * or before that position. The turn runs from the newest owner text at or before the position to the row before
     * the next owner text.
     *
     * Each row carries: `i` (position), `role`, `t` (message type), `author`, `text`, and for a tool call `tool`
     * (its name), `toolStatus` (its terminal status), `refusedFlag` (1 when a gate or the loop refused it) and `args`
     * (its arguments as JSON text); any row may carry `capabilities` (its stored loaded capabilities: a full set or a
     * change record), which names the skills loaded without a `load_skills` call (preloads, structural loads).
     *
     * @param int $conversationId
     * @param int|null $agentSpaceId
     * @param string|null $purposeName
     * @param array<int, array<string, mixed>> $messageRows the rows of the conversation in the order of their position
     * @param int $messageIndex the position of the message the case is made from
     * @return static|null
     */
    public static function fromTurnRows(int $conversationId, ?int $agentSpaceId, ?string $purposeName, array $messageRows, int $messageIndex): ?static
    {
        $initiatorRow = null;
        $rowsOfTurn = [];
        foreach ($messageRows as $messageRow) {
            $rowIndex = (int)($messageRow['i'] ?? 0);
            if (static::isOwnerTextRow($messageRow)) {
                if ($rowIndex > $messageIndex) {
                    // the next turn starts: the turn of the message is complete
                    break;
                }
                $initiatorRow = $messageRow;
                $rowsOfTurn = [];
                continue;
            }
            if ($initiatorRow !== null) {
                $rowsOfTurn[] = $messageRow;
            }
        }
        if ($initiatorRow === null) {
            return null;
        }
        $agentQualityEvalCaseDraft = new static();
        $agentQualityEvalCaseDraft->conversationId = $conversationId;
        $agentQualityEvalCaseDraft->initiatorMessageIndex = (int)($initiatorRow['i'] ?? 0);
        $agentQualityEvalCaseDraft->prompt = trim((string)($initiatorRow['text'] ?? ''));
        $agentQualityEvalCaseDraft->agentSpaceId = $agentSpaceId ?: null;
        $agentQualityEvalCaseDraft->purposeName = $purposeName !== null && trim($purposeName) !== '' ? trim($purposeName) : null;
        $skillLoadArgumentTexts = [];
        $skillNamesOfCapabilities = static::findSkillNamesLoadedInTurn(array_merge([$initiatorRow], $rowsOfTurn), $agentQualityEvalCaseDraft->initiatorMessageIndex);
        foreach ($rowsOfTurn as $messageRow) {
            if (($messageRow['t'] ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL
                || ($messageRow['toolStatus'] ?? null) !== AIConversationMessage::STATUS_COMPLETED
                || in_array($messageRow['refusedFlag'] ?? null, [1, '1', true], true)
            ) {
                // a call that failed or that the loop refused is nothing the case expects
                continue;
            }
            $toolName = trim((string)($messageRow['tool'] ?? ''));
            if ($toolName === '') {
                continue;
            }
            if ($toolName === LoadSkillsTool::NAME) {
                $skillLoadArgumentTexts[] = is_string($messageRow['args'] ?? null) ? $messageRow['args'] : null;
                continue;
            }
            if (!in_array($toolName, $agentQualityEvalCaseDraft->toolNames, true)) {
                $agentQualityEvalCaseDraft->toolNames[] = $toolName;
            }
        }
        $agentQualityEvalCaseDraft->skillNames = array_values(array_unique(array_merge(
            $skillNamesOfCapabilities,
            static::findSkillNamesInOrderOfFirstLoad($skillLoadArgumentTexts)
        )));
        $agentQualityEvalCaseDraft->caseId = static::buildCaseId($conversationId, $agentQualityEvalCaseDraft->initiatorMessageIndex, $agentQualityEvalCaseDraft->prompt);
        $caseDocument = $agentQualityEvalCaseDraft->buildCaseDocument();
        $jsonFlags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $agentQualityEvalCaseDraft->caseJson = (string)json_encode($caseDocument, $jsonFlags);
        $agentQualityEvalCaseDraft->fixtureJson = (string)json_encode(['cases' => [$caseDocument]], $jsonFlags);
        return $agentQualityEvalCaseDraft;
    }

    /**
     * The case as the fixture format writes it: only the keys that carry a value.
     *
     * @return array<string, mixed>
     */
    public function buildCaseDocument(): array
    {
        $caseDocument = ['id' => $this->caseId, 'prompt' => $this->prompt];
        if ($this->agentSpaceId !== null) {
            $caseDocument['agentSpaceId'] = $this->agentSpaceId;
        }
        if ($this->purposeName !== null) {
            $caseDocument['purposeName'] = $this->purposeName;
        }
        $expectation = [];
        if ($this->skillNames !== []) {
            $expectation['skills'] = $this->skillNames;
        }
        if ($this->toolNames !== []) {
            $expectation['requiredTools'] = $this->toolNames;
        }
        if ($this->skillNames === [] && $this->toolNames === []) {
            // the agent answered without a skill: the case expects the same
            $expectation['noSkill'] = true;
        }
        $caseDocument['expect'] = $expectation;
        return $caseDocument;
    }

    /**
     * Whether a row is a text the owner wrote: what starts a turn.
     *
     * @param array<string, mixed> $messageRow
     * @return bool
     */
    public static function isOwnerTextRow(array $messageRow): bool
    {
        return ($messageRow['t'] ?? null) === AIConversationMessage::MESSAGE_TEXT
            && (($messageRow['role'] ?? null) === AIConversationMessage::ROLE_USER || ($messageRow['author'] ?? null) === AIConversationMessage::AUTHOR_USER);
    }

    /**
     * The id of the case: the conversation, the turn, and the first words of the prompt as a slug.
     *
     * @param int $conversationId
     * @param int $initiatorMessageIndex
     * @param string $prompt
     * @return string
     */
    public static function buildCaseId(int $conversationId, int $initiatorMessageIndex, string $prompt): string
    {
        $promptSlug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(mb_substr($prompt, 0, 48))), '-');
        $caseId = 'conversation-' . $conversationId . '-turn-' . $initiatorMessageIndex . ($promptSlug !== '' ? '-' . $promptSlug : '');
        return rtrim(mb_substr($caseId, 0, static::CASE_ID_MAX_LENGTH), '-');
    }

    /**
     * The skills the stored loaded capabilities of a turn's rows name as loaded in the turn, each once, in the order of
     * the rows: a change record's `load` of a skill, a full set's skills loaded at this turn's owner message.
     *
     * @param array<int, array<string, mixed>> $rowsOfTurn
     * @param int $initiatorMessageIndex
     * @return string[]
     */
    protected static function findSkillNamesLoadedInTurn(array $rowsOfTurn, int $initiatorMessageIndex): array
    {
        $skillNames = [];
        foreach ($rowsOfTurn as $messageRow) {
            $capabilitiesText = $messageRow['capabilities'] ?? null;
            if (!is_string($capabilitiesText) || $capabilitiesText === '') {
                continue;
            }
            $loadedCapabilities = new LoadedCapabilities();
            $loadedCapabilities->mapFromRepository($capabilitiesText);
            $loadedSkills = [];
            $changeRecord = $loadedCapabilities->getChangeRecord();
            if ($changeRecord !== null) {
                foreach ($changeRecord->getChanges() as $change) {
                    if ($change instanceof LoadedCapabilityLoad && $change->canonicalEntry !== []) {
                        $loadedSkills[] = LoadedCapability::fromCanonicalEntry($change->canonicalEntry);
                    }
                }
            } else {
                foreach ($loadedCapabilities->getElements() as $loadedCapability) {
                    if ($loadedCapability->loadedAtTurnInitiatorMessageIndex === $initiatorMessageIndex) {
                        $loadedSkills[] = $loadedCapability;
                    }
                }
            }
            foreach ($loadedSkills as $loadedCapability) {
                if ($loadedCapability->type === LoadedCapability::TYPE_SKILL && $loadedCapability->name !== '' && !in_array($loadedCapability->name, $skillNames, true)) {
                    $skillNames[] = $loadedCapability->name;
                }
            }
        }
        return $skillNames;
    }

    /**
     * The skills named by the skill loads of a turn, each once, in the order of their first load.
     *
     * @param array<int, string|null> $skillLoadArgumentTexts the arguments of each skill load as JSON text
     * @return string[]
     */
    protected static function findSkillNamesInOrderOfFirstLoad(array $skillLoadArgumentTexts): array
    {
        $skillNames = [];
        foreach ($skillLoadArgumentTexts as $skillLoadArgumentText) {
            foreach (AISkillCatalogSkillLoadCounts::fromArgumentTexts([$skillLoadArgumentText])->skillLoadCounts as $skillLoadCount) {
                if (!in_array($skillLoadCount->skillName, $skillNames, true)) {
                    $skillNames[] = $skillLoadCount->skillName;
                }
            }
        }
        return $skillNames;
    }
}
