<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The sections of a fact sheet, by title, in the order they were first added.
 *
 * @property ChronicleFactSheetSection[] $elements
 * @method ChronicleFactSheetSection[] getElements()
 * @method ChronicleFactSheetSection|null first()
 */
class ChronicleFactSheetSections extends ObjectSet
{
    /**
     * @param string $title
     * @return ChronicleFactSheetSection The section of the title, added when it is new
     */
    public function findOrAddSection(string $title): ChronicleFactSheetSection
    {
        $chronicleFactSheetSection = $this->getByUniqueKey(ChronicleFactSheetSection::uniqueKeyStatic($title));
        if ($chronicleFactSheetSection instanceof ChronicleFactSheetSection) {
            return $chronicleFactSheetSection;
        }
        $chronicleFactSheetSection = ChronicleFactSheetSection::create($title);
        $this->add($chronicleFactSheetSection);
        return $chronicleFactSheetSection;
    }
}
