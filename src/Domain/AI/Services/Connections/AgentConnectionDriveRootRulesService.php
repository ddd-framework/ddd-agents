<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Infrastructure\Services\DDDService;

/**
 * Drive roots that are a RULE, not one item (`AgentConnectionDriveRoot::rootKind`, `itemId` null): ALL_SHARED_DRIVES
 * = every shared drive the connection's account sees now (new ones automatically), WHOLE_ACCOUNT = My Drive plus all
 * of them (only for a connection visible to its owner alone: {@see AgentConnectionDriveReleasesService::addRuleRoot()}
 * and {@see AgentConnectionsService::releaseToAgentSpace()} enforce it), MY_DRIVE = the account's
 * own drive alone, as one root: every folder in it, new ones included (only for a connection visible to its owner
 * alone unless the host allows a share, {@see AgentConnectionsService::mayShareWholeMyDriveRoot()}). A rule is resolved to the
 * concrete items through the provider (`drives.list`, `files.get('root')`), remembered per connection for
 * {@see RESOLUTION_TTL_SECONDS}. A provider failure resolves a rule to nothing (fail closed) and is logged.
 */
class AgentConnectionDriveRootRulesService
{
    public const string RULE_ALL_SHARED_DRIVES = 'ALL_SHARED_DRIVES';

    public const string RULE_WHOLE_ACCOUNT = 'WHOLE_ACCOUNT';

    public const string RULE_MY_DRIVE = 'MY_DRIVE';

    public const array RULES = [self::RULE_ALL_SHARED_DRIVES, self::RULE_WHOLE_ACCOUNT, self::RULE_MY_DRIVE];

    /** @var string[] the rules that stand for the account's own drive (My Drive) */
    public const array RULES_WITH_MY_DRIVE = [self::RULE_WHOLE_ACCOUNT, self::RULE_MY_DRIVE];

    /** @var string[] the rules that stand for the shared drives */
    public const array RULES_WITH_SHARED_DRIVES = [self::RULE_ALL_SHARED_DRIVES, self::RULE_WHOLE_ACCOUNT];

    public const int RESOLUTION_TTL_SECONDS = 300;

    /** @var int `drives.list` is read to at most this many shared drives (10 pages of 100) */
    public const int MAXIMUM_SHARED_DRIVES = 1000;

    public const int SHARED_DRIVES_PAGE_SIZE = 100;

    /** @var string the name of the My Drive space when the provider answers none */
    public const string MY_DRIVE_NAME = 'My Drive';

    /** @var string[] the ids a provider takes for the top folder of the account's own drive besides its real id */
    public const array MY_DRIVE_ALIASES = ['root', 'my-drive'];

    /** @var array<string, array{resolvedAt: int, items: AgentConnectionDriveItems}> per connection id and rule */
    protected array $resolutionsByKey = [];

    /** @var array<string, array{resolvedAt: int, itemId: string}> the real id of My Drive's top folder per connection id */
    protected array $myDriveItemIdsByConnectionKey = [];

    public static function isRuleRoot(AgentConnectionDriveRoot $agentConnectionDriveRoot): bool
    {
        return in_array((string)$agentConnectionDriveRoot->rootKind, static::RULES, true)
            && ($agentConnectionDriveRoot->itemId === null || $agentConnectionDriveRoot->itemId === '');
    }

    /**
     * The items the rules stand for now (shared drives; for WHOLE_ACCOUNT also My Drive, for MY_DRIVE My Drive alone),
     * each once.
     *
     * @param string[] $ruleValues
     */
    public function resolveRuleItems(AgentConnection $agentConnection, array $ruleValues): AgentConnectionDriveItems
    {
        $resolvedItems = AgentConnectionDriveItems::newInstance();
        $seenItemIds = [];
        foreach (array_unique($ruleValues) as $ruleValue) {
            if (!in_array($ruleValue, static::RULES, true)) {
                continue;
            }
            foreach ($this->resolveRule($agentConnection, $ruleValue)->getElements() as $driveItem) {
                if (isset($seenItemIds[$driveItem->itemId])) {
                    continue;
                }
                $seenItemIds[$driveItem->itemId] = true;
                $resolvedItems->add($driveItem);
            }
        }
        return $resolvedItems;
    }

    /**
     * @param string[] $ruleValues
     * @return string[]
     */
    public function resolveRuleItemIds(AgentConnection $agentConnection, array $ruleValues): array
    {
        return array_map(static fn(AgentConnectionDriveItem $driveItem): string => $driveItem->itemId, array_values($this->resolveRuleItems($agentConnection, $ruleValues)->getElements()));
    }

    /**
     * Whether one of the rules has no resolution in this process yet (a new worker) or one older than its time to
     * live: the spaces of the connection should be synced before they are listed or used.
     *
     * @param string[] $ruleValues
     */
    public function isResolutionStale(AgentConnection $agentConnection, array $ruleValues): bool
    {
        foreach (array_unique($ruleValues) as $ruleValue) {
            if (!in_array($ruleValue, static::RULES, true)) {
                continue;
            }
            $resolution = $this->resolutionsByKey[$this->keyOf($agentConnection, $ruleValue)] ?? null;
            if ($resolution === null || time() - $resolution['resolvedAt'] >= static::RESOLUTION_TTL_SECONDS) {
                return true;
            }
        }
        return false;
    }

