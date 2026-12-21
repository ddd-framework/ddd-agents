<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The records a chronicle entry names, at most {@see self::MAX_REFERENCES}.
 *
 * @property ChronicleReference[] $elements
 * @method ChronicleReference[] getElements()
 * @method ChronicleReference|null first()
 */
class ChronicleReferences extends ObjectSet
{
    /** @var int The most references one entry keeps */
    public const int MAX_REFERENCES = 120;

    /**
     * @param string $kind
     * @param int $recordId
     * @param string|null $label
     * @return void
     */
    public function addReference(string $kind, int $recordId, ?string $label = null): void
    {
        if ($this->count() >= static::MAX_REFERENCES) {
            return;
        }
        $chronicleReference = ChronicleReference::create($kind, $recordId, $label);
        $this->add($chronicleReference);
    }

    /**
     * A record with the reasons it stands out. Use a kind of its own (e.g. `REMARKABLE_TICKET`) when the same record
     * is also named plainly: two references of one kind and id are one.
     *
     * @param string $kind
     * @param int $recordId
     * @param string[] $reasonCodes
     * @param string|null $label
     * @return void
     */
    public function addReferenceWithReasonCodes(string $kind, int $recordId, array $reasonCodes, ?string $label = null): void
    {
        if ($this->count() >= static::MAX_REFERENCES) {
            return;
        }
        $chronicleReference = ChronicleReference::create($kind, $recordId, $label);
        $chronicleReference->reasonCodes = array_values(array_map('strval', $reasonCodes));
        $this->add($chronicleReference);
    }

    /**
     * @param string $kind
     * @return int[] The record ids of one kind
     */
    public function getIdsOfKind(string $kind): array
    {
        $recordIds = [];
        foreach ($this->getElements() as $chronicleReference) {
            if ($chronicleReference->kind === $kind) {
                $recordIds[] = $chronicleReference->recordId;
            }
        }
        return $recordIds;
    }
}
