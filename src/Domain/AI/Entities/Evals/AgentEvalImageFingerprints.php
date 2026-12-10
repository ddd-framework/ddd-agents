<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The readings of one picture for the picture check after an evaluation run ({@see AgentEvalImageFingerprint}): the
 * reading as is first, then, for a picture whose ink came from its transparency, the reading laid onto white
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalImageChecksService::buildFingerprintReadings()}). Keyed by object (the
 * default of a value object): two readings with equal hashes both stay.
 *
 * @property AgentEvalImageFingerprint[] $elements
 * @method AgentEvalImageFingerprint[] getElements()
 * @method AgentEvalImageFingerprint|null first()
 * @phpstan-consistent-constructor
 */
class AgentEvalImageFingerprints extends ObjectSet
{
    /**
     * The highest similarity between any reading of this picture and any reading of the other; -1 when either side
     * has no reading.
     */
    public function findBestSimilarityWith(AgentEvalImageFingerprints $otherFingerprints): float
    {
        $bestSimilarity = -1.0;
        foreach ($this->getElements() as $fingerprint) {
            foreach ($otherFingerprints->getElements() as $otherFingerprint) {
                $bestSimilarity = max($bestSimilarity, $fingerprint->compareWith($otherFingerprint));
            }
        }
        return $bestSimilarity;
    }
}
