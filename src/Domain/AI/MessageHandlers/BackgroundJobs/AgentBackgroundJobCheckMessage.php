<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\BackgroundJobs;

use DDD\Domain\AI\Interfaces\AIConversationOverheadCostsMessageInterface;
use DDD\Domain\AI\MessageHandlers\AgentMessengerTransports;
use DDD\Domain\Base\Entities\MessageHandlers\AppMessage;

/**
 * Checks ONE background job once ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::checkJob()}),
 * dispatched with a `DelayStamp` of one of {@see self::CHECK_DELAYS_SECONDS}. The chain is fenced by
 * {@see $expectedNextCheckAt}: a message whose moment the row no longer carries ends without effect. A message the
 * application does not route runs at once in the dispatching process; the check then finds itself before `nextCheckAt`
 * and does nothing, and the reaper redispatches the overdue check.
 *
 * Ids on the wire only: the handler reloads the job.
 */
class AgentBackgroundJobCheckMessage extends AppMessage implements AIConversationOverheadCostsMessageInterface
{
    /** @var string The transport the handler consumes */
    public const string TRANSPORT = AgentMessengerTransports::BACKGROUND_JOBS;

    /** @var int[] The fixed check steps: each value is one delay queue of the host */
    public const array CHECK_DELAYS_SECONDS = [2, 5, 10, 30];

    public static string $messageHandler = AgentBackgroundJobCheckHandler::class;

    public int $agentBackgroundJobId;

    /** @var string `Y-m-d H:i:s` of the expected nextCheckAt: an outrun chain ends at the comparison */
    public string $expectedNextCheckAt;

    /**
     * @var int|null The root conversation of the job: the end's notification may screen the outcome (a model call),
     * filed under it by the host's overhead-cost middleware; null on a message serialized before the field existed
     */
    public ?int $aiConversationId = null;

    public function __construct(int $agentBackgroundJobId, string $expectedNextCheckAt, ?int $aiConversationId = null)
    {
        parent::__construct();
        $this->agentBackgroundJobId = $agentBackgroundJobId;
        $this->expectedNextCheckAt = $expectedNextCheckAt;
        $this->aiConversationId = $aiConversationId;
    }

    public function getAIConversationIdForOverheadCosts(): ?int
    {
        return $this->aiConversationId ?? null;
    }
}
