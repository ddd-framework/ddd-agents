<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Interfaces;

use DDD\Domain\AI\Entities\Chronicles\ChronicleFactSheet;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One area of the agent's chronicle, provided by the host: what happened in it during a period, as numbers, lines,
 * records and attention candidates the code reads from the database. The chronicle writer asks every implementation
 * (a service of the host, registered by this tag, autoconfigured) for its fact sheet and has the model write the prose
 * from it. A host without an implementation has no chronicle: nothing is written, the tools and the situation block stay
 * empty.
 *
 * Contract:
 * - {@see getAreaName()} is stable (it is stored on every entry), upper case, at most 32 characters, never `OVERALL`;
 * - {@see composeFactSheet()} only reads; it fills the sheet it gets and adds a gap for what it could not read instead of
 *   throwing (a throw fails only this area's entry of the period);
 * - numbers and ids come from the database; texts written by people (names, titles) are data for the model.
 */
#[AutoconfigureTag(ChronicleAreaInterface::TAG)]
interface ChronicleAreaInterface
{
    public const string TAG = 'ai.chronicle.area';

    /**
     * @return string The area's stable name, e.g. `SUPPORT`
     */
    public function getAreaName(): string;

    /**
     * @return string What the area covers, one English sentence (the model and the tools read it)
     */
    public function getAreaDescription(): string;

    /**
     * Fills the fact sheet of one period: sections of lines ({@see ChronicleFactSheet::addLines()}), numbers
     * ({@see ChronicleFactSheet::addFactWithLine()}), records ({@see ChronicleFactSheet::$references}), attention
     * candidates and gaps.
     *
     * @param ChronicleFactSheet $chronicleFactSheet
     * @param ChroniclePeriod $chroniclePeriod
     * @return void
     */
    public function composeFactSheet(ChronicleFactSheet $chronicleFactSheet, ChroniclePeriod $chroniclePeriod): void;
}
