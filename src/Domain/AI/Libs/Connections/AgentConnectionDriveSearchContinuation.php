<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Where a search inside the roots goes on: the provider's page token and the position inside that page (the hits are
 * filtered by the roots, so a provider page rarely ends where a page of hits ends). Handed out as one opaque token and
 * bound to its search (connection, query, root): a token of another search is refused. It grants nothing: every hit of
 * the continued search passes the roots walk again.
 */
#[Exclude]
class AgentConnectionDriveSearchContinuation
{
    public function __construct(
        public ?string $pageToken = null,
        public int $positionInPage = 0,
        public string $searchKey = ''
    ) {
    }

    /** What binds a continuation to its search */
    public static function keyOfSearch(int $agentConnectionId, string $query, ?string $onlyRootItemId): string
    {
        return substr(hash('sha256', $agentConnectionId . '|' . $query . '|' . ($onlyRootItemId ?? '')), 0, 16);
    }

    public function toToken(): string
    {
        $tokenJson = (string)json_encode(['k' => $this->searchKey, 't' => $this->pageToken, 'p' => $this->positionInPage]);
        return rtrim(strtr(base64_encode($tokenJson), '+/', '-_'), '=');
    }

    /**
     * @param string|null $token null or empty = the start of the search
     * @throws AgentConnectionRefusedException when the token is unreadable or belongs to another search
     */
    public static function fromToken(?string $token, string $searchKey): static
    {
        if ($token === null || $token === '') {
            return new static(null, 0, $searchKey);
        }
        $tokenValues = json_decode((string)base64_decode(strtr($token, '-_', '+/'), true), true);
        if (!is_array($tokenValues) || ($tokenValues['k'] ?? null) !== $searchKey
            || !(is_string($tokenValues['t'] ?? null) || ($tokenValues['t'] ?? null) === null) || !is_int($tokenValues['p'] ?? null) || $tokenValues['p'] < 0
        ) {
            throw new AgentConnectionRefusedException('This continuation does not belong to this search; start the search again.');
        }
        return new static($tokenValues['t'] ?? null, $tokenValues['p'], $searchKey);
    }
}
