<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;

/** The fake mailbox, counting every attachment lookup and every fetch of an attachment's bytes */
class CountingFakeMailAgentConnectionAdapter extends FakeAgentConnectionAdapter
{
    /** @var string[] `<messageId>/<attachmentId>` of every lookup, in order */
    public array $attachmentLookups = [];

    public int $attachmentByteFetches = 0;

    public function readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent
    {
        $this->attachmentLookups[] = $messageId . '/' . $attachmentId;
        return parent::readMailAttachment($messageId, $attachmentId, $maximumBytes);
    }

    protected function readFixtureAttachmentBytes(array $listedAttachment): string|false
    {
        $this->attachmentByteFetches++;
        return parent::readFixtureAttachmentBytes($listedAttachment);
    }
}
