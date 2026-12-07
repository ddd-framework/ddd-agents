<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The people of a Slack connection for the admin screens: the workspace's people (no bots, no deleted users) with their
 * account links merged in (a link whose user the workspace read did not return is kept), and how the read went.
 */
class AgentConnectionSlackUsersRead extends ValueObject
{
    public AgentConnectionSlackUsers $users;

    public AgentConnectionSlackWorkspaceRead $workspaceRead;

    public function __construct()
    {
        $this->users = new AgentConnectionSlackUsers();
        $this->workspaceRead = new AgentConnectionSlackWorkspaceRead();
        parent::__construct();
    }
}
