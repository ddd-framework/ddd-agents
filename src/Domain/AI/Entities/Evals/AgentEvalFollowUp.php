<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;
use InvalidArgumentException;

/**
 * One entry of a case's `followUpPrompts`: the owner's typed message, or the owner's click on the step the agent showed
 * for confirmation (any widget bound to a stored step, {@see \DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepBoundConversationWidget}:
 * OwnerStepConfirmation and the proposals; a typed "yes" runs nothing in the chat, only the click does).
 *
 * A fixture writes the click as an object or as its short form, in the place of the typed message it replaces:
 *
 *     "followUpPrompts": [{"ownerStep": "run"}, "And now?", "[[ownerStep:discard]]"]
 *
 * Inside the runners every entry is a string ({@see toFollowUpPrompt()}): the object becomes its short form, so the
 * judged run's simulated owner clicks with the same words.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalFollowUp extends ValueObject
{
    /** @var string The owner clicks "Run": the stored step runs */
    public const string OWNER_STEP_RUN = 'run';

    /** @var string The owner discards the step: it never runs */
    public const string OWNER_STEP_DISCARD = 'discard';

    /** @var string[] The clicks a case may name */
    public const array OWNER_STEP_ACTIONS = [self::OWNER_STEP_RUN, self::OWNER_STEP_DISCARD];

    /** @var string The key of the object form: `{"ownerStep": "run"}` */
    public const string OWNER_STEP_ENTRY_KEY = 'ownerStep';

    /** @var string The short form of a click: `[[ownerStep:run]]`, `[[ownerStep:discard]]`; group 1 = the action */
    public const string OWNER_STEP_PROMPT_PATTERN = '/^\[\[ownerStep:([A-Za-z]+)\]\]$/';

    /** @var string The owner's typed message; empty for a click */
    public string $text = '';

    /** @var string|null One of the OWNER_STEP_* actions for a click; null for a typed message */
    public ?string $ownerStepAction = null;

    /**
     * The follow-up of one entry as a fixture writes it.
     *
     * @param mixed $followUpEntry a string, or an object `{"ownerStep": "run" | "discard"}`
     * @return static
     * @throws InvalidArgumentException when the entry names an unknown click or has neither form
     */
    public static function fromFollowUpEntry(mixed $followUpEntry): static
    {
        if (is_array($followUpEntry)) {
            if (!array_key_exists(static::OWNER_STEP_ENTRY_KEY, $followUpEntry) || count($followUpEntry) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'followUpPrompts: an object entry is {"%s": "%s"}; %s was given',
                    static::OWNER_STEP_ENTRY_KEY,
                    implode('" | "', static::OWNER_STEP_ACTIONS),
                    (string)json_encode($followUpEntry)
                ));
            }
            return static::forOwnerStepAction((string)$followUpEntry[static::OWNER_STEP_ENTRY_KEY]);
        }
        if (!is_scalar($followUpEntry) && $followUpEntry !== null) {
            throw new InvalidArgumentException('followUpPrompts: an entry is a string or an object {"ownerStep": …}');
        }
        return static::fromFollowUpPrompt((string)$followUpEntry);
    }

    /**
     * The follow-up a string stands for: the short form of a click, else a typed message.
     *
     * @param string $followUpPrompt
     * @return static
     * @throws InvalidArgumentException when the short form names an unknown click
     */
    public static function fromFollowUpPrompt(string $followUpPrompt): static
    {
        if (preg_match(static::OWNER_STEP_PROMPT_PATTERN, trim($followUpPrompt), $actionMatch) === 1) {
            return static::forOwnerStepAction($actionMatch[1]);
        }
        $agentEvalFollowUp = static::newInstance();
        $agentEvalFollowUp->text = $followUpPrompt;
        return $agentEvalFollowUp;
    }

    /**
     * @param string $ownerStepAction one of the OWNER_STEP_* actions
     * @return static
     * @throws InvalidArgumentException for an unknown action
     */
    public static function forOwnerStepAction(string $ownerStepAction): static
    {
        if (!in_array($ownerStepAction, static::OWNER_STEP_ACTIONS, true)) {
            throw new InvalidArgumentException(sprintf(
                'followUpPrompts: the owner step "%s" is unknown; write [[ownerStep:%s]]',
                $ownerStepAction,
                implode(']] or [[ownerStep:', static::OWNER_STEP_ACTIONS)
            ));
        }
        $agentEvalFollowUp = static::newInstance();
        $agentEvalFollowUp->ownerStepAction = $ownerStepAction;
        return $agentEvalFollowUp;
    }

    /** Whether the owner clicks a shown step (else types a message). */
    public function isOwnerStepClick(): bool
    {
        return $this->ownerStepAction !== null;
    }

    /** Whether the click runs the step (else discards it); false for a typed message. */
    public function runsOwnerStep(): bool
    {
        return $this->ownerStepAction === static::OWNER_STEP_RUN;
    }

    /** The entry as a string: the typed message, or the short form of the click. */
    public function toFollowUpPrompt(): string
    {
        return $this->ownerStepAction !== null ? '[[ownerStep:' . $this->ownerStepAction . ']]' : $this->text;
    }

    /** Two equal clicks in one case are two clicks: every follow-up is its own element. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