    /**
     * The real id of the top folder of the connection's own drive (My Drive): the alias `root` read at the provider,
     * remembered per connection for {@see RESOLUTION_TTL_SECONDS}. Null for a connection without a drive adapter. A
     * provider failure is not remembered and throws: a caller that guards a share fails closed on it.
     *
     * @throws AgentConnectionRefusedException the provider did not answer
     */
    public function findMyDriveItemIdOfConnection(AgentConnection $agentConnection): ?string
    {
        $key = (string)($agentConnection->id ?? 0);
        $remembered = $this->myDriveItemIdsByConnectionKey[$key] ?? null;
        if ($remembered !== null && time() - $remembered['resolvedAt'] < static::RESOLUTION_TTL_SECONDS) {
            return $remembered['itemId'];
        }
        $driveAdapter = $this->findDriveAdapter($agentConnection);
        if ($driveAdapter === null) {
            return null;
        }
        $myDriveItemId = $this->findMyDriveItem($driveAdapter)->itemId;
        if ($myDriveItemId === '') {
            throw new AgentConnectionRefusedException('The drive provider answered no id for the top folder of the own drive.');
        }
        $this->myDriveItemIdsByConnectionKey[$key] = ['resolvedAt' => time(), 'itemId' => $myDriveItemId];
        return $myDriveItemId;
    }

    /**
     * Whether `$itemId` is the top folder of the connection's own drive: one of {@see MY_DRIVE_ALIASES}, or the real id
     * the provider answers for it ({@see findMyDriveItemIdOfConnection()}). That folder is the whole My Drive and enters
     * only as the rule root MY_DRIVE, never as a folder.
     *
     * @throws AgentConnectionRefusedException the provider did not answer (the item could not be checked)
     */
    public function isMyDriveTopFolderOfConnection(AgentConnection $agentConnection, string $itemId): bool
    {
        if (in_array($itemId, static::MY_DRIVE_ALIASES, true)) {
            return true;
        }
        if ($itemId === '') {
            return false;
        }
        return $this->findMyDriveItemIdOfConnection($agentConnection) === $itemId;
    }

    /** Forgets the resolutions of one connection, or of every connection */
    public function forgetResolutions(?AgentConnection $agentConnection = null): void
    {
        if ($agentConnection === null) {
            $this->resolutionsByKey = [];
            $this->myDriveItemIdsByConnectionKey = [];
            return;
        }
        unset($this->myDriveItemIdsByConnectionKey[(string)($agentConnection->id ?? 0)]);
        foreach (static::RULES as $ruleValue) {
            unset($this->resolutionsByKey[$this->keyOf($agentConnection, $ruleValue)]);
        }
    }

    protected function resolveRule(AgentConnection $agentConnection, string $ruleValue): AgentConnectionDriveItems
    {
        $key = $this->keyOf($agentConnection, $ruleValue);
        $resolution = $this->resolutionsByKey[$key] ?? null;
        if ($resolution !== null && time() - $resolution['resolvedAt'] < static::RESOLUTION_TTL_SECONDS) {
            return $resolution['items'];
        }
        $resolvedItems = AgentConnectionDriveItems::newInstance();
        $driveAdapter = $this->findDriveAdapter($agentConnection);
        if ($driveAdapter !== null) {
            try {
                if (in_array($ruleValue, static::RULES_WITH_MY_DRIVE, true)) {
                    $myDrive = $this->findMyDriveItem($driveAdapter);
                    $resolvedItems->add($myDrive);
                }
                if (in_array($ruleValue, static::RULES_WITH_SHARED_DRIVES, true)) {
                    foreach ($this->listAllSharedDrives($driveAdapter)->getElements() as $sharedDrive) {
                        $resolvedItems->add($sharedDrive);
                    }
                }
            } catch (AgentConnectionRefusedException $refused) {
                // fail closed: the rule stands for nothing until the provider answers again
                DDDService::instance()->getLogger()->warning('[AgentConnectionDriveRootRules] rule not resolved', [
                    'agentConnectionId' => $agentConnection->id ?? null,
                    'rule' => $ruleValue,
                    'reason' => mb_substr($refused->getMessage(), 0, 500),
                ]);
                $resolvedItems = AgentConnectionDriveItems::newInstance();
            }
        }
        $this->resolutionsByKey[$key] = ['resolvedAt' => time(), 'items' => $resolvedItems];
        return $resolvedItems;
    }

    /**
     * The top folder of the account's own drive: the provider's alias `root` read as the item it stands for (its own id,
     * which the items directly in My Drive name as their parent), named {@see MY_DRIVE_NAME} when the provider answers
     * no name
     *
     * @throws AgentConnectionRefusedException
     */
    protected function findMyDriveItem(DriveAgentConnectionAdapter $driveAdapter): AgentConnectionDriveItem
    {
        $myDrive = $driveAdapter->getDriveItem('root');
        if ($myDrive->name === '') {
            $myDrive->name = static::MY_DRIVE_NAME;
        }
        return $myDrive;
    }

    protected function listAllSharedDrives(DriveAgentConnectionAdapter $driveAdapter): AgentConnectionDriveItems
    {
        $sharedDrives = AgentConnectionDriveItems::newInstance();
        $pageToken = null;
        do {
            $page = $driveAdapter->listSharedDrives($pageToken, static::SHARED_DRIVES_PAGE_SIZE);
            foreach ($page->getElements() as $sharedDrive) {
                $sharedDrives->add($sharedDrive);
            }
            $pageToken = $page->nextPageToken;
        } while ($pageToken !== null && $sharedDrives->count() < static::MAXIMUM_SHARED_DRIVES);
        return $sharedDrives;
    }

    protected function findDriveAdapter(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $adapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        return $adapter instanceof DriveAgentConnectionAdapter ? $adapter : null;
    }

    protected function keyOf(AgentConnection $agentConnection, string $ruleValue): string
    {
        return ($agentConnection->id ?? 0) . ':' . $ruleValue;
    }
}
