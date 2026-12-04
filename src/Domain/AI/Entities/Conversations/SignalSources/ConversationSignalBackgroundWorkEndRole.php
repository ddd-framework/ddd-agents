<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\SignalSources;

/**
 * The role a signal source plays as the END of background work (a sub-agent's run, a background job), answered by
 * {@see ConversationSignalSource::getBackgroundWorkEndRole()}; null for every other source. The core reads the role
 * instead of a list of source names: an end that resumes the conversation, one that waits for its next turn, and the
 * loop's replays of both. A module declares its own end sources by answering the question in its enum.
 */
enum ConversationSignalBackgroundWorkEndRole: string
{
    /** The end resumes the conversation (it is woken to read it) */
    case RESUMES = 'RESUMES';

    /** The end waits for the conversation's next genuine turn */
    case WITHOUT_RESUME = 'WITHOUT_RESUME';

    /** The loop's replay of a {@see self::RESUMES} end that landed while a model call ran */
    case RESUMES_REPLAY = 'RESUMES_REPLAY';

    /** The loop's replay of a {@see self::WITHOUT_RESUME} end */
    case WITHOUT_RESUME_REPLAY = 'WITHOUT_RESUME_REPLAY';
}
