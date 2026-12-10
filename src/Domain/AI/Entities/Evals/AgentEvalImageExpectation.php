<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One picture of the picture check after an evaluation run ({@see AgentEvalImagesAfterRunCheck}): where the stored
 * picture is found (a dotted `path` into the read's structured result, or a fixed `file`), the reference pictures it
 * is compared with and the least similarity it needs — or, with `absent`, that no picture may be there.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalImageExpectation extends ValueObject
{
    /** @var float The least similarity a picture needs when its entry names none */
    public const float DEFAULT_MIN_SIMILARITY = 0.78;

    /** @var string The dotted path into the read's structured result; empty with a fixed `file` */
    public string $resultPath = '';

    /** @var string A fixed file (drive path of the case's workspace or file reference); empty with a `path` */
    public string $fixedFile = '';

    /** @var string[] The reference pictures: paths relative to the project directory, or file references */
    public array $referenceFiles = [];

    /** @var float The least similarity (0..1) to the best matching reference */
    public float $minSimilarity = self::DEFAULT_MIN_SIMILARITY;

    /** @var bool Whether the place must hold NO picture */
    public bool $isAbsenceExpected = false;

    /** The expectation of one `images` entry; null without `path` and `file`. */
    public static function fromBlockEntry(mixed $blockEntry): ?static
    {
        if (!is_array($blockEntry)) {
            return null;
        }
        $resultPath = trim((string)($blockEntry['path'] ?? ''));
        $fixedFile = trim((string)($blockEntry['file'] ?? ''));
        if ($resultPath === '' && $fixedFile === '') {
            return null;
        }
        $agentEvalImageExpectation = static::newInstance();
        $agentEvalImageExpectation->resultPath = $resultPath;
        $agentEvalImageExpectation->fixedFile = $fixedFile;
        $agentEvalImageExpectation->referenceFiles = array_values(array_filter(
            array_map(static fn(mixed $referenceFile): string => trim((string)$referenceFile), (array)($blockEntry['reference'] ?? [])),
            static fn(string $referenceFile): bool => $referenceFile !== ''
        ));
        if (is_numeric($blockEntry['minSimilarity'] ?? null)) {
            $agentEvalImageExpectation->minSimilarity = max(0.0, min(1.0, (float)$blockEntry['minSimilarity']));
        }
        $agentEvalImageExpectation->isAbsenceExpected = ($blockEntry['absent'] ?? false) === true;
        return $agentEvalImageExpectation;
    }

    /**
     * The stored file the entry names: its fixed file, else the value at its path in the read's structured result (a
     * string or an integer id; anything else = none). Empty when there is none.
     */
    public function findStoredFile(mixed $structuredContent): string
    {
        if ($this->fixedFile !== '') {
            return $this->fixedFile;
        }
        $value = AgentEvalToolResultExtraction::forStructuredContentPath($this->resultPath)->resolveValueFromStructuredContent($structuredContent);
        return is_string($value) ? trim($value) : (is_int($value) ? (string)$value : '');
    }

    /** The label in a failure sentence: `imagesAfterRun[<path or file>]`. */
    public function buildLabel(): string
    {
        return 'imagesAfterRun[' . ($this->resultPath !== '' ? $this->resultPath : $this->fixedFile) . ']';
    }

    /** One entry per object: two entries may name the same place with different references. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
