<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The results of a `copyFiles` call with several targets, one per target, in the order of the call.
 *
 * @property AgentDriveCopyTargetResult[] $elements
 * @method AgentDriveCopyTargetResult|null first()
 * @method AgentDriveCopyTargetResult[] getElements()
 */
class AgentDriveCopyTargetResults extends ObjectSet
{
    /** How many targets ended with the status `$status` */
    public function countWithStatus(string $status): int
    {
        $count = 0;
        foreach ($this->getElements() as $agentDriveCopyTargetResult) {
            if ($agentDriveCopyTargetResult->status === $status) {
                $count++;
            }
        }
        return $count;
    }

    /** The files copied over all targets */
    public function countCopiedFiles(): int
    {
        $copiedCount = 0;
        foreach ($this->getElements() as $agentDriveCopyTargetResult) {
            $copiedCount += $agentDriveCopyTargetResult->copiedCount;
        }
        return $copiedCount;
    }

    public function toLlmMarkdown(): string
    {
        $markdownBlocks = [];
        foreach ($this->getElements() as $agentDriveCopyTargetResult) {
            $markdownBlocks[] = $agentDriveCopyTargetResult->toLlmMarkdown();
        }
        return implode("\n", $markdownBlocks);
    }
}
