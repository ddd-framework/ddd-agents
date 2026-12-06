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
     * The orders with one order per target: entries whose target is the same after normalisation
     * ({@see AgentDriveCopyOrder::getNormalizedTarget()}) become ONE order at the place of the first, with the paths of
     * all of them (each path once, in the order they were named). Orders without a target or without a path stay as they
     * are (each is refused on its own). The orders of this set are left unchanged.
     */
    public function buildOrdersMergedByTarget(): static
    {
        $mergedCopyOrders = new static();
        /** @var array<string, AgentDriveCopyOrder> $mergedOrdersByTarget method-local: the merged order of each target */
        $mergedOrdersByTarget = [];
        foreach ($this->getElements() as $agentDriveCopyOrder) {
            $normalizedTarget = $agentDriveCopyOrder->getNormalizedTarget();
            $hasPath = array_filter($agentDriveCopyOrder->paths, static fn (string $path): bool => trim($path) !== '') !== [];
            if ($normalizedTarget === '' || !$hasPath) {
                $unmergedCopyOrder = AgentDriveCopyOrder::of($agentDriveCopyOrder->paths, $agentDriveCopyOrder->to);
                $mergedCopyOrders->add($unmergedCopyOrder);
                continue;
            }
            if (isset($mergedOrdersByTarget[$normalizedTarget])) {
                $mergedCopyOrder = $mergedOrdersByTarget[$normalizedTarget];
                $mergedCopyOrder->paths = array_values(array_unique([...$mergedCopyOrder->paths, ...$agentDriveCopyOrder->paths]));
                continue;
            }
            $mergedCopyOrder = AgentDriveCopyOrder::of(array_values(array_unique($agentDriveCopyOrder->paths)), $agentDriveCopyOrder->to);
            $mergedOrdersByTarget[$normalizedTarget] = $mergedCopyOrder;
            $mergedCopyOrders->add($mergedCopyOrder);
        }
        return $mergedCopyOrders;
    }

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
