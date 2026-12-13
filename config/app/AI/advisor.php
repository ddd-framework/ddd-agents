<?php

declare(strict_types=1);

/**
 * The advisor (`consultAdvisor`, skill Agent.Advisor): a stronger model the agent asks once, without tools, with a
 * brief and the pictures it names; the answer comes back whole as the tool's result.
 *
 * `modelName`: the advisor's model (a catalog name); empty = the model of the STRONG tier of `AI.delegation.modelTiers`.
 *   Neither set: the tool refuses ("no advisor model").
 * `maxPictures`: pictures per consultation (pages, a contact sheet counts as one).
 * `maxConsultationsPerTurn`: consultations per turn (a supervisor's correction and a model switch's continuation start no new count); the next is refused with the count.
 * `maxBriefCharacters`: the longest brief.
 */
return [
    'modelName' => '',
    'maxPictures' => 8,
    'maxConsultationsPerTurn' => 3,
    'maxBriefCharacters' => 12000,
];
