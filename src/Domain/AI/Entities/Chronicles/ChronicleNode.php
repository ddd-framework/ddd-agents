<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\AI\Entities\MCPPackages\LlmRendering\LlmTextRendering;
use DDD\Domain\AI\Repo\DB\Chronicles\DBChronicleNode;
use DDD\Domain\AI\Services\Chronicles\ChronicleNodesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * One entry of the agent's chronicle: what happened in one area during one period (a day, an ISO week, a calendar
 * month, a year on the chronicle's calendar, `AI.chronicle.timezone`). The period, the numbers (`facts`) and the records
 * (`references`) are written by code from the host's area source ({@see \DDD\Domain\AI\Interfaces\ChronicleAreaInterface});
 * the model writes only the headline, the prose, the attention items and the importance, once per entry
 * ({@see \DDD\Domain\AI\Services\Chronicles\ChronicleWriterService}). An entry is a record: the writer never writes a
 * period twice (`coverageKey`); the backfill command may rewrite one on purpose.
 *
 * The areas are the host's ({@see \DDD\Domain\AI\Services\Chronicles\ChronicleAreasService}); {@see self::AREA_OVERALL}
 * is the package's entry across them. Read rights: {@see DBChronicleNode}. Only the writer stores an entry.
 *
 * @method static ChronicleNodesService getService()
 * @method static DBChronicleNode getRepoClassInstance(string $repoType = null)
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBChronicleNode::class)]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['area', 'periodType', 'periodTo'])]
class ChronicleNode extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /**
     * @var string The entry across every area: written after them from their entries (no fact gathering of its own),
     *     the connecting story of the period
     */
    public const string AREA_OVERALL = 'OVERALL';

    /** @var int The longest area name */
    public const int AREA_MAX_LENGTH = 32;

    public const string INTERVAL_DAY = 'DAY';

    public const string INTERVAL_WEEK = 'WEEK';

    public const string INTERVAL_MONTH = 'MONTH';

    public const string INTERVAL_YEAR = 'YEAR';

    /** @var string[] Every interval, shortest first */
    public const array INTERVALS = [self::INTERVAL_DAY, self::INTERVAL_WEEK, self::INTERVAL_MONTH, self::INTERVAL_YEAR];

    /** @var string[] The interval a roll-up is written from, by the roll-up's interval */
    public const array CHILD_INTERVALS = [
        self::INTERVAL_WEEK => self::INTERVAL_DAY,
        self::INTERVAL_MONTH => self::INTERVAL_WEEK,
        self::INTERVAL_YEAR => self::INTERVAL_MONTH,
    ];

    /** @var int[] The longest prose per interval, in characters */
    public const array SUMMARY_MAX_LENGTHS = [
        self::INTERVAL_DAY => 3000,
        self::INTERVAL_WEEK => 4000,
        self::INTERVAL_MONTH => 5000,
        self::INTERVAL_YEAR => 6000,
    ];

    public const int HEADLINE_MAX_LENGTH = 200;

    /** @var string Written by the scheduled run (the tool writeDueChronicleNodes) */
    public const string GENERATED_BY_SCHEDULE = 'SCHEDULE';

    /** @var string Written by the backfill or the write command */
    public const string GENERATED_BY_CONSOLE = 'CONSOLE';

    /** @var string Written by an evaluation case (deleted by its cleanup) */
    public const string GENERATED_BY_EVAL = 'EVAL';

    public const array GENERATED_BY = [self::GENERATED_BY_SCHEDULE, self::GENERATED_BY_CONSOLE, self::GENERATED_BY_EVAL];

    /** @var string|null The area: {@see self::AREA_OVERALL} or an area of the host */
    #[NotNull]
    #[Length(max: self::AREA_MAX_LENGTH)]
    public ?string $area;

    /** @var string|null The interval of the period: DAY, WEEK, MONTH or YEAR */
    #[NotNull]
    #[Choice(choices: self::INTERVALS)]
    #[Length(max: 8)]
    public ?string $periodType;

    /** @var Date|null First day of the period (the chronicle's calendar), written by code */
    #[NotNull]
    public ?Date $periodFrom;

    /** @var Date|null Last day of the period (inclusive), written by code */
    #[NotNull]
    public ?Date $periodTo;

    /** @var string|null One sentence: the most important thing of the period */
    #[Length(max: self::HEADLINE_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $headline;

    /** @var string|null The prose in markdown, sections `## <aspect>`; neutral voice, ids instead of personal data */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $summaryText;

    /** @var ChronicleAttention|null What someone should look at */
    public ?ChronicleAttention $attention;

    /** @var int|null 1 (a quiet period) to 5 (something broke or changed the business) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $importance;

    /** @var ChronicleFacts|null The numbers, lifted by code from the database */
    public ?ChronicleFacts $facts;

    /** @var ChronicleReferences|null The records the fact sheet named, and the entries a roll-up covers */
    public ?ChronicleReferences $references;

    /** @var string|null area|periodType|periodFrom: one entry per area and period */
    #[NotNull]
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_UNIQUE)]
    public ?string $coverageKey;

    /** @var string|null SCHEDULE, CONSOLE or EVAL */
    #[Choice(choices: self::GENERATED_BY)]
    #[Length(max: 16)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $generatedBy;

    /** @var int|null The scheduled run conversation that wrote it */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $sourceConversationId;

    /** @var string|null The model that wrote the prose */
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $aiModelName;

    /**
     * @param string $area
     * @param string $periodType
     * @param Date $periodFrom
     * @return string The key of one entry per area and period
     */
    public static function buildCoverageKey(string $area, string $periodType, Date $periodFrom): string
    {
        return $area . '|' . $periodType . '|' . $periodFrom->format('Y-m-d');
    }

    /**
     * @param string $periodType
     * @return bool Whether the value is one of {@see self::INTERVALS}
     */
    public static function isInterval(string $periodType): bool
    {
        return in_array($periodType, static::INTERVALS, true);
    }

    /**
     * "2026-11-25 (Wed)", "2026-W47 (2026-11-16 – 2026-11-22)", "2026-11", "2026"
     *
     * @return string
     */
    public function describePeriod(): string
    {
        $periodFrom = $this->periodFrom ?? null;
        $periodTo = $this->periodTo ?? null;
        if ($periodFrom === null || $periodTo === null) {
            return '?';
        }
        return match ($this->periodType ?? null) {
            self::INTERVAL_WEEK => $periodFrom->format('o-\WW') . ' (' . $periodFrom->format('Y-m-d') . ' – ' . $periodTo->format('Y-m-d') . ')',
            self::INTERVAL_MONTH => $periodFrom->format('Y-m'),
            self::INTERVAL_YEAR => $periodFrom->format('Y'),
            default => $periodFrom->format('Y-m-d') . ' (' . $periodFrom->format('D') . ')',
        };
    }

    /**
     * `#41 SUPPORT DAY 2026-11-25 (Wed) · importance 3 · "Import tickets after the outage" · 2 attention items`
     *
     * @return string
     */
    public function toLlmLine(): string
    {
        $line = '#' . ($this->id ?? '?') . ' ' . ($this->area ?? '?') . ' ' . ($this->periodType ?? '?') . ' ' . $this->describePeriod()
            . ' · importance ' . ($this->importance ?? '?');
        $headline = trim((string)($this->headline ?? ''));
        if ($headline !== '') {
            $line .= ' · "' . LlmTextRendering::shorten(LlmTextRendering::toSingleLine($headline), static::HEADLINE_MAX_LENGTH) . '"';
        }
        $attentionCount = count($this->getAttentionItems());
        if ($attentionCount > 0) {
            $line .= ' · ' . $attentionCount . ' attention item' . ($attentionCount === 1 ? '' : 's');
        }
        return $line;
    }

    /**
     * @return string[] The attention items, most important first; empty without any
     */
    public function getAttentionItems(): array
    {
        return isset($this->attention) ? $this->attention->items : [];
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
