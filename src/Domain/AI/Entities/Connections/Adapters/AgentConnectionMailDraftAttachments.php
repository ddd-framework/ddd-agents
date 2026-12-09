<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files of a drafted or sent mail ({@see AgentConnectionMailDraftAttachment}). Since 0.41.0.
 *
 * @property AgentConnectionMailDraftAttachment[] $elements
 * @method AgentConnectionMailDraftAttachment[] getElements()
 * @method AgentConnectionMailDraftAttachment|null first()
 */
class AgentConnectionMailDraftAttachments extends ObjectSet
{
    /** @return AgentConnectionMailDraftAttachment[] the files a person sees as attachments (no picture in the text) */
    public function getAttachedFiles(): array
    {
        $attachedFiles = [];
        foreach ($this->getElements() as $attachment) {
            if (!$attachment->isInlinePicture()) {
                $attachedFiles[] = $attachment;
            }
        }
        return $attachedFiles;
    }

    public function getTotalSizeBytes(): int
    {
        $totalSizeBytes = 0;
        foreach ($this->getElements() as $attachment) {
            $totalSizeBytes += (int)($attachment->sizeBytes ?? 0);
        }
        return $totalSizeBytes;
    }
}
