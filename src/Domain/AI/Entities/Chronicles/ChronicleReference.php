<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A record a chronicle entry names (by code, from the fact sheet): a record of the host (its kind is the host's,
 * e.g. `ORDER`, `TICKET`) or an entry a roll-up covers ({@see self::KIND_CHRONICLE_NODE}).
 */
class ChronicleReference extends ValueObject
{
    /** @var string Another chronicle entry: the entries a roll-up or the overall entry is written from */
    public const string KIND_CHRONICLE_NODE = 'CHRONICLE_NODE';

    /** @var int The longest kind */
    public const int KIND_MAX_LENGTH = 48;

    /** @var int The longest label */
    public const int LABEL_MAX_LENGTH = 120;

    /** @var string What the id is: {@see self::KIND_CHRONICLE_NODE} or a kind of the host */
    public string $kind = self::KIND_CHRONICLE_NODE;

    /** @var int The id of the record */
    public int $recordId = 0;

    /** @var string|null A short label, e.g. the record's name */
    public ?string $label = null;

    /** @var string[] Why the record stands out (codes of the host's area source); empty for a plain reference */
    public array $reasonCodes = [];

    /**
     * @param string $kind
     * @param int $recordId
     * @param string|null $label
     * @return static
     */
    public static function create(string $kind, int $recordId, ?string $label = null): static
    {
        $chronicleReference = new static();
        $chronicleReference->kind = mb_substr($kind, 0, static::KIND_MAX_LENGTH);
        $chronicleReference->recordId = $recordId;
        $chronicleReference->label = $label !== null ? mb_substr($label, 0, static::LABEL_MAX_LENGTH) : null;
        return $chronicleReference;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->kind . '_' . $this->recordId);
    }
}
