<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Subjects;

/**
 * An entity whose rows belong to one or more records a person opens (an order belongs to its customer, a
 * membership to the customer and the group). A tool that changes such a row binds the OWNING records as worked, never
 * the row itself: {@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolWorksOnSubject} may name a class that implements
 * this interface, and the package then reads the row by the argument's id BEFORE the call (under the caller's rights,
 * so it also works for a DELETE), asks {@see findOwningAIConversationSubjects()}, and binds the answer when the call succeeds. After
 * a call that is no DELETE it asks once more and binds an owner the call moved the row to as a further record.
 *
 * The mapping "row → its records" lives only here, on the entity, so every tool on the row binds the same records. It
 * must read nothing but the row's own columns (its foreign keys): no further database read, no rights check.
 */
interface AIConversationOwnedSubjectInterface
{
    /**
     * The records this row belongs to (each a record class and id); empty when the row names none (a column still
     * empty).
     *
     * @return AIConversationSubjects
     */
    public function findOwningAIConversationSubjects(): AIConversationSubjects;
}
