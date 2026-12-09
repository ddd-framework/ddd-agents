<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The filters and the page of the tab "Arbeitsbereich": the round, change types, drive states (with
 * {@see STATE_UNKNOWN} for a file without a state for the reader), only posted or shown files, one job, one step.
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectConversationFilesQuery extends ValueObject
{
    /** The state filter value of a file without a state for the reader */
    public const string STATE_UNKNOWN = 'UNKNOWN';

    public ?int $turnNumber = null;

    /** @var string[] */
    public array $changeTypes = [];

    /** @var string[] */
    public array $states = [];

    public bool $onlyPosted = false;

    public bool $onlyShown = false;

    public ?int $agentBackgroundJobId = null;

    public ?string $stepId = null;

    public ?int $limit = null;

    public ?int $offset = null;

    /** Splits a comma-separated list of upper-case codes */
    public static function splitCodes(?string $codes): array
    {
        if ($codes === null || trim($codes) === '') {
            return [];
        }
        return array_values(array_filter(array_map(static fn (string $code): string => strtoupper(trim($code)), explode(',', $codes)), static fn (string $code): bool => $code !== ''));
    }
}
