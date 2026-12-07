<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The channels of a Slack connection for the admin screens: the workspace's channels with the bot's membership merged
 * with the released ones (a released channel the workspace read did not return is kept, without member data), and how
 * the read went.
 */
class AgentConnectionSlackChannelsRead extends ValueObject
{
    public AgentConnectionSlackChannels $channels;

    public AgentConnectionSlackWorkspaceRead $workspaceRead;

    /** @var string|null The bot's name in the workspace (the handle of `/invite @…`); null when it could not be read */
    public ?string $botName = null;

    public function __construct()
    {
        $this->channels = new AgentConnectionSlackChannels();
        $this->workspaceRead = new AgentConnectionSlackWorkspaceRead();
        parent::__construct();
    }
}
