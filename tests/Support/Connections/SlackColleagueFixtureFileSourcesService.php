<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\Common\Entities\Files\Sources\FileContent;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFamily;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileSourcesService;

/** One picture `images/901`, readable */
class SlackColleagueFixtureFileSourcesService extends FileSourcesService
{
    public function findFileReference(string $text): ?FileReference
    {
        return $text === 'images/901' ? new FileReference('images', '901') : null;
    }

    public function requireFileFacts(FileReference $fileReference): FileFacts
    {
        $fileFacts = new FileFacts();
        $fileFacts->fileReference = $fileReference;
        $fileFacts->name = 'sponsor.png';
        $fileFacts->contentType = 'image/png';
        $fileFacts->family = FileFamily::IMAGE;
        $fileFacts->sizeBytes = 3;
        return $fileFacts;
    }

    public function readFileContent(FileReference $fileReference, int $maxBytes, ?int $maxSourcePixels = null): FileContent
    {
        return FileContent::fromFactsAndContent($this->requireFileFacts($fileReference), 'abc');
    }
}
