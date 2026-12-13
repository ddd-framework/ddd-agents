<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSourceDefaultAnswers;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSpeaker;

/** An application's form submit in the tests: an owner signal that starts an owner turn. */
enum OwnerFormSubmitTestConversationSignalSource: string implements ConversationSignalSource
{
    use ConversationSignalSourceDefaultAnswers;

    case TEST_FORM_SUBMIT = 'TEST_FORM_SUBMIT';

    public function startsATurn(): bool
    {
        return true;
    }

    public function getSpeaker(): ConversationSignalSpeaker
    {
        return ConversationSignalSpeaker::OWNER;
    }
}
