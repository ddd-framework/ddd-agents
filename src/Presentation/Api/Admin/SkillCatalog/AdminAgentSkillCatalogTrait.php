<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCounts;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadSources;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillToolDocumentation;
use DDD\Domain\AI\Services\Skills\AISkillCatalogDocService;
use DDD\Domain\AI\Services\Skills\AISkillCatalogUsageService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentPurposesGetResponseDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillCatalogGetRequestDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillCatalogGetResponseDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillLoadCountsGetResponseDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillLoadSourcesGetResponseDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillSharedBlocksGetResponseDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillToolGetRequestDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillToolGetResponseDto;
use DDD\Presentation\Api\Admin\SkillCatalog\Dtos\AdminAgentSkillUsageGetRequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use Throwable;

/**
 * The skill catalog endpoints of an admin API: the catalog (skills, packages, tools, token figures, purpose and
 * namespace groups), the documentation of one tool, the shared system-context blocks, the registered purposes with
 * their runs of a period, and how often each skill was loaded in a period. An application mounts them with one
 * controller of its own, which sets the path prefix, the tag and the access:
 *
 *     #[Route('/ai/agentSkills')]
 *     #[Tag(group: 'AI', name: 'AgentSkills', description: 'The skill catalog of the agent')]
 *     class AdminAgentSkillsController extends AdminController
 *     {
 *         use AdminAgentSkillCatalogTrait;
 *
 *         protected function throwForbiddenUnlessAgentSkillCatalogAllowed(): void { … the oversight role … }
 *     }
 *
 * ACCESS. Every route calls {@see self::throwForbiddenUnlessAgentSkillCatalogAllowed()} first, which refuses by
 * default: the catalog shows every skill and tool of the installation, whatever an account is entitled to.
 *
 * The catalog routes build their answer from the skill files and the tool reflection (no table) and serve it from
 * the cache while the surface is unchanged, for at most five minutes ({@see AISkillCatalogDocService::findSkillCatalog()});
 * `refresh=1` builds it again. The two usage routes read the conversations of this environment, evaluation runs left
 * out.
 */
trait AdminAgentSkillCatalogTrait
{
    /** @var int The days a usage read covers when no day is named */
    protected const int DEFAULT_SKILL_USAGE_DAYS = 14;

