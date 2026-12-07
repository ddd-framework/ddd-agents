<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

/**
 * A mail attachment is larger than the cap of the read (`AgentConnectionMailAttachmentContent::buildTooLargeText()`):
 * refused before the bytes are fetched when the size is known, else as they arrive; never cut. A refusal of ours,
 * never counted against the connection.
 */
class AgentConnectionMailAttachmentTooLargeException extends AgentConnectionRefusedException
{
}
