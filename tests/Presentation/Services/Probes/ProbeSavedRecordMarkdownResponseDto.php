<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;

/** A write result the model reads as markdown, with its record's id and the ids of related records. */
class ProbeSavedRecordMarkdownResponseDto extends RestResponseDto implements LlmMarkdownRenderable
{
    /** @var int The record the call saved */
    public int $entityId = 41;

    /** @var string */
    public string $title = 'Spring delivery';

    /** @var int[] */
    public array $relatedIds = [7, 8];

    public function toLlmMarkdown(): string
    {
        return 'Saved order #' . $this->entityId . ' "' . $this->title . '".';
    }
}
