<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;

/**
 * What the code knows about one area and period before the model writes: sections of lines, the numbers (facts, copied
 * onto the entry unchanged), the records (references), the attention candidates the code found, and for a roll-up the
 * entries it covers. The host's area source fills it ({@see \DDD\Domain\AI\Interfaces\ChronicleAreaInterface}); the
 * writer adds the covered entries. Never stored; the entry keeps facts and references.
 */
class ChronicleFactSheet extends ValueObject
{
    /** @var string The area */
    public string $area = '';

    /** @var string What the area covers, as its source describes it (the model reads it) */
    public string $areaDescription = '';

    /** @var string One of ChronicleNode::INTERVALS */
    public string $periodType = ChronicleNode::INTERVAL_DAY;

    public ?Date $periodFrom = null;

    public ?Date $periodTo = null;

    /** @var ChronicleFactSheetSections The sections of lines */
    public ChronicleFactSheetSections $sections;

    /** @var string[] What the code flagged: a setup that looks wrong, a jump, a wave */
    public array $attentionCandidates = [];

    /** @var ChronicleFacts The numbers */
    public ChronicleFacts $facts;

    /** @var ChronicleReferences The records */
    public ChronicleReferences $references;

    /** @var string[] The covered entries of a roll-up as text, oldest first */
    public array $coveredNodeTexts = [];

    /** @var string[] What the fact sheet could not read (a source that is missing, a failed call) */
    public array $gaps = [];

    public function __construct()
    {
        $this->sections = new ChronicleFactSheetSections();
        $this->facts = new ChronicleFacts();
        $this->references = new ChronicleReferences();
    }

    /**
     * @param string $area
     * @param ChroniclePeriod $chroniclePeriod
     * @return static The empty sheet of one area and period
     */
    public static function create(string $area, ChroniclePeriod $chroniclePeriod): static
    {
        $chronicleFactSheet = new static();
        $chronicleFactSheet->area = $area;
        $chronicleFactSheet->periodType = $chroniclePeriod->periodType;
        $chronicleFactSheet->periodFrom = $chroniclePeriod->getFirstDate();
        $chronicleFactSheet->periodTo = $chroniclePeriod->getLastDate();
        return $chronicleFactSheet;
    }

    /**
     * @param string $sectionTitle
     * @param string ...$lines
     * @return void
     */
    public function addLines(string $sectionTitle, string ...$lines): void
    {
        $chronicleFactSheetSection = $this->sections->findOrAddSection($sectionTitle);
        foreach ($lines as $line) {
            $chronicleFactSheetSection->lines[] = $line;
        }
    }

    /**
     * A number as a fact of the entry and as a line of a section.
     *
     * @param string $sectionTitle
     * @param string $key
     * @param string $label
     * @param float|int $value
     * @param string|null $unit
     * @return void
     */
    public function addFactWithLine(string $sectionTitle, string $key, string $label, float|int $value, ?string $unit = null): void
    {
        $this->facts->addFact($key, $label, $value, $unit);
        $this->addLines($sectionTitle, ChronicleFact::create($key, $label, $value, $unit)->toLine());
    }

    /**
     * @param string $attentionCandidate
     * @return void
     */
    public function addAttentionCandidate(string $attentionCandidate): void
    {
        $this->attentionCandidates[] = $attentionCandidate;
    }

    /**
     * @param string $gap What could not be read
     * @return void
     */
    public function addGap(string $gap): void
    {
        $this->gaps[] = $gap;
    }

    /**
     * @return string `2026-11-25 (Wednesday)` or `2026-11-01 – 2026-11-30`
     */
    public function describePeriod(): string
    {
        $periodFrom = $this->periodFrom?->format('Y-m-d') ?? '?';
        $periodTo = $this->periodTo?->format('Y-m-d') ?? '?';
        return $periodFrom === $periodTo ? $periodFrom . ' (' . $this->periodFrom?->format('l') . ')' : $periodFrom . ' – ' . $periodTo;
    }

    /**
     * @return string The fact sheet as the model reads it
     */
    public function toModelText(): string
    {
        $text = 'Area: ' . $this->area . "\n";
        if (trim($this->areaDescription) !== '') {
            $text .= 'The area covers: ' . trim($this->areaDescription) . "\n";
        }
        $text .= 'Interval: ' . $this->periodType . "\nPeriod: " . $this->describePeriod() . ' (' . ChroniclePeriod::getTimezone()->getName() . ")\n";
        foreach ($this->sections->getElements() as $chronicleFactSheetSection) {
            $text .= "\n## " . $chronicleFactSheetSection->title . "\n" . ($chronicleFactSheetSection->lines === []
                ? "- none\n"
                : '- ' . implode("\n- ", $chronicleFactSheetSection->lines) . "\n");
        }
        $text .= "\n## Attention candidates (found by the code)\n" . ($this->attentionCandidates === []
            ? "- none\n"
            : '- ' . implode("\n- ", $this->attentionCandidates) . "\n");
        if ($this->gaps !== []) {
            $text .= "\n## Not available for this period\n" . '- ' . implode("\n- ", $this->gaps) . "\n";
        }
        if ($this->coveredNodeTexts !== []) {
            $text .= "\n## Entries of the shorter periods this one covers\n\n" . implode("\n\n", $this->coveredNodeTexts) . "\n";
        }
        return $text;
    }
}
