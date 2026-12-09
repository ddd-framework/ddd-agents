<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The filled layouts of a signature (`proposeMailSignatureDesign`), in the order they were built ({@see AgentConnectionMailSignatureDesign}). Since 0.43.0.
 *
 * @property AgentConnectionMailSignatureDesign[] $elements
 * @method AgentConnectionMailSignatureDesign[] getElements()
 * @method AgentConnectionMailSignatureDesign|null first()
 */
class AgentConnectionMailSignatureDesigns extends ObjectSet
{
}
