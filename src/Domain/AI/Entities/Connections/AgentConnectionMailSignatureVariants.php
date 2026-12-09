<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The variants of the closing blocks of sent mails (`deriveMailSignature`), newest first, the proposed one marked ({@see AgentConnectionMailSignatureVariant}). Since 0.43.0.
 *
 * @property AgentConnectionMailSignatureVariant[] $elements
 * @method AgentConnectionMailSignatureVariant[] getElements()
 * @method AgentConnectionMailSignatureVariant|null first()
 */
class AgentConnectionMailSignatureVariants extends ObjectSet
{
    /** The variant the derivation proposes; null when none was found */
    public function findProposed(): ?AgentConnectionMailSignatureVariant
    {
        foreach ($this->getElements() as $variant) {
            if ($variant->isProposed) {
                return $variant;
            }
        }
        return null;
    }
}
