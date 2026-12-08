<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use ReflectionObject;
use ReflectionProperty;

/**
 * The approval card of a chat thread (`AI.agentConnections.adapters.<PROVIDER>.stepApproval`): when a turn of a chat
 * conversation stores a step for the owner's click ({@see \DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation}),
 * the bot posts a card with buttons into the conversation's thread, and the owner may also answer with a short yes or
 * no there. The texts are the host's wording (the package default is English and neutral); the words are matched
 * strictly, never by a model ({@see matchAnswer()}).
 */
class AgentConnectionStepApprovalSettings extends ValueObject
{
    /** @var string The owner approves */
    public const string ANSWER_YES = 'YES';

    /** @var string The owner cancels */
    public const string ANSWER_NO = 'NO';

    /** @var string A step that posts into a chat */
    public const string ACTION_POST = 'POST';

    /** @var string A step that removes something */
    public const string ACTION_REMOVE = 'REMOVE';

    /** @var string Any other step */
    public const string ACTION_APPROVE = 'APPROVE';

    /** @var int The most characters of a yes or no: a longer message is never an answer */
    public const int MAXIMUM_ANSWER_CHARACTERS = 40;

    /** @var bool Whether the bot posts the card into the conversation's thread */
    public bool $cardsEnabled = true;

    /** @var bool Whether a plain-text yes or no of the owner in the thread answers the one open step */
    public bool $textAnswersEnabled = true;

    /**
     * @var string[] The answers that approve, compared after {@see normalizeAnswer()} (lower case, single spaces, no
     *     closing punctuation). Input words, not wording: the default carries English and German
     */
    public array $yesWords = [
        'yes', 'yes please', 'ok', 'okay', 'go', 'go ahead', 'approve', 'post', 'post it', 'do it',
        'ja', 'ja bitte', 'ja, posten', 'ja posten', 'ja, mach', 'mach', 'mach das', 'mach es', 'passt', 'los', 'freigeben', 'posten',
    ];

    /** @var string[] The answers that cancel, compared like {@see $yesWords} */
    public array $noWords = [
        'no', 'no thanks', 'stop', 'cancel', 'do not post', "don't post",
        'nein', 'nein danke', 'stopp', 'abbrechen', 'nicht posten', 'lass es',
    ];

    /** @var string[] Tools whose step posts into a chat: their card reads "post" */
    public array $postToolNames = ['postChatMessage'];

    public string $postTitle = 'Post this?';
    public string $removeTitle = 'Remove this?';
    public string $approveTitle = 'Approve this step?';
    public string $postButton = 'Post';
    public string $removeButton = 'Remove';
    public string $approveButton = 'Approve';
    public string $cancelButton = 'Cancel';
    public string $whereLabel = 'Where';
    public string $inThreadSuffix = 'in the thread';
    public string $textLabel = 'Text';
    public string $filesLabel = 'Files';
    /** @var string The heading of the list of a card with several steps (`%d` = how many) */
    public string $stepsLabel = '%d steps';
    public string $answerHint = 'You can also answer yes or no here.';
    /** @var string The card after a yes (`%1$s` = who, `%2$s` = how: {@see $viaButton}, {@see $viaText}, {@see $viaAdmin}) */
    public string $approvedLine = 'Approved by %1$s (%2$s).';
    /** @var string The card after a yes whose step failed when it ran */
    public string $failedLine = 'Approved by %1$s (%2$s), but carrying it out failed.';
    public string $cancelledLine = 'Cancelled by %1$s (%2$s).';
    public string $viaButton = 'button';
    public string $viaText = 'text';
    public string $viaAdmin = 'in the admin';
    /** @var string Only to the person who clicked: the step is not theirs */
    public string $notYoursLine = 'Only the person this conversation belongs to can answer this approval.';
    /** @var string Only to the person who clicked: the step expired */
    public string $expiredLine = 'This approval has expired. Nothing was done.';
    /** @var string Only to the person who clicked: the step was answered (`%s` = its state) */
    public string $closedLine = 'This approval is already closed (%s). Nothing changed.';
    /** @var string Only to the person who clicked: no step of this card is known (any more) */
    public string $unknownLine = 'This approval is not known (any more). Nothing changed.';
    /** @var string Only to the person who answered: the answer was refused (`%s` = why) */
    public string $refusedLine = 'This approval could not be answered: %s';
    /** @var string Several steps wait in the conversation: a text answer would be ambiguous */
    public string $severalOpenLine = 'Several steps wait for your approval here. Please use the buttons on their cards.';

