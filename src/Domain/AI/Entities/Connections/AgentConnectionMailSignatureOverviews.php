<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The signature of every send-as address of a mail connection, as the admin section "Signature" lists them ({@see AgentConnectionMailSignatureOverview}). Since 0.43.0.
 *
 * @property AgentConnectionMailSignatureOverview[] $elements
 * @method AgentConnectionMailSignatureOverview[] getElements()
 * @method AgentConnectionMailSignatureOverview|null first()
 */
class AgentConnectionMailSignatureOverviews extends ObjectSet
{
}
