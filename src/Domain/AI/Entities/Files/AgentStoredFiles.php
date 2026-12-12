<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * What an {@see \DDD\Domain\AI\Services\Files\AgentFileSink} did with each file of one tool call ({@see AgentStoredFile}),
 * in the order the files were handed over. Keyed by object: two refusals with the same reason both stay.
 *
 * @property AgentStoredFile[] $elements
 * @method AgentStoredFile[] getElements()
 * @method AgentStoredFile|null first()
 * @method AgentStoredFile|null getByUniqueKey(string $uniqueKey)
 */
class AgentStoredFiles extends ObjectSet
{
    /** @return string[] The references of the written files, in order */
    public function getWrittenReferences(): array
    {
        $references = [];
        foreach ($this->getElements() as $agentStoredFile) {
            if ($agentStoredFile->isWritten() && $agentStoredFile->reference !== null) {
                $references[] = $agentStoredFile->reference;
            }
        }
        return $references;
    }
}
