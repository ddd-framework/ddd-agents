<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The send-as addresses of a mailbox ({@see AgentConnectionMailSendAsAddress}). Since 0.43.0.
 *
 * @property AgentConnectionMailSendAsAddress[] $elements
 * @method AgentConnectionMailSendAsAddress[] getElements()
 * @method AgentConnectionMailSendAsAddress|null first()
 * @method AgentConnectionMailSendAsAddress|null getByUniqueKey(string $uniqueKey)
 */
class AgentConnectionMailSendAsAddresses extends ObjectSet
{
    public function findByAddress(string $address): ?AgentConnectionMailSendAsAddress
    {
        $sendAsAddress = $this->getByUniqueKey(AgentConnectionMailSendAsAddress::uniqueKeyStatic(mb_strtolower(trim($address))));
        return $sendAsAddress instanceof AgentConnectionMailSendAsAddress ? $sendAsAddress : null;
    }
}
