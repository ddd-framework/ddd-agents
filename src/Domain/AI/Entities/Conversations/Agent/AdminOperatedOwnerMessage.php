<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One owner input of a conversation that a verified admin sent while operating the owner's session: the owner row the
 * admin typed (the admin console, a customer drive under an admin login or impersonation) or the owner signal the
 * admin's client posted (a widget click). Written only by the platform when it appends the row
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService}), never from a request field,
 * never by the model; read by {@see AgentToolCallProvenance::getAdminAccountId()}.
 *
 * The row is named by its index AND its id: an edit or branch re-issues indexes, the id of a row is never reused, so a
 * later row at the same index never reads as the admin's.
 *
 * @phpstan-consistent-constructor
 */
class AdminOperatedOwnerMessage extends ValueObject
{
    /** @var int The conversation index of the owner row. */
    public int $messageIndex = 0;

    /** @var int The id of the owner row. */
    public int $messageId = 0;

    /** @var int The account id of the admin who sent it. */
    public int $adminAccountId = 0;

    public static function create(int $messageIndex, int $messageId, int $adminAccountId): static
    {
        $adminOperatedOwnerMessage = new static();
        $adminOperatedOwnerMessage->messageIndex = $messageIndex;
        $adminOperatedOwnerMessage->messageId = $messageId;
        $adminOperatedOwnerMessage->adminAccountId = $adminAccountId;
        return $adminOperatedOwnerMessage;
    }

    /** One stamp per row index: a second stamp of the same index replaces the first. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->messageIndex);
    }

    /** @return array<string, int> the stored entry, keyed in the stored map by {@see $messageIndex} */
    public function toRepositoryArray(): array
    {
        return ['messageId' => $this->messageId, 'adminAccountId' => $this->adminAccountId];
    }

    /**
     * The stamp of a stored entry; null for an entry without a positive index, row id or admin account id (a broken
     * entry reads as no stamp).
     *
     * @param array<string, mixed> $repositoryFields
     */
    public static function fromRepositoryArray(int|string $messageIndex, array $repositoryFields): ?static
    {
        if (!is_numeric($messageIndex) || (int)$messageIndex < 0
            || !is_numeric($repositoryFields['messageId'] ?? null) || (int)$repositoryFields['messageId'] <= 0
            || !is_numeric($repositoryFields['adminAccountId'] ?? null) || (int)$repositoryFields['adminAccountId'] <= 0
        ) {
            return null;
        }
        return static::create((int)$messageIndex, (int)$repositoryFields['messageId'], (int)$repositoryFields['adminAccountId']);
    }
}
