<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The mandates of an admin list ({@see AgentMandateListItem}), newest first.
 *
 * @property AgentMandateListItem[] $elements
 * @method AgentMandateListItem[] getElements()
 * @method AgentMandateListItem|null first()
 * @method AgentMandateListItem|null getByUniqueKey(string $uniqueKey)
 */
class AgentMandateListItems extends ObjectSet
{
    /**
     * The ids of the listed mandates.
     *
     * @return int[]
     */
    public function getMandateIds(): array
    {
        $mandateIds = [];
        foreach ($this->getElements() as $agentMandateListItem) {
            if (isset($agentMandateListItem->mandate->id)) {
                $mandateIds[] = (int)$agentMandateListItem->mandate->id;
            }
        }
        return $mandateIds;
    }

    /**
     * The accounts the listed mandates belong to and the accounts that granted them.
     *
     * @return int[]
     */
    public function getAccountIdsToName(): array
    {
        $accountIds = [];
        foreach ($this->getElements() as $agentMandateListItem) {
            foreach ([$agentMandateListItem->mandate->accountId ?? null, $agentMandateListItem->mandate->grantedByAccountId ?? null] as $accountId) {
                if ($accountId !== null) {
                    $accountIds[(int)$accountId] = (int)$accountId;
                }
            }
        }
        return array_values($accountIds);
    }

    /**
     * The item of a mandate id; null when it is not listed.
     *
     * @param int $mandateId
     * @return AgentMandateListItem|null
     */
    public function findItemOfMandateId(int $mandateId): ?AgentMandateListItem
    {
        return $this->getByUniqueKey(AgentMandateListItem::uniqueKeyStatic((string)$mandateId));
    }
}
