<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\SignalSources;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * A source that keeps each text while it waits: a running turn's waiting row of it takes a new signal only when the
 * text is the same, so two facts of one source (two locked file versions) are never collapsed into the newest text.
 */
class SignalSourceKeepsEachTextWhileWaitingTest extends TestCase
{
    /** @var array<string, mixed>|null */
    protected ?array $signalSourcesBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $signalSourcesProperty = new ReflectionProperty(ConversationSignalSources::class, 'signalSourcesByValue');
        $this->signalSourcesBefore = $signalSourcesProperty->getValue();
        $signalSourcesProperty->setValue(null, ConversationSignalSources::buildSignalSourcesByValue(
            AIConversationSignalSource::class,
            EachTextKeepingConversationSignalSource::class
        ));
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(ConversationSignalSources::class, 'signalSourcesByValue'))->setValue(null, $this->signalSourcesBefore);
        parent::tearDown();
    }

    public function testTheDefaultTakesTheNewestTextAndASourceMayKeepEachText(): void
    {
        self::assertFalse(AIConversationSignalSource::SUB_AGENT_RUN_ENDED->keepsEachTextWhileWaiting(), 'the default');
        self::assertFalse(AIConversationMessagesService::mergesOnlyIdenticalTextOfSignal(
            static::buildSignal(EachTextKeepingConversationSignalSource::NEWEST_TEXT_KEPT->value),
            EachTextKeepingConversationSignalSource::NEWEST_TEXT_KEPT->value
        ));
        self::assertTrue(AIConversationMessagesService::mergesOnlyIdenticalTextOfSignal(
            static::buildSignal(EachTextKeepingConversationSignalSource::EACH_TEXT_KEPT->value),
            EachTextKeepingConversationSignalSource::EACH_TEXT_KEPT->value
        ));
        self::assertFalse(AIConversationMessagesService::mergesOnlyIdenticalTextOfSignal(static::buildSignal('NO_SUCH_SOURCE'), 'NO_SUCH_SOURCE'));
    }

    protected static function buildSignal(string $signalSource): AIConversationMessage
    {
        $signalMessage = AIConversationMessage::newInstance();
        $signalMessage->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signalMessage->role = AIConversationMessage::ROLE_SYSTEM;
        $signalMessage->signalSource = $signalSource;
        $signalMessage->message = 'a fact';
        return $signalMessage;
    }
}
