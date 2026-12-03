<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Subjects;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The records conversations worked on, as a client reads them ({@see AIConversationWorkedSubjectEntry}), in the order
 * of the read.
 *
 * @property AIConversationWorkedSubjectEntry[] $elements
 * @method AIConversationWorkedSubjectEntry[] getElements()
 * @method AIConversationWorkedSubjectEntry|null first()
 *
 * @phpstan-consistent-constructor
 */
class AIConversationWorkedSubjectEntries extends ObjectSet
{
}
