<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The owner inputs of a conversation a verified admin sent while operating the owner's session, one
 * {@see AdminOperatedOwnerMessage} per row index. Execution state only, never stored in the database (3.28.0): held on
 * the working state of the appending process and carried to the worker in the shared cache as a map keyed by the row
 * index ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService}).
 *
 * @property AdminOperatedOwnerMessage[] $elements
 * @method AdminOperatedOwnerMessage[] getElements()
 * @phpstan-consistent-constructor
 */
class AdminOperatedOwnerMessages extends ObjectSet
{
    /** The stamp of the row at `$messageIndex`, or null. */
    public function findByMessageIndex(int $messageIndex): ?AdminOperatedOwnerMessage
    {
        foreach ($this->getElements() as $adminOperatedOwnerMessage) {
            if ($adminOperatedOwnerMessage->messageIndex === $messageIndex) {
                return $adminOperatedOwnerMessage;
            }
        }
        return null;
    }

    /**
     * The admin's account id for the row at `$messageIndex` with the id `$messageId`; null when the row carries no
     * stamp or the stamp names another row of the same index (an index re-issued after an edit or branch).
     */
    public function findAdminAccountIdOfMessage(int $messageIndex, int $messageId): ?int
    {
        $adminOperatedOwnerMessage = $this->findByMessageIndex($messageIndex);
        if ($adminOperatedOwnerMessage === null || $adminOperatedOwnerMessage->messageId !== $messageId) {
            return null;
        }
        return $adminOperatedOwnerMessage->adminAccountId;
    }

    /**
     * The stored object: row index => entry. An object also when empty (`{}`), so a slice write of an empty set
     * changes nothing on the stored map instead of replacing it.
     */
    public function toRepositoryObject(): \stdClass
    {
        $repositoryObject = new \stdClass();
        foreach ($this->getElements() as $adminOperatedOwnerMessage) {
            $repositoryObject->{(string)$adminOperatedOwnerMessage->messageIndex} = $adminOperatedOwnerMessage->toRepositoryArray();
        }
        return $repositoryObject;
    }

    /** @param array<array-key, mixed> $repositoryMap the stored map (decoded as an array); entries that are no stamp are skipped */
    public static function fromRepositoryMap(array $repositoryMap): static
    {
        $adminOperatedOwnerMessages = new static();
        foreach ($repositoryMap as $messageIndex => $repositoryFields) {
            $adminOperatedOwnerMessage = is_array($repositoryFields) ? AdminOperatedOwnerMessage::fromRepositoryArray($messageIndex, $repositoryFields) : null;
            if ($adminOperatedOwnerMessage !== null) {
                $adminOperatedOwnerMessages->add($adminOperatedOwnerMessage);
            }
        }
        return $adminOperatedOwnerMessages;
    }
}
