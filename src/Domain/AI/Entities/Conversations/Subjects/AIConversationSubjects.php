<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Subjects;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * A set of records ({@see AIConversationSubject}), each at most once: the records ONE tool call worked on
 * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$workedSubjects}), stored inside the message's
 * `toolCall` JSON next to its record changes. A record is identified by its class (without a leading backslash) and
 * its id, so the same record named twice (by an attribute and by the tool's own report) is kept once.
 *
 * @property AIConversationSubject[] $elements
 * @method AIConversationSubject[] getElements()
 * @method AIConversationSubject|null first()
 *
 * @phpstan-consistent-constructor
 */
class AIConversationSubjects extends ObjectSet
{
    /**
     * Keeps `$aIConversationSubject` unless the set holds the same record already.
     *
     * @param AIConversationSubject $aIConversationSubject
     * @return bool true when it was added
     */
    public function addSubjectOnce(AIConversationSubject $aIConversationSubject): bool
    {
        if ($this->containsSubject($aIConversationSubject)) {
            return false;
        }
        $this->add($aIConversationSubject);
        return true;
    }

    /**
     * Whether the set holds the record `$aIConversationSubject` names (class and id).
     *
     * @param AIConversationSubject $aIConversationSubject
     * @return bool
     */
    public function containsSubject(AIConversationSubject $aIConversationSubject): bool
    {
        $subjectKey = $aIConversationSubject->describe();
        foreach ($this->getElements() as $element) {
            if ($element->describe() === $subjectKey) {
                return true;
            }
        }
        return false;
    }
}