    /** @param array<string, mixed> $configuredSettings */
    public static function fromConfiguration(array $configuredSettings): static
    {
        $stepApprovalSettings = static::newInstance();
        foreach ((new ReflectionObject($stepApprovalSettings))->getProperties(ReflectionProperty::IS_PUBLIC) as $reflectionProperty) {
            $propertyName = $reflectionProperty->getName();
            if ($reflectionProperty->isStatic() || !is_a($reflectionProperty->getDeclaringClass()->getName(), self::class, true)
                || !array_key_exists($propertyName, $configuredSettings)
            ) {
                continue;
            }
            $defaultValue = $stepApprovalSettings->$propertyName;
            $configuredValue = $configuredSettings[$propertyName];
            if (is_bool($defaultValue)) {
                $stepApprovalSettings->$propertyName = (bool)$configuredValue;
            } elseif (is_array($defaultValue)) {
                $stepApprovalSettings->$propertyName = array_values(array_map('strval', (array)$configuredValue));
            } elseif (is_string($defaultValue) && is_scalar($configuredValue)) {
                $stepApprovalSettings->$propertyName = (string)$configuredValue;
            }
        }
        return $stepApprovalSettings;
    }

    /**
     * The answer a message gives, strictly: YES or NO when the whole message, normalized, is one of the configured
     * words; null for anything else (a longer message, a word in a sentence, a question). Never a model's guess.
     */
    public function matchAnswer(string $messageText): ?string
    {
        if (mb_strlen($messageText) > static::MAXIMUM_ANSWER_CHARACTERS * 2) {
            return null;
        }
        $normalizedAnswer = static::normalizeAnswer($messageText);
        if ($normalizedAnswer === '' || mb_strlen($normalizedAnswer) > static::MAXIMUM_ANSWER_CHARACTERS) {
            return null;
        }
        foreach ($this->yesWords as $yesWord) {
            if (static::normalizeAnswer($yesWord) === $normalizedAnswer) {
                return self::ANSWER_YES;
            }
        }
        foreach ($this->noWords as $noWord) {
            if (static::normalizeAnswer($noWord) === $normalizedAnswer) {
                return self::ANSWER_NO;
            }
        }
        return null;
    }

    /** Lower case, one space between words, no closing `.`, `!` or space; a comma keeps its place (`ja, posten`) */
    public static function normalizeAnswer(string $text): string
    {
        $normalized = mb_strtolower(trim($text));
        $normalized = (string)preg_replace('/\s+/u', ' ', $normalized);
        $normalized = (string)preg_replace('/\s*,\s*/u', ', ', $normalized);
        return trim((string)preg_replace('/[\s.!]+$/u', '', $normalized));
    }

    /** The kind of action of a step, from its tool: a post, a removal, or any other step */
    public function findActionOfTool(string $toolName, bool $isDeleteTool): string
    {
        if (in_array($toolName, $this->postToolNames, true)) {
            return self::ACTION_POST;
        }
        return $isDeleteTool ? self::ACTION_REMOVE : self::ACTION_APPROVE;
    }

    public function getTitleOfAction(string $action): string
    {
        return match ($action) {
            self::ACTION_POST => $this->postTitle,
            self::ACTION_REMOVE => $this->removeTitle,
            default => $this->approveTitle,
        };
    }

    public function getButtonOfAction(string $action): string
    {
        return match ($action) {
            self::ACTION_POST => $this->postButton,
            self::ACTION_REMOVE => $this->removeButton,
            default => $this->approveButton,
        };
    }
}
