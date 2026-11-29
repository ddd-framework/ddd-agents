<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One registered purpose as an admin list shows it: what it declares (description, preloaded skills, load rail,
 * whether a schedule's runs may start with it) and how it was used in a period.
 *
 * A RUN is a root conversation started with the purpose in the period. A run counts as FINISHED when its
 * conversation is closed as completed (run state `COMPLETED`), the state a purposed conversation takes when its goal
 * is reached. A purpose whose conversations stay open after their goal (an open dialog) therefore reads no finished
 * run; the rate says how many runs were closed as done, not how many were useful.
 *
 * @phpstan-consistent-constructor
 */
class AISkillCatalogPurposeUsage extends ValueObject
{
    /** @var string The dotted purpose name */
    public string $purposeName = '';

    /** @var string The purpose's one-line description; empty when its definition does not load */
    public string $description = '';

    /** @var bool False = the name is registered, but no purpose definition loads for it */
    public bool $isDefined = false;

    /** @var string[] Skills the purpose preloads at creation */
    public array $preloadSkillNames = [];

    /** @var string[] The purpose's load rail; empty = the full entitled catalog */
    public array $allowedLoadSkillNames = [];

    /** @var bool Whether the runs of a schedule may start with this purpose */
    public bool $isScheduleRunPurpose = false;

    /** @var int Root conversations started with the purpose in the period */
    public int $runCount = 0;

    /** @var int Of them, the ones closed as completed */
    public int $finishedRunCount = 0;

    /** @var float|null {@see self::$finishedRunCount} per run, 0 to 1; null without a run */
    public ?float $finishRate = null;

    /**
     * The usage of one registered purpose.
     *
     * @param string $purposeName
     * @param AIConversationPurpose|null $aIConversationPurpose the loaded definition; null when it does not load
     * @param bool $isScheduleRunPurpose
     * @param int $runCount
     * @param int $finishedRunCount
     * @return static
     */
    public static function forPurpose(string $purposeName, ?AIConversationPurpose $aIConversationPurpose, bool $isScheduleRunPurpose, int $runCount, int $finishedRunCount): static
    {
        $purposeUsage = new static();
        $purposeUsage->purposeName = $purposeName;
        $purposeUsage->isDefined = $aIConversationPurpose !== null;
        $purposeUsage->description = $aIConversationPurpose->description ?? '';
        $purposeUsage->preloadSkillNames = array_values($aIConversationPurpose->preloadSkillNames ?? []);
        $purposeUsage->allowedLoadSkillNames = array_values($aIConversationPurpose->allowedLoadSkillNames ?? []);
        $purposeUsage->isScheduleRunPurpose = $isScheduleRunPurpose;
        $purposeUsage->runCount = max(0, $runCount);
        $purposeUsage->finishedRunCount = max(0, min($finishedRunCount, $purposeUsage->runCount));
        $purposeUsage->finishRate = $purposeUsage->runCount > 0 ? round($purposeUsage->finishedRunCount / $purposeUsage->runCount, 4) : null;
        return $purposeUsage;
    }
}
