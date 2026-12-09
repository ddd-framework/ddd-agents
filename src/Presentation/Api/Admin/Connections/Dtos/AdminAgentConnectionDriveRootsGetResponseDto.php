<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRuleResolutions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootsGetResponseDto extends RestResponseDto
{
    /**
     * @var AgentConnectionDriveRoots The roots with the way each came, its kind and its status: ACTIVE, UNASSIGNED and,
     * unless `includeRevoked` is false, the ended ones (REVOKED by a person, LOST at the provider) with who and when;
     * each with its FILES level `filesLevel` (READ, WRITE_WITH_APPROVAL, SEND_BY_RULE; null = as the
     * connection) and `effectiveFilesLevel` (what the agent works with there); since 0.25.0 each with `path` ("My Drive › Marketing › Flyer", null when the provider did not answer), `section`
     * (MY_DRIVE, SHARED_DRIVE, SHARED_WITH_ME; null for the rules ALL_SHARED_DRIVES and WHOLE_ACCOUNT) and
     * `lastCheckedAt` (when the provider last confirmed it; null when not known); each with `writesNeedConsent` and
     * `deletesNeedConsent` (whether the agent's write, its delete, asks for a yes there: true asks, false does not,
     * null = the agent does not write, delete there; computed by the outward gate's own function, read only)
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionDriveRoots $driveRoots;

    /**
     * @var AgentConnectionDriveRootReleases The releases of these roots to agent spaces (of one root when the route
     * names one): the active ones and, unless `includeRevoked` is false, the ones taken back. A root with
     * `restrictedToAgentSpaces` is used only in the spaces of its active releases; any other root in every space the
     * connection is released to. Each active release with `teamFilesLevel` (the FILES level of the space's share as
     * stored: null = as the connection, it follows every change of the connection's FILES level; else the fixed cap
     * chosen below it) and `effectiveTeamFilesLevel` (what the agent works with in that space on that root: the lowest of
     * the connection's FILES level of now, `teamFilesLevel` and the root's `filesLevel`; OFF while no release of the
     * connection stands in the space); both null on a release taken back.
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionDriveRootReleases $driveRootReleases;

    /** @var int[] The agent spaces the account may release a root of this connection to (empty: it may release none) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $releasableAgentSpaceIds = [];

    /**
     * @var int[] The agent spaces the whole connection is shared with (what a root follows while it is not restricted);
     * a space that has only released roots is in `driveRootsOnlyAgentSpaceIds` instead
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $connectionAgentSpaceIds = [];

    /**
     * @var int[] The agent spaces in which this connection is the MAIN connection for files (the one the agent uses there
     * when the person names none); set with `POST connections/{id}/main`. Since 0.25.0
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $mainFilesAgentSpaceIds = [];

    /**
     * @var int[] The agent spaces that use this connection only for the roots released to them (FILES alone, no mail,
     * calendar or contacts): a release of a root there works without sharing the whole connection
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $driveRootsOnlyAgentSpaceIds = [];

    /** @var AgentInspectLabels The application's labels of the agent spaces named here (empty when it supplies none) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectLabels $agentSpaceLabels;

    /** @var AgentInspectLabels The application's labels of the accounts named here (empty when it supplies none) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectLabels $accountLabels;

    /**
     * @var AgentConnectionDriveRootRuleResolutions Per active rule root (ALL_SHARED_DRIVES, WHOLE_ACCOUNT, MY_DRIVE) what it
     * stands for now: how many shared drives and which items
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionDriveRootRuleResolutions $driveRootRuleResolutions;

    /**
     * @var string[] The rule kinds a root of this connection may be added as (ALL_SHARED_DRIVES, WHOLE_ACCOUNT,
     * MY_DRIVE); empty: only single folders and shared drives
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $supportedRootKinds = [];

    /**
     * @var int[] The spaces the connection may be shared with (or is shared with) while its root is the whole My Drive
     * (MY_DRIVE): those the application allows it for. Empty by default: the whole My Drive stays with a connection its
     * owner alone sees
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $myDriveRootShareableAgentSpaceIds = [];

    /**
     * @var string[] The filters the item search of this connection applies (modifiedFrom, modifiedTo, createdFrom,
     * createdTo, types, minSizeBytes, maxSizeBytes, inFolderId); a filter not listed is refused
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $supportedSearchFilters = [];

    /**
     * @var string The connection's own FILES level (its permission, lowered to what the application allows): a place's
     * level is never above it; each root's `effectiveFilesLevel` is the lower of its `filesLevel` and this.
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $connectionFilesLevel = 'OFF';

    /**
     * @var bool Whether a place may carry a FILES level of its own here: false until the database has the column
     * `filesLevel` of the roots (every place then uses the connection's level, and setting one answers 409).
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $placeFilesLevelsAvailable = false;

    /** @var AgentConnectionDriveItems|null The items of a folder (picking roots) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionDriveItems $driveItems = null;

    /** @var string|null What happened */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $note = null;
}
