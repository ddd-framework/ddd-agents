<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files\Images;

use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Entities\Files\AgentStoredFiles;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What one image tool call produced: the files in the drive (each stored, in its scan, or refused with the reason),
 * the model and provider, the size and quality, the cost, and the sources it worked from.
 */
class AgentGeneratedImageFiles extends ValueObject
{
    /** @var string The operation (`AIImageOperation`) */
    public string $operation = '';

    /** @var AgentStoredFiles One per image, in the provider's order */
    public AgentStoredFiles $storedFiles;

    /** @var string The catalog name of the model */
    public string $modelName = '';

    /** @var string The provider's model id (`gpt-image-2.6-sunburst`) */
    public string $modelExternalId = '';

    /** @var string The provider adapter's name */
    public string $providerName = '';

    /** @var string The size sent */
    public string $size = '';

    /** @var string|null The quality sent */
    public ?string $quality = null;

    /** @var float|null The cost in USD */
    public ?float $costInUSD = null;

    /** @var bool The cost is the catalog's estimate */
    public bool $isCostEstimated = false;

    /** @var bool An enhancement or background removal re-drew the image (no pixel-faithful upscaler or segmentation) */
    public bool $isRerender = false;

    /** @var string[] The references the call worked from (`drive/812`, `media/901`) */
    public array $sourceReferences = [];

    /** @var string|null The mask's reference */
    public ?string $maskReference = null;

    /**
     * @var string|null What the pictures show, in the caller's few words without style (a set item's own text, a
     *     `subject` argument): the files' description, which the drive's search reads; null: the file name hint, else
     *     "AI image"
     */
    public ?string $subject = null;

    /** @var string The folder the files went to */
    public string $folderName = '';

    /** @var string|null The reference of that folder (`drive/<id>`): `showFiles` on it shows the folder to the owner */
    public ?string $folderReference = null;

    public function __construct()
    {
        $this->storedFiles = new AgentStoredFiles();
        parent::__construct();
    }

    public function addStoredFile(AgentStoredFile $agentStoredFile): void
    {
        $this->storedFiles->add($agentStoredFile);
    }

    /** @return string[] The references of the written files */
    public function getWrittenReferences(): array
    {
        return $this->storedFiles->getWrittenReferences();
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->operation . ':' . implode(',', $this->getWrittenReferences()));
    }
}