    /**
     * The skill catalog.
     *
     * @param AdminAgentSkillCatalogGetRequestDto $requestDto
     * @return AdminAgentSkillCatalogGetResponseDto
     * @throws ForbiddenException
     */
    #[Get('/skills')]
    #[Summary('AgentSkills Catalog')]
    public function getAgentSkillCatalog(AdminAgentSkillCatalogGetRequestDto $requestDto): AdminAgentSkillCatalogGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSkillCatalogAllowed();
        $responseDto = new AdminAgentSkillCatalogGetResponseDto();
        $responseDto->catalog = $this->getSkillCatalogDocServiceOfEndpoints()->findSkillCatalog($requestDto->refresh);
        return $responseDto;
    }

    /**
     * The documentation of one tool: its wire schema and where its tokens lie.
     *
     * @param AdminAgentSkillToolGetRequestDto $requestDto
     * @return AdminAgentSkillToolGetResponseDto
     * @throws ForbiddenException
     * @throws NotFoundException `tool_not_found` when no skill carries a tool of that name
     */
    #[Get('/tools/{toolName}', requirements: ['toolName' => '[A-Za-z0-9_.\-]+'])]
    #[Summary('AgentSkills Tool Documentation')]
    public function getAgentSkillToolDocumentation(AdminAgentSkillToolGetRequestDto $requestDto): AdminAgentSkillToolGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSkillCatalogAllowed();
        $documentation = $this->getSkillCatalogDocServiceOfEndpoints()->findToolDocumentation($requestDto->toolName, $requestDto->refresh);
        if (!$documentation instanceof AISkillToolDocumentation) {
            throw new NotFoundException('tool_not_found');
        }
        $responseDto = new AdminAgentSkillToolGetResponseDto();
        $responseDto->documentation = $documentation;
        return $responseDto;
    }

    /**
     * The system-context blocks that are sent once per turn instead of once per tool.
     *
     * @param AdminAgentSkillCatalogGetRequestDto $requestDto
     * @return AdminAgentSkillSharedBlocksGetResponseDto
     * @throws ForbiddenException
     */
    #[Get('/sharedBlocks')]
    #[Summary('AgentSkills Shared Blocks')]
    public function getAgentSkillSharedBlocks(AdminAgentSkillCatalogGetRequestDto $requestDto): AdminAgentSkillSharedBlocksGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSkillCatalogAllowed();
        $responseDto = new AdminAgentSkillSharedBlocksGetResponseDto();
        $responseDto->sharedBlocks = $this->getSkillCatalogDocServiceOfEndpoints()->findSharedBlocks($requestDto->refresh);
        return $responseDto;
    }

    /**
     * The registered purposes: what each declares, and its runs and finished runs of a period.
     *
     * @param AdminAgentSkillUsageGetRequestDto $requestDto
     * @return AdminAgentPurposesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/purposes')]
    #[Summary('AgentSkills Purposes List')]
    public function listAgentPurposes(AdminAgentSkillUsageGetRequestDto $requestDto): AdminAgentPurposesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSkillCatalogAllowed();
        $agentControlPanelRange = AgentControlPanelRange::forDays($requestDto->from, $requestDto->to, static::DEFAULT_SKILL_USAGE_DAYS);
        $responseDto = new AdminAgentPurposesGetResponseDto();
        $responseDto->rangeFrom = $agentControlPanelRange->fromDay;
        $responseDto->rangeTo = $agentControlPanelRange->toDay;
        $responseDto->purposes = $this->getSkillCatalogUsageServiceOfEndpoints()->findPurposeUsages($agentControlPanelRange);
        return $responseDto;
    }

    /**
     * How often each skill was asked for through the skill-loading tool in a period. On a database without the
     * generated tool columns of the message table the answer carries no counts and says so.
     *
     * @param AdminAgentSkillUsageGetRequestDto $requestDto
     * @return AdminAgentSkillLoadCountsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    #[Get('/skillLoadCounts')]
    #[Summary('AgentSkills Load Counts')]
    public function getAgentSkillLoadCounts(AdminAgentSkillUsageGetRequestDto $requestDto): AdminAgentSkillLoadCountsGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSkillCatalogAllowed();
        $agentControlPanelRange = AgentControlPanelRange::forDays($requestDto->from, $requestDto->to, static::DEFAULT_SKILL_USAGE_DAYS);
        $responseDto = new AdminAgentSkillLoadCountsGetResponseDto();
        $responseDto->rangeFrom = $agentControlPanelRange->fromDay;
        $responseDto->rangeTo = $agentControlPanelRange->toDay;
        try {
            $responseDto->loadCounts = $this->getSkillCatalogUsageServiceOfEndpoints()->findSkillLoadCounts($agentControlPanelRange);
        } catch (Throwable $loadCountsError) {
            DDDService::instance()->getLogger()->warning('AdminAgentSkillCatalogTrait: the skill load counts could not be read: ' . $loadCountsError->getMessage());
            $responseDto->loadCounts = new AISkillCatalogSkillLoadCounts();
            $responseDto->isLoadCountDataAvailable = false;
        }
        return $responseDto;
    }

    /**
     * How the skills came into conversations in a period, by source: the decision model's preloads (first pass and
     * follow-up passes) and the chat model's own loads, with the share of the preloading turns that used the preload.
     * When the turn events cannot be read the answer carries no figures and says so.
     *
     * @param AdminAgentSkillUsageGetRequestDto $requestDto
     * @return AdminAgentSkillLoadSourcesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    #[Get('/skillLoadSources')]
    #[Summary('AgentSkills Load Sources')]
    public function getAgentSkillLoadSources(AdminAgentSkillUsageGetRequestDto $requestDto): AdminAgentSkillLoadSourcesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSkillCatalogAllowed();
        $agentControlPanelRange = AgentControlPanelRange::forDays($requestDto->from, $requestDto->to, static::DEFAULT_SKILL_USAGE_DAYS);
        $responseDto = new AdminAgentSkillLoadSourcesGetResponseDto();
        $responseDto->rangeFrom = $agentControlPanelRange->fromDay;
        $responseDto->rangeTo = $agentControlPanelRange->toDay;
        try {
            $responseDto->loadSources = $this->getSkillCatalogUsageServiceOfEndpoints()->findSkillLoadSources($agentControlPanelRange);
        } catch (Throwable $loadSourcesError) {
            DDDService::instance()->getLogger()->warning('AdminAgentSkillCatalogTrait: the skill load sources could not be read: ' . $loadSourcesError->getMessage());
            $responseDto->loadSources = new AISkillCatalogSkillLoadSources();
            $responseDto->isLoadSourceDataAvailable = false;
        }
        return $responseDto;
    }

    /**
     * The access hook of every skill catalog route, called first. Refuses by default; the application overrides it
     * and returns for the accounts that may read the catalog.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentSkillCatalogAllowed(): void
    {
        throw new ForbiddenException('The agent skill catalog is not available for this account.');
    }

    protected function getSkillCatalogDocServiceOfEndpoints(): AISkillCatalogDocService
    {
        /** @var AISkillCatalogDocService $aISkillCatalogDocService */
        $aISkillCatalogDocService = DDDService::instance()->getService(AISkillCatalogDocService::class);
        return $aISkillCatalogDocService;
    }

    protected function getSkillCatalogUsageServiceOfEndpoints(): AISkillCatalogUsageService
    {
        /** @var AISkillCatalogUsageService $aISkillCatalogUsageService */
        $aISkillCatalogUsageService = DDDService::instance()->getService(AISkillCatalogUsageService::class);
        return $aISkillCatalogUsageService;
    }
}
