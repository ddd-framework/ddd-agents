<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The targets of one `copyFiles` call (`copies`), in the order the model wrote them.
 *
 * @property AgentDriveCopyOrder[] $elements
 * @method AgentDriveCopyOrder|null first()
 * @method AgentDriveCopyOrder[] getElements()
 */
class AgentDriveCopyOrders extends ObjectSet
{
    /**
     * The orders as the tool argument `copies`: what a stored step of the call carries for these targets.
     *
     * @return array<string, mixed>
     */
    public function toToolArguments(): array
    {
        $copiesArgument = [];
        foreach ($this->getElements() as $agentDriveCopyOrder) {
            $copiesArgument[] = $agentDriveCopyOrder->toToolArgument();
        }
        return ['copies' => $copiesArgument];
    }
}
