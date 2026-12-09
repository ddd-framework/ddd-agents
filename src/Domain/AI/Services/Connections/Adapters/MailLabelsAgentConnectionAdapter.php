<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailLabels;

/**
 * A mailbox whose labels can be listed: the choices of the read boundary of mail ("narrow the reading", a LABEL
 * boundary stores the label ids). Optional beside {@see MailAgentConnectionAdapter}; a mailbox without it takes free
 * entry. Since the permissions release.
 */
interface MailLabelsAgentConnectionAdapter
{
    /** Every label of the mailbox: the system labels (INBOX, SENT …) and the person's own, by name */
    public function listMailLabels(): AgentConnectionMailLabels;
}
