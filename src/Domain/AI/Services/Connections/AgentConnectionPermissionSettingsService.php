<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequests;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundary;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionChangeLine;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionChangePreview;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposePreset;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;

/**
 * The write side of the permissions management (since the permissions release): what an account is for (with the preview of a purpose
 * change: a raise is offered line by line, a lowering applies), the reset to the preset, the level of one capability
 * in one place (with the approvals that lapse and the schedules that stop), who approves, the switch "on your
 * explicit request", what the agent may read in a place, and the revert of a history entry. Every change writes its history entries (through
 * {@see AgentConnectionsService} for levels, releases and main marks; here for purpose, preset, approver, switch).
 * Nothing widens silently: a purpose change never raises a level or opens a place unless its line was ticked.
 */
class AgentConnectionPermissionSettingsService
{
    /** @var string The value of a place level that follows the connection */
    public const string PLACE_LEVEL_FOLLOWS = AgentConnectionPermissionChangesService::VALUE_FOLLOWS_CONNECTION;

    /** @var string The value of a read boundary without values: the agent reads everything the level allows */
    public const string READ_BOUNDARY_ALL = 'ALL';

    /**
     * What a change of the purpose (or a reset to the preset: `$toPurpose` = the current one) does, line by line:
     * levels to the preset's (capped by the application and the provider's consent), the places of the preset, the
     * approver rule, the switch, the main marks a personal account loses
     */
    public function previewPurposeChange(AgentConnection $agentConnection, string $toPurpose, int $accountId): AgentConnectionPermissionChangePreview
    {
        $this->requirePurpose($toPurpose);
        $agentConnectionsService = $this->getAgentConnectionsService();
        $purposePreset = AgentConnectionsConfiguration::current()->getPurposePreset($toPurpose);
        $changePreview = AgentConnectionPermissionChangePreview::newInstance();
        $changePreview->agentConnectionId = (int)$agentConnection->id;
        $changePreview->fromPurpose = $agentConnectionsService->findPurposeOfConnection($agentConnection);
        $changePreview->toPurpose = $toPurpose;
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $capability = (string)$agentConnectionPermission->capability;
            $targetLevel = AgentConnectionPermission::lowerLevel(
                AgentConnectionPermission::lowerLevel($purposePreset->getLevelOf($capability), $agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability)),
                $agentConnectionsService->findHighestGrantedLevel($agentConnection, $capability)
            );
            if ($targetLevel === AgentConnectionPermission::LEVEL_OFF) {
                $targetLevel = AgentConnectionPermission::LEVEL_READ;
            }
            $currentLevel = (string)$agentConnectionPermission->level;
            if ($targetLevel !== $currentLevel) {
                $isRaise = AgentConnectionPermission::rankOfLevel($targetLevel) > AgentConnectionPermission::rankOfLevel($currentLevel);
                $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_LEVEL, $capability, null, null, $currentLevel, $targetLevel, $isRaise);
                $changePreview->lines->add($changeLine);
            }
        }
        $this->addPlaceLines($agentConnection, $purposePreset, $accountId, $changePreview);
        $currentApproverRule = $agentConnectionsService->findApproverRuleOfConnection($agentConnection);
        if ($currentApproverRule !== $purposePreset->approverRule) {
            // ASKER lets the person who asked confirm: that widens who may say yes
            $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_APPROVER, null, null, null, $currentApproverRule, $purposePreset->approverRule,
                $purposePreset->approverRule === AgentConnection::APPROVER_ASKER);
            $changePreview->lines->add($changeLine);
        }
        if (!$agentConnection->isAgentOwned()) {
            $currentSwitch = $agentConnectionsService->isOwnerRequestAllowed($agentConnection);
            $targetSwitch = $purposePreset->ownerRequestAllowed;
            if ($currentSwitch !== $targetSwitch) {
                $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_OWNER_REQUEST, null, null, null, $currentSwitch ? 'ON' : 'OFF', $targetSwitch ? 'ON' : 'OFF', $targetSwitch);
                $changePreview->lines->add($changeLine);
            }
        }
        if ($toPurpose === AgentConnection::PURPOSE_PERSONAL) {
            // a space covered by the release to every space of an account carries its main mark on the projection
            foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
                foreach (($agentConnectionRelease->capabilityCeilings ?? null)?->getMainCapabilities() ?? [] as $mainCapability) {
                    $changePreview->lostMainCapabilities[] = $mainCapability;
                    $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_MAIN, $mainCapability, (int)$agentConnectionRelease->agentSpaceId,
                        $agentConnectionsService->describeAgentSpace((int)$agentConnectionRelease->agentSpaceId), 'YES', 'NO', false);
                    $changePreview->lines->add($changeLine);
                }
            }
        }
        $this->addPersonalCapLiftedLines($agentConnection, $changePreview);
        $changePreview->canKeepReleases = $toPurpose === AgentConnection::PURPOSE_PERSONAL && $this->hasWholeReleases($agentConnection);
        $this->addLapsingApprovalsAndStoppingSchedules($agentConnection, $changePreview);
        return $changePreview;
    }

    /**
     * Sets what the account is for and takes the preset's lines: every lowering, and of the raises only those named in
     * `$acceptedLineKeys`. `$keepReleases`: a narrower purpose keeps its releases (every step there then needs the
     * owner's yes, capped at "… with approval"). The purpose counts as confirmed by `$accountId`. `$revertsChangeId`:
     * the history entry a revert takes back (the new entry names it and is written as a revert).
     *
     * @param string[] $acceptedLineKeys
     */
    public function setPurpose(AgentConnection $agentConnection, string $toPurpose, int $accountId, array $acceptedLineKeys, bool $keepReleases, ?int $revertsChangeId = null): AgentConnectionPermissionChangePreview
    {
        $this->requireSchema();
        $changePreview = $this->previewPurposeChange($agentConnection, $toPurpose, $accountId);
        $agentConnectionsService = $this->getAgentConnectionsService();
        $fromPurpose = $agentConnectionsService->findPurposeOfConnection($agentConnection);
        $recordedTrigger = $revertsChangeId !== null ? AgentConnectionPermissionChange::TRIGGER_REVERT : AgentConnectionPermissionChange::TRIGGER_SETTINGS;
        $previousTrigger = $agentConnectionsService->usePermissionChangeTrigger(AgentConnectionPermissionChange::TRIGGER_PURPOSE_CHANGE);
        try {
            $agentConnection->purpose = $toPurpose;
            $agentConnection->purposeConfirmedAt = new DateTime();
            $agentConnection->purposeConfirmedByAccountId = $accountId;
            $agentConnection->presetPurpose = $toPurpose;
            $agentConnectionsService->persistPropertiesIgnoringRights($agentConnection, 'purpose', 'purposeConfirmedAt', 'purposeConfirmedByAccountId', 'presetPurpose');
            if ($fromPurpose !== $toPurpose) {
                $this->getPermissionChangesService()->recordChange($agentConnection, AgentConnectionPermissionChange::KIND_PURPOSE, null, null, $fromPurpose, $toPurpose,
                    $recordedTrigger, $accountId, null, true, $revertsChangeId);
            } else {
                $this->getPermissionChangesService()->recordChange($agentConnection, AgentConnectionPermissionChange::KIND_PRESET, null, null, $fromPurpose, $toPurpose,
                    $recordedTrigger, $accountId, null, true, $revertsChangeId);
            }
            $this->applyLines($agentConnection, $changePreview, $accountId, $acceptedLineKeys, $keepReleases);
        } finally {
            $agentConnectionsService->usePermissionChangeTrigger($previousTrigger);
        }
        return $changePreview;
    }

    /**
     * Confirms what an account is for without touching anything else: the purpose, when and by whom; no level, place,
     * approver, switch or main mark changes (an account connected before purposes existed keeps its values). One
     * PURPOSE history entry from "not chosen" (so a revert of it is refused: it would apply the preset). Refused: an account whose purpose is confirmed already (a real change is
     * {@see setPurpose()} with its preview), PERSONAL for an account without an owner.
     *
     * @throws AgentConnectionRefusedException
     */
    public function confirmPurpose(AgentConnection $agentConnection, string $purpose, int $accountId): void
    {
        $this->requirePurposeConfirmable($agentConnection, $purpose);
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnection->purpose = $purpose;
        $agentConnection->purposeConfirmedAt = new DateTime();
        $agentConnection->purposeConfirmedByAccountId = $accountId;
        $agentConnectionsService->persistPropertiesIgnoringRights($agentConnection, 'purpose', 'purposeConfirmedAt', 'purposeConfirmedByAccountId');
        $this->getPermissionChangesService()->recordChange($agentConnection, AgentConnectionPermissionChange::KIND_PURPOSE, null, null, null, $purpose,
            AgentConnectionPermissionChange::TRIGGER_SETTINGS, $accountId, 'confirmed, no level changed', true);
    }

    /**
     * The checks of {@see confirmPurpose()} without writing (a caller confirming several accounts checks all first)
     *
     * @throws AgentConnectionRefusedException
     */
    public function requirePurposeConfirmable(AgentConnection $agentConnection, string $purpose): void
    {
        $this->requireSchema();
        $this->requirePurpose($purpose);
        if (($agentConnection->purposeConfirmedAt ?? null) !== null) {
            throw new AgentConnectionRefusedException(sprintf('What "%s" is for is confirmed already: change it on the account page, which shows what the change does.', $agentConnection->getLabel()));
        }
        if ($purpose === AgentConnection::PURPOSE_PERSONAL && ($agentConnection->isAgentOwned() || $agentConnection->accountId === null)) {
            throw new AgentConnectionRefusedException(sprintf('"%s" has no owner: it can be the agent\'s or a team\'s account, not a personal one.', $agentConnection->getLabel()));
        }
    }

    /** The lines of `$changePreview` that apply: every lowering, the raises named in `$acceptedLineKeys` */
    protected function applyLines(AgentConnection $agentConnection, AgentConnectionPermissionChangePreview $changePreview, int $accountId, array $acceptedLineKeys, bool $keepReleases): void
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        foreach ($changePreview->lines->getElements() as $changeLine) {
            if ($changeLine->isRaise && !in_array($changeLine->lineKey, $acceptedLineKeys, true)) {
                continue;
            }
            switch ($changeLine->field) {
                case AgentConnectionPermissionChangeLine::FIELD_LEVEL:
                    $agentConnectionsService->setLevel($agentConnection, (string)$changeLine->capability, (string)$changeLine->toValue, $accountId);
                    break;
                case AgentConnectionPermissionChangeLine::FIELD_PLACE:
                    if ($changeLine->toValue === AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED) {
                        if (!$keepReleases) {
                            // a space reached through the release to every space of an account: that release ends (the
                            // preset ends every place, so it ends in all of them)
                            if ($this->getProfilesService()->findWholeReleaseToSpace($agentConnection, (int)$changeLine->agentSpaceId)?->isProjection() ?? false) {
                                $agentConnectionsService->revokeAccountSpacesRelease($agentConnection, $accountId);
                            }
                            $agentConnectionsService->revokeReleases($agentConnection, $accountId, (int)$changeLine->agentSpaceId, true);
                        }
                    } else {
                        $this->releaseFollowingConnection($agentConnection, (int)$changeLine->agentSpaceId, $accountId);
                    }
                    break;
                case AgentConnectionPermissionChangeLine::FIELD_APPROVER:
                    $this->setApproverRule($agentConnection, (string)$changeLine->toValue, $accountId);
                    break;
                case AgentConnectionPermissionChangeLine::FIELD_OWNER_REQUEST:
                    $this->setOwnerRequestAllowed($agentConnection, $changeLine->toValue === 'ON', $accountId);
                    break;
                case AgentConnectionPermissionChangeLine::FIELD_MAIN:
                    if ($keepReleases) {
                        $agentConnectionsService->setMainConnectionOfAgentSpace($agentConnection, (int)$changeLine->agentSpaceId, (string)$changeLine->capability, false, $accountId);
                    }
                    break;
            }
        }
    }

    /**
     * Sets the level of one capability in one place. The place "owner" sets the connection's own level. A space:
     * `$level` OFF takes the capability out of the release (no capability left: the release ends), FOLLOWS_CONNECTION
     * lets it follow the connection, any other level caps it. A personal account never gets more than "… with
     * approval" in a space; the release is created when the space had none.
     */
    public function setPlaceLevel(AgentConnection $agentConnection, ?int $agentSpaceId, string $capability, string $level, int $accountId): void
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        if ($agentSpaceId === null) {
            $agentConnectionsService->setLevel($agentConnection, $capability, $level, $accountId);
            return;
        }
        if (!in_array($capability, AgentConnectionPermission::CAPABILITIES, true)) {
            throw new AgentConnectionRefusedException('Unknown capability.');
        }
        if ($level !== self::PLACE_LEVEL_FOLLOWS && !in_array($level, AgentConnectionPermission::LEVELS, true)) {
            throw new AgentConnectionRefusedException('Unknown level.');
        }
        if ($level !== self::PLACE_LEVEL_FOLLOWS && $level !== AgentConnectionPermission::LEVEL_OFF && $agentConnectionsService->findPurposeOfConnection($agentConnection) === AgentConnection::PURPOSE_PERSONAL
            && AgentConnectionPermission::rankOfLevel($level) > AgentConnectionPermission::rankOfLevel(AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE)) {
            throw new AgentConnectionRefusedException('A personal account acts in a space at most with approval; mark the account "for the agent" to let it act alone there.');
        }
        $levelsByCapability = [];
        $wholeRelease = $this->getProfilesService()->findWholeReleaseToSpace($agentConnection, $agentSpaceId);
        foreach (($wholeRelease?->capabilityCeilings ?? null)?->getElements() ?? [] as $capabilityCeiling) {
            if ($capabilityCeiling->level !== AgentConnectionPermission::LEVEL_OFF) {
                $levelsByCapability[(string)$capabilityCeiling->capability] = (string)$capabilityCeiling->level;
            }
        }
        if ($level === AgentConnectionPermission::LEVEL_OFF) {
            unset($levelsByCapability[$capability]);
        } else {
            $levelsByCapability[$capability] = $level === self::PLACE_LEVEL_FOLLOWS ? AgentConnectionRelease::CEILING_AS_CONNECTION : $level;
        }
        if ($levelsByCapability === []) {
            if ($wholeRelease !== null && $wholeRelease->isProjection()) {
                throw new AgentConnectionRefusedException('The connection reaches that space through its release to every space: keep at least one capability there, or take back that release.');
            }
            if ($wholeRelease !== null) {
                $agentConnectionsService->revokeReleases($agentConnection, $accountId, $agentSpaceId, true);
            }
            return;
        }
        $agentConnectionsService->releaseToAgentSpace($agentConnection, $agentSpaceId, AgentConnectionCapabilityCeilings::fromLevelsByCapability($levelsByCapability), $accountId, $wholeRelease?->scopeBoundaries ?? null);
    }

    /** What a change of one place level does before the click: the approvals that lapse, the schedules that stop, the lost main mark */
    public function previewPlaceLevel(AgentConnection $agentConnection, ?int $agentSpaceId, string $capability, string $level): AgentConnectionPermissionChangePreview
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $changePreview = AgentConnectionPermissionChangePreview::newInstance();
        $changePreview->agentConnectionId = (int)$agentConnection->id;
        $changePreview->fromPurpose = $agentConnectionsService->findPurposeOfConnection($agentConnection);
        $changePreview->toPurpose = $changePreview->fromPurpose;
        if ($agentSpaceId === null) {
            $currentLevel = $agentConnectionsService->findOwnLevelOfCapability($agentConnection, $capability);
        } else {
            $wholeRelease = $this->getProfilesService()->findWholeReleaseToSpace($agentConnection, $agentSpaceId);
            $currentLevel = AgentConnectionPermissionChangesService::describeCeilingValue($wholeRelease?->getCeilingOfCapability($capability) ?? AgentConnectionPermission::LEVEL_OFF);
            if ($level === AgentConnectionPermission::LEVEL_OFF && ($wholeRelease?->isMainForCapability($capability) ?? false)) {
                $changePreview->lostMainCapabilities[] = $capability;
            }
        }
        $targetRank = $level === self::PLACE_LEVEL_FOLLOWS ? AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::LEVEL_SEND_BY_RULE) : AgentConnectionPermission::rankOfLevel($level);
        $currentRank = $currentLevel === self::PLACE_LEVEL_FOLLOWS ? AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::LEVEL_SEND_BY_RULE) : AgentConnectionPermission::rankOfLevel($currentLevel);
        $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_LEVEL, $capability, $agentSpaceId,
            $agentSpaceId !== null ? $agentConnectionsService->describeAgentSpace($agentSpaceId) : null, $currentLevel, $level, $targetRank > $currentRank);
        $changePreview->lines->add($changeLine);
        if ($targetRank < $currentRank) {
            $this->addLapsingApprovalsAndStoppingSchedules($agentConnection, $changePreview, $capability);
        }
        return $changePreview;
    }

    /**
     * Narrows what the agent may read of `$capability` in one place ("narrow the reading"): the values of the
     * capability's boundary kind ({@see AgentConnectionReadBoundary::KIND_BY_CAPABILITY}); an empty list = all. The
     * place "only me" (`$agentSpaceId` null) sets the connection's own boundary (its folders are the drive roots:
     * refused here), a space the boundary of the connection's release to it (refused without one). Every other kind
     * and every line the package writes itself stays. A change writes a READ_BOUNDARY entry that can be reverted.
     *
     * @param string[] $values
     * @throws AgentConnectionRefusedException a capability without a boundary, too many values, the own folders, no release
     */
    public function setReadBoundary(AgentConnection $agentConnection, ?int $agentSpaceId, string $capability, array $values, int $accountId, ?int $revertsChangeId = null): void
    {
        $kind = AgentConnectionReadBoundary::kindOfCapability($capability);
        if ($kind === null) {
            throw new AgentConnectionRefusedException("$capability has no read boundary.");
        }
        $cleanValues = [];
        foreach ($values as $value) {
            $cleanValue = mb_substr(trim((string)$value), 0, 500);
            if ($cleanValue !== '' && !in_array($cleanValue, $cleanValues, true)) {
                $cleanValues[] = $cleanValue;
            }
        }
        if (count($cleanValues) > AgentConnectionReadBoundary::MAXIMUM_VALUES) {
            throw new AgentConnectionRefusedException('values: at most ' . AgentConnectionReadBoundary::MAXIMUM_VALUES . ' per place.');
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        if ($agentSpaceId === null) {
            if ($kind === AgentConnectionScopeBoundary::KIND_FOLDER) {
                throw new AgentConnectionRefusedException('The folders of the connection itself are its drive roots: change them with the drives.');
            }
            $storedBoundaries = ($agentConnection->scopeBoundaries ?? null) ?? new AgentConnectionScopeBoundaries();
            $fromValues = $storedBoundaries->getValuesOfKind($kind);
            if (static::isSameValueList($fromValues, $cleanValues)) {
                return;
            }
            $agentConnection->scopeBoundaries = static::replaceValuesOfKind($storedBoundaries, $kind, $cleanValues);
            $agentConnectionsService->persistPropertiesIgnoringRights($agentConnection, 'scopeBoundaries');
        } else {
            $wholeRelease = $this->getProfilesService()->findWholeReleaseToSpace($agentConnection, $agentSpaceId);
            if ($wholeRelease === null) {
                throw new AgentConnectionRefusedException('The connection is not released to that space: release it first, then narrow what is read there.');
            }
            if ($kind === AgentConnectionScopeBoundary::KIND_FOLDER) {
                $agentConnectionsService->requireNoWholeMyDriveAmongFolderItemIds($agentConnection, $cleanValues);
            }
            $storedBoundaries = ($wholeRelease->scopeBoundaries ?? null) ?? new AgentConnectionScopeBoundaries();
            $fromValues = $storedBoundaries->getValuesOfKind($kind);
            if (static::isSameValueList($fromValues, $cleanValues)) {
                return;
            }
            if ($wholeRelease->isProjection()) {
                // a space reached through the release to every space gets a release of its own with the same levels
                // and the narrowed reading (it then defines that space)
                $agentConnectionsService->releaseToAgentSpace($agentConnection, $agentSpaceId, $wholeRelease->capabilityCeilings ?? null, $accountId,
                    static::replaceValuesOfKind($storedBoundaries, $kind, $cleanValues));
            } else {
                $wholeRelease->scopeBoundaries = static::replaceValuesOfKind($storedBoundaries, $kind, $cleanValues);
                $agentConnectionsService->persistReleaseScopeBoundaries($agentConnection, $wholeRelease);
            }
        }
        $this->getPermissionChangesService()->recordChange(
            $agentConnection,
            AgentConnectionPermissionChange::KIND_READ_BOUNDARY,
            $capability,
            $agentSpaceId,
            static::describeBoundaryValues($fromValues),
            static::describeBoundaryValues($cleanValues),
            $revertsChangeId !== null ? AgentConnectionPermissionChange::TRIGGER_REVERT : $agentConnectionsService->getPermissionChangeTrigger(),
            $accountId,
            static::encodeBoundaryChange($kind, $fromValues, $cleanValues),
            true,
            $revertsChangeId
        );
    }

    /** The values of a READ_BOUNDARY entry as the history shows them: ALL, the values, or their count when they do not fit */
    public static function describeBoundaryValues(array $values): string
    {
        if ($values === []) {
            return self::READ_BOUNDARY_ALL;
        }
        $joinedValues = implode(', ', $values);
        return mb_strlen($joinedValues) <= 64 ? $joinedValues : count($values) . ' values';
    }

    /** The note of a READ_BOUNDARY entry: the kind and the values before and after (the revert reads them) */
    public static function encodeBoundaryChange(string $kind, array $fromValues, array $toValues): string
    {
        return (string)json_encode(['kind' => $kind, 'from' => array_values($fromValues), 'to' => array_values($toValues)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The values before a READ_BOUNDARY entry, from its note; null when the note does not hold them (cut at its length)
     *
     * @return string[]|null
     */
    public static function decodeBoundaryFromValues(?string $note): ?array
    {
        if ($note === null || $note === '') {
            return null;
        }
        $decodedNote = json_decode($note, true);
        if (!is_array($decodedNote) || !is_array($decodedNote['from'] ?? null)) {
            return null;
        }
        return array_values(array_map('strval', $decodedNote['from']));
    }

    /** @param string[] $values */
    protected static function replaceValuesOfKind(AgentConnectionScopeBoundaries $storedBoundaries, string $kind, array $values): AgentConnectionScopeBoundaries
    {
        $changedBoundaries = new AgentConnectionScopeBoundaries();
        foreach ($storedBoundaries->getElements() as $scopeBoundary) {
            if ($scopeBoundary->kind !== $kind) {
                $changedBoundaries->add($scopeBoundary);
            }
        }
        foreach ($values as $value) {
            $addedBoundary = AgentConnectionScopeBoundary::of($kind, $value);
            $changedBoundaries->add($addedBoundary);
        }
        return $changedBoundaries;
    }

    protected static function isSameValueList(array $firstValues, array $secondValues): bool
    {
        sort($firstValues);
        sort($secondValues);
        return $firstValues === $secondValues;
    }

    /** Who approves a step another person asked for: OWNER or ASKER (a system connection has no owner: ASKER only) */
    public function setApproverRule(AgentConnection $agentConnection, string $approverRule, int $accountId): void
    {
        $this->requireSchema();
        if (!in_array($approverRule, AgentConnection::APPROVER_RULES, true)) {
            throw new AgentConnectionRefusedException('Unknown approver rule.');
        }
        if ($approverRule === AgentConnection::APPROVER_OWNER && ($agentConnection->isAgentOwned() || $agentConnection->accountId === null)) {
            throw new AgentConnectionRefusedException('A system connection has no owning account; the person who asked approves.');
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $fromRule = $agentConnectionsService->findApproverRuleOfConnection($agentConnection);
        $agentConnection->approverRule = $approverRule;
        $agentConnectionsService->persistPropertiesIgnoringRights($agentConnection, 'approverRule');
        if ($fromRule !== $approverRule) {
            $this->getPermissionChangesService()->recordChange($agentConnection, AgentConnectionPermissionChange::KIND_APPROVER, null, null, $fromRule, $approverRule,
                $agentConnectionsService->getPermissionChangeTrigger(), $accountId);
        }
    }

    /** The switch "on your explicit request": a personal connection only */
    public function setOwnerRequestAllowed(AgentConnection $agentConnection, bool $isAllowed, int $accountId): void
    {
        $this->requireSchema();
        $agentConnectionsService = $this->getAgentConnectionsService();
        if ($agentConnection->isAgentOwned() || $agentConnection->accountId === null) {
            throw new AgentConnectionRefusedException('Only a personal account has the path "on your explicit request".');
        }
        $wasAllowed = $agentConnectionsService->isOwnerRequestAllowed($agentConnection);
        $agentConnection->ownerRequestAllowed = $isAllowed;
        $agentConnectionsService->persistPropertiesIgnoringRights($agentConnection, 'ownerRequestAllowed');
        if ($wasAllowed !== $isAllowed) {
            $this->getPermissionChangesService()->recordChange($agentConnection, AgentConnectionPermissionChange::KIND_OWNER_REQUEST_SWITCH, null, null, $wasAllowed ? 'ON' : 'OFF', $isAllowed ? 'ON' : 'OFF',
                $agentConnectionsService->getPermissionChangeTrigger(), $accountId);
        }
    }

    /**
     * Takes back one history entry: the level, release, main mark, approver rule or switch goes back to its value
     * before; the revert is a new entry that names the one it takes back. A refusal, a use on request, a ceiling and
     * an entry already taken back cannot be reverted.
     */
    public function revert(AgentConnectionPermissionChange $permissionChange, AgentConnection $agentConnection, int $accountId): void
    {
        if (!$permissionChange->isRevertible() || $permissionChange->revertedAt !== null) {
            throw new AgentConnectionRefusedException('This entry cannot be taken back.');
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $previousTrigger = $agentConnectionsService->usePermissionChangeTrigger(AgentConnectionPermissionChange::TRIGGER_REVERT);
        try {
            $fromValue = (string)$permissionChange->fromValue;
            switch ($permissionChange->kind) {
                case AgentConnectionPermissionChange::KIND_LEVEL:
                    $agentConnectionsService->setLevel($agentConnection, (string)$permissionChange->capability, $fromValue, $accountId);
                    break;
                case AgentConnectionPermissionChange::KIND_RELEASE:
                    $this->setPlaceLevel($agentConnection, $permissionChange->agentSpaceId, (string)$permissionChange->capability, $fromValue, $accountId);
                    break;
                case AgentConnectionPermissionChange::KIND_MAIN_CONNECTION:
                    $agentConnectionsService->setMainConnectionOfAgentSpace($agentConnection, $permissionChange->agentSpaceId !== null ? (int)$permissionChange->agentSpaceId : null, (string)$permissionChange->capability, $fromValue === 'YES', $accountId);
                    break;
                case AgentConnectionPermissionChange::KIND_APPROVER:
                    $this->setApproverRule($agentConnection, $fromValue, $accountId);
                    break;
                case AgentConnectionPermissionChange::KIND_OWNER_REQUEST_SWITCH:
                    $this->setOwnerRequestAllowed($agentConnection, $fromValue === 'ON', $accountId);
                    break;
                case AgentConnectionPermissionChange::KIND_READ_BOUNDARY:
                    $fromValues = static::decodeBoundaryFromValues($permissionChange->note);
                    if ($fromValues === null) {
                        throw new AgentConnectionRefusedException('This entry cannot be taken back: it does not hold the values before.');
                    }
                    $this->setReadBoundary($agentConnection, $permissionChange->agentSpaceId, (string)$permissionChange->capability, $fromValues, $accountId, (int)$permissionChange->id);
                    break;
                case AgentConnectionPermissionChange::KIND_PURPOSE:
                    // through the purpose flow: every lowering of the preset applies (also a release the purpose does not
                    // keep), no raise (nothing is ticked); a purpose never goes back to "not chosen"
                    if (!in_array($fromValue, AgentConnection::PURPOSES, true)) {
                        throw new AgentConnectionRefusedException('This entry cannot be taken back: a purpose never goes back to "not chosen".');
                    }
                    $this->setPurpose($agentConnection, $fromValue, $accountId, [], false, (int)$permissionChange->id);
                    break;
                default:
                    throw new AgentConnectionRefusedException('This entry cannot be taken back.');
            }
        } finally {
            $agentConnectionsService->usePermissionChangeTrigger($previousTrigger);
        }
        $this->getPermissionChangesService()->markReverted($permissionChange);
    }

    /** The place lines of a preset: no place (every whole release ends), the shareable spaces, the owning space */
    protected function addPlaceLines(AgentConnection $agentConnection, AgentConnectionPurposePreset $purposePreset, int $accountId, AgentConnectionPermissionChangePreview $changePreview): void
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $releasedAgentSpaceIds = [];
        // the spaces the release to every space of an account covers are released places too
        foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if (!$agentConnectionRelease->isDriveRootsOnly() && $agentConnectionRelease->agentSpaceId !== null) {
                $releasedAgentSpaceIds[(int)$agentConnectionRelease->agentSpaceId] = true;
            }
        }
        if ($purposePreset->places === AgentConnectionPurposePreset::PLACES_NONE) {
            foreach (array_keys($releasedAgentSpaceIds) as $agentSpaceId) {
                $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_PLACE, null, $agentSpaceId, $agentConnectionsService->describeAgentSpace($agentSpaceId),
                    'RELEASED', AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED, false);
                $changePreview->lines->add($changeLine);
            }
            return;
        }
        $targetAgentSpaceIds = $purposePreset->places === AgentConnectionPurposePreset::PLACES_OWNING_SPACE && $agentConnection->agentSpaceId !== null
            ? [(int)$agentConnection->agentSpaceId]
            : $agentConnectionsService->findShareableAgentSpaceIdsOfAccount($agentConnection, $accountId);
        foreach ($targetAgentSpaceIds as $agentSpaceId) {
            if (isset($releasedAgentSpaceIds[(int)$agentSpaceId]) || !$agentConnectionsService->mayShareToAgentSpace($agentConnection, $accountId, (int)$agentSpaceId)) {
                continue;
            }
            $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_PLACE, null, (int)$agentSpaceId, $agentConnectionsService->describeAgentSpace((int)$agentSpaceId),
                AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED, $purposePreset->releaseFollowsConnection ? self::PLACE_LEVEL_FOLLOWS : AgentConnectionPermission::LEVEL_READ, true);
            $changePreview->lines->add($changeLine);
        }
    }

    /**
     * A personal account that becomes a team account or one for the agent (also by a revert) leaves the cap of a
     * personal account in a space: in every space it stays released to, a capability whose release stored more than
     * "… with approval" holds that again. One {@see AgentConnectionPermissionChangeLine::FIELD_PERSONAL_CAP_LIFTED} line
     * per such space and capability, with the level it then holds (after the lowerings of the change, before any
     * ticked raise). Since 0.47.0.
     */
    protected function addPersonalCapLiftedLines(AgentConnection $agentConnection, AgentConnectionPermissionChangePreview $changePreview): void
    {
        if ($changePreview->fromPurpose !== AgentConnection::PURPOSE_PERSONAL || $changePreview->toPurpose === AgentConnection::PURPOSE_PERSONAL) {
            return;
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $levelsByCapability = [];
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $levelsByCapability[(string)$agentConnectionPermission->capability] = (string)$agentConnectionPermission->level;
        }
        $endingAgentSpaceIds = [];
        foreach ($changePreview->lines->getElements() as $changeLine) {
            if ($changeLine->field === AgentConnectionPermissionChangeLine::FIELD_LEVEL && !$changeLine->isRaise && $changeLine->capability !== null) {
                $levelsByCapability[$changeLine->capability] = (string)$changeLine->toValue;
            }
            if ($changeLine->field === AgentConnectionPermissionChangeLine::FIELD_PLACE && $changeLine->toValue === AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED) {
                $endingAgentSpaceIds[(int)$changeLine->agentSpaceId] = true;
            }
        }
        $personalCapRank = AgentConnectionPermission::rankOfLevel(AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE);
        foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isDriveRootsOnly() || $agentConnectionRelease->agentSpaceId === null || isset($endingAgentSpaceIds[(int)$agentConnectionRelease->agentSpaceId])) {
                continue;
            }
            $agentSpaceId = (int)$agentConnectionRelease->agentSpaceId;
            foreach ($levelsByCapability as $capability => $connectionLevel) {
                $releaseCeiling = $agentConnectionRelease->getCeilingOfCapability((string)$capability);
                $levelInSpace = AgentConnectionPermission::lowerLevel(
                    AgentConnectionPermission::lowerLevel($connectionLevel, $agentConnectionsService->findHighestAllowedLevel($agentConnection, (string)$capability)),
                    $releaseCeiling
                );
                if (AgentConnectionPermission::rankOfLevel($levelInSpace) <= $personalCapRank) {
                    continue;
                }
                $changeLine = $this->buildLine(AgentConnectionPermissionChangeLine::FIELD_PERSONAL_CAP_LIFTED, (string)$capability, $agentSpaceId,
                    $agentConnectionsService->describeAgentSpace($agentSpaceId), AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE, $levelInSpace, false);
                $changePreview->lines->add($changeLine);
            }
        }
    }

    /** A release of every capability of the connection that follows the connection (the preset of "for the agent") */
    protected function releaseFollowingConnection(AgentConnection $agentConnection, int $agentSpaceId, int $accountId): void
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $levelsByCapability = [];
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF) {
                $levelsByCapability[(string)$agentConnectionPermission->capability] = AgentConnectionRelease::CEILING_AS_CONNECTION;
            }
        }
        if ($levelsByCapability !== []) {
            $agentConnectionsService->releaseToAgentSpace($agentConnection, $agentSpaceId, AgentConnectionCapabilityCeilings::fromLevelsByCapability($levelsByCapability), $accountId);
        }
    }

    /**
     * The open approvals of the connection (of `$capability`, or every one) that lapse with a lowering, and the active
     * schedule-bound permission rows of the connection whose schedules stop
     */
    protected function addLapsingApprovalsAndStoppingSchedules(AgentConnection $agentConnection, AgentConnectionPermissionChangePreview $changePreview, ?string $capability = null): void
    {
        $hasLowering = $capability !== null;
        foreach ($changePreview->lines->getElements() as $changeLine) {
            $hasLowering = $hasLowering || !$changeLine->isRaise;
        }
        if (!$hasLowering) {
            return;
        }
        foreach ($this->findOpenApprovalRequestsOfConnection($agentConnection)->getElements() as $agentConnectionApprovalRequest) {
            if ($capability === null || $agentConnectionApprovalRequest->capability === $capability) {
                $changePreview->lapsingApprovals->add($agentConnectionApprovalRequest);
            }
        }
        foreach ($this->findScheduleMandatesOfConnection($agentConnection)->getElements() as $agentMandate) {
            $changePreview->stoppingSchedules[] = (string)($agentMandate->coveredToolName ?? ('#' . $agentMandate->scheduleId));
        }
    }

    protected function findOpenApprovalRequestsOfConnection(AgentConnection $agentConnection): AgentConnectionApprovalRequests
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionApprovalRequests::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$alias.status = :open")->setParameter('open', AgentConnectionApprovalRequest::STATUS_OPEN)
                ->orderBy("$alias.id", 'DESC')->setMaxResults(50);
            return $repository->find($queryBuilder, false) ?? AgentConnectionApprovalRequests::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The active permission rows bound to a schedule whose constraints name this connection */
    protected function findScheduleMandatesOfConnection(AgentConnection $agentConnection): AgentMandates
    {
        $scheduleMandates = AgentMandates::newInstance();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentMandates::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.status = :active")->setParameter('active', AgentMandate::STATUS_ACTIVE)
                ->andWhere("$alias.scheduleId IS NOT NULL")
                ->orderBy("$alias.id", 'DESC')->setMaxResults(200);
            $agentMandates = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        foreach ($agentMandates?->getElements() ?? [] as $agentMandate) {
            if (($agentMandate->constraints ?? null)?->getAgentConnectionId() === (int)$agentConnection->id) {
                $scheduleMandates->add($agentMandate);
            }
        }
        return $scheduleMandates;
    }

    protected function hasWholeReleases(AgentConnection $agentConnection): bool
    {
        foreach ($this->getAgentConnectionsService()->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if (!$agentConnectionRelease->isDriveRootsOnly()) {
                return true;
            }
        }
        return false;
    }

    protected function buildLine(string $field, ?string $capability, ?int $agentSpaceId, ?string $placeLabel, ?string $fromValue, ?string $toValue, bool $isRaise): AgentConnectionPermissionChangeLine
    {
        $changeLine = AgentConnectionPermissionChangeLine::newInstance();
        $changeLine->field = $field;
        $changeLine->capability = $capability;
        $changeLine->agentSpaceId = $agentSpaceId;
        $changeLine->placeLabel = $placeLabel;
        $changeLine->fromValue = $fromValue;
        $changeLine->toValue = $toValue;
        $changeLine->isRaise = $isRaise;
        $changeLine->isOptional = $isRaise;
        $changeLine->lineKey = $field . ':' . ($capability ?? '') . ':' . ($agentSpaceId ?? '');
        return $changeLine;
    }

    protected function requirePurpose(string $purpose): void
    {
        if (!in_array($purpose, AgentConnection::PURPOSES, true)) {
            throw new AgentConnectionRefusedException('Unknown purpose.');
        }
    }

    /** The settings of the permissions management need their columns (the DDL of the permissions release) */
    protected function requireSchema(): void
    {
        /** @var AgentConnectionPermissionsSchemaService $permissionsSchemaService */
        $permissionsSchemaService = DDDService::instance()->getService(AgentConnectionPermissionsSchemaService::class);
        if (!$permissionsSchemaService->hasConnectionPermissionColumns()) {
            throw new AgentConnectionRefusedException('The permissions management is not installed yet (its database columns are missing).');
        }
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getProfilesService(): AgentConnectionPermissionProfilesService
    {
        /** @var AgentConnectionPermissionProfilesService $profilesService */
        $profilesService = DDDService::instance()->getService(AgentConnectionPermissionProfilesService::class);
        return $profilesService;
    }

    protected function getPermissionChangesService(): AgentConnectionPermissionChangesService
    {
        /** @var AgentConnectionPermissionChangesService $permissionChangesService */
        $permissionChangesService = DDDService::instance()->getService(AgentConnectionPermissionChangesService::class);
        return $permissionChangesService;
    }
}
