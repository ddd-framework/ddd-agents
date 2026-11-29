<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationPostMessagePostRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The message text is plain text: a request body hydrates it verbatim (no HTML purifier), so text in angle brackets
 * reaches the model as written. Every other string of the body keeps the purifier.
 */
class AIConversationMessageVerbatimTextTest extends UnitTestCase
{
    protected const string OWNER_TEXT = 'Hol sie mit "drive pin drivespaces/<ordner>/<datei>" und zeig <b>fett</b> & <script>x</script> als Text.';

    public function testARequestBodyKeepsTheMessageTextVerbatim(): void
    {
        $body = (object)['message' => self::OWNER_TEXT, 'role' => 'user<ordner>'];
        $aiConversationMessage = new AIConversationMessage();
        $aiConversationMessage->setPropertiesFromObject($body, sanitizeInput: true);

        self::assertSame(self::OWNER_TEXT, $aiConversationMessage->message);
        self::assertSame('user', $aiConversationMessage->role);
    }

    public function testThePostMessageDtoKeepsTheNestedMessageTextVerbatim(): void
    {
        $body = (object)['aiConversationMessage' => (object)['message' => self::OWNER_TEXT]];
        $requestDto = new AIConversationPostMessagePostRequestDto();
        $requestDto->setPropertiesFromObject($body, sanitizeInput: true);

        self::assertSame(self::OWNER_TEXT, $requestDto->aiConversationMessage->message);
    }
}
