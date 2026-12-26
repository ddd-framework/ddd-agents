<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Privacy;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The columns that hold content of a conversation ({@see AIConversationContentFields::getContentFieldDefinitions()}).
 *
 * @method AIConversationContentField|null first()
 * @method AIConversationContentField|null getByUniqueKey(string $uniqueKey)
 * @method AIConversationContentField[] getElements()
 * @property AIConversationContentField[] $elements
 */
class AIConversationContentFieldDefinitions extends ObjectSet
{
    /** The definition of a field name; null when the package knows none */
    public function findByName(string $contentFieldName): ?AIConversationContentField
    {
        return $this->getByUniqueKey(AIConversationContentField::uniqueKeyStatic($contentFieldName));
    }
}
