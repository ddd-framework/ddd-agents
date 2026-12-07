<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\Imap\ImapSmtpAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The encoded size the IMAP read allows for an attachment under its cap: base64 about 1.37 times, quoted-printable up
 * to three characters per byte, unencoded the cap itself — so an attachment within the cap is never refused for its
 * transfer encoding.
 */
class ImapAttachmentEncodedCapTest extends UnitTestCase
{
    public function testEachTransferEncodingGetsRoomForItsOverhead(): void
    {
        $maximumBytes = 1_000_000;
        $base64Bytes = strlen(chunk_split(base64_encode(random_bytes($maximumBytes)), 76, "\r\n"));
        self::assertGreaterThanOrEqual($base64Bytes, ImapSmtpAgentConnectionAdapter::findMaximumEncodedBytes('base64', $maximumBytes));
        $quotedPrintableBytes = strlen(quoted_printable_encode(str_repeat("\xFF", $maximumBytes)));
        self::assertGreaterThanOrEqual($quotedPrintableBytes, ImapSmtpAgentConnectionAdapter::findMaximumEncodedBytes('quoted-printable', $maximumBytes), 'binary in quoted-printable: =XX per byte plus soft breaks');
        self::assertSame($maximumBytes, ImapSmtpAgentConnectionAdapter::findMaximumEncodedBytes('', $maximumBytes));
    }
}
