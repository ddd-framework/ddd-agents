<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\AI\Repo\DB\Mandates\DBAgentMandates;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * The mandate set repository without a database: records the DQL of every read and answers with `$storedMandates`,
 * left out the rows of approved orders when the read excludes them (the condition of the real statement).
 */
class AgentMandatesRepoRecordingQueries extends DBAgentMandates
{
    /** @var string[] the DQL of every read, in order */
    public static array $recordedDql = [];

    /** @var AgentMandate[] */
    public static array $storedMandates = [];

    public function find(?DoctrineQueryBuilder $queryBuilder = null, bool $useEntityRegistrCache = true, array $initiatorClasses = []): ?EntitySet
    {
        $dql = (string)$queryBuilder?->getDQL();
        static::$recordedDql[] = $dql;
        $excludesScheduleRows = str_contains($dql, '.scopeType <> :scheduleScopeType');
        $agentMandates = AgentMandates::newInstance();
        foreach (static::$storedMandates as $storedMandate) {
            if ($excludesScheduleRows && $storedMandate->scopeType === AgentMandate::SCOPE_SCHEDULE) {
                continue;
            }
            $agentMandates->add($storedMandate);
        }
        return $agentMandates;
    }
}
