<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What an {@see \DDD\Domain\AI\Services\Files\AgentFileSink} did with a file: stored and released by the malware scan,
 * stored but still in its scan, quarantined or refused (with the reason). A stored file names its path in the own
 * drive and its reference (`drive/<id>`), the form the file tools (`viewImages`, `showImages`, `copyFiles`) take.
 */
class AgentStoredFile extends ValueObject
{
    /** @var string Stored and released: everyone with the right reads it */
    public const string STATE_STORED = 'stored';

    /** @var string Stored, the malware scan has not decided yet: nobody reads it until it does */
    public const string STATE_SCAN_PENDING = 'scanPending';

    /** The words a result line of a file in the malware scan ends with: `drive/29171 "<path>" · in the malware scan, readable in a moment` */
    public const string SCAN_PENDING_LINE_SUFFIX = ' · in the malware scan, readable in a moment';

    /** @var string The scan found malware: nobody can read the file */
    public const string STATE_QUARANTINED = 'quarantined';

    /** @var string Not stored (the drive refused it, a conflict, no drive) */
    public const string STATE_REFUSED = 'refused';

    /** @var string {@see self::STATE_STORED} … */
    public string $state = self::STATE_REFUSED;

    /** @var string|null The path in the drive, without a leading slash (`AI images/2026-12-12 Bike at dusk.png`) */
    public ?string $path = null;

    /** @var string|null The file's reference (`drive/812`) */
    public ?string $reference = null;

    /** @var string|null Why it is not stored or not readable */
    public ?string $reason = null;

    /** @var string|null Its type */
    public ?string $contentType = null;

    /** @var int|null Its size */
    public ?int $sizeBytes = null;

    public static function refused(string $reason, string $state = self::STATE_REFUSED): static
    {
        $agentStoredFile = new static();
        $agentStoredFile->state = $state;
        $agentStoredFile->reason = $reason;
        return $agentStoredFile;
    }

    /** Whether the file was written (stored or in its scan) */
    public function isWritten(): bool
    {
        return in_array($this->state, [self::STATE_STORED, self::STATE_SCAN_PENDING], true);
    }

    /** Keyed by object: two refusals with the same reason are two answers ({@see AgentStoredFiles}) */
    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic((string)spl_object_id($this));
    }
}
