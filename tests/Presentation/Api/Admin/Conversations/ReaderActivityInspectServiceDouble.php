<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLines;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentReaderActivity;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;

/** The inspect service answering a running turn with one step line and one open background job; reads nothing. */
class ReaderActivityInspectServiceDouble extends BackgroundJobsInspectServiceDouble
{
    public function findReaderActivity(AIConversation $conversation, ?int $turnMessageId, bool $liftRights): AgentReaderActivity
    {
        $agentReaderActivity = AgentReaderActivity::newInstance();
        $agentReaderActivity->turnMessageId = 70;
        $agentReaderActivity->turnRunning = true;
        $agentReaderActivity->elements = new AgentActivityLines();
        $agentActivityLine = new AgentActivityLine();
        $agentActivityLine->toolCallMessageId = 71;
        $agentActivityLine->stepName = 'find worlds';
        $agentReaderActivity->elements->add($agentActivityLine);
        $agentReaderActivity->runningBackgroundJobs = AgentBackgroundJobs::newInstance();
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = 3;
        $agentReaderActivity->runningBackgroundJobs->add($agentBackgroundJob);
        return $agentReaderActivity;
    }
}
