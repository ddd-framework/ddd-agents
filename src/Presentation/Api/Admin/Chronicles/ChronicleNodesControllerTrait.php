<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNodes;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\AI\Services\Chronicles\ChronicleNodesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Chronicles\Dtos\ChronicleAreasGetResponseDto;
use DDD\Presentation\Api\Admin\Chronicles\Dtos\ChronicleNodeGetRequestDto;
use DDD\Presentation\Api\Admin\Chronicles\Dtos\ChronicleNodeGetResponseDto;
use DDD\Presentation\Api\Admin\Chronicles\Dtos\ChronicleNodesGetRequestDto;
use DDD\Presentation\Api\Admin\Chronicles\Dtos\ChronicleNodesGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The chronicle in an admin API, read-only: the areas the account reads, the entries (QueryOptions on area, periodType,
 * periodFrom, periodTo, importance) and one entry. The rows' rights decide what an account reads
 * ({@see \DDD\Domain\AI\Repo\DB\Chronicles\DBChronicleNode}). An application mounts it with one controller of its own,
 * which sets the path prefix, the tag and the access:
 *
 *     #[Route('/ai/chronicleNodes')]
 *     #[Tag(group: 'AI', name: 'ChronicleNodes', description: 'The chronicle of the agent')]
 *     class AdminChronicleNodesController extends AdminController
 *     {
 *         use ChronicleNodesControllerTrait;
 *     }
 *
 * ACCESS. Every route calls {@see self::throwForbiddenUnlessChronicleAccessAllowed()} first; empty by default (the
 * rows' rights restrict the reads). An application whose rule is an account predicate overrides it and throws
 * {@see ForbiddenException}.
 */
trait ChronicleNodesControllerTrait
{
    /**
     * The chronicle areas the signed-in account reads, OVERALL first, and the zone of the chronicle's calendar.
     *
     * @return ChronicleAreasGetResponseDto
     * @throws ForbiddenException
     */
    #[Get('/areas')]
    #[Summary('ChronicleAreas List')]
    public function listChronicleAreas(): ChronicleAreasGetResponseDto
    {
        $this->throwForbiddenUnlessChronicleAccessAllowed();
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        $responseDto = new ChronicleAreasGetResponseDto();
        $responseDto->chronicleAreas = $chronicleAreasService->findReadableAreasOfAccount(AuthService::instance()->getAccount());
        $responseDto->timezone = ChroniclePeriod::getTimezone()->getName();
        return $responseDto;
    }

    /**
     * The chronicle entries the signed-in account reads; filter on area, periodType, periodFrom, periodTo, importance.
     *
     * @param ChronicleNodesGetRequestDto $requestDto
     * @return ChronicleNodesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    #[Get('/list')]
    #[Summary('ChronicleNodes List')]
    public function listChronicleNodes(ChronicleNodesGetRequestDto &$requestDto): ChronicleNodesGetResponseDto
    {
        $this->throwForbiddenUnlessChronicleAccessAllowed();
        $chronicleNodesService = $this->getChronicleNodesServiceOfEndpoints();
        /** @var class-string<ChronicleNodes> $chronicleNodesClass */
        $chronicleNodesClass = DDDService::instance()->getContainerServiceClassNameForClass(ChronicleNodes::class) ?? ChronicleNodes::class;
        // the default query options are kept per class: they are set for this one read and put back after it
        $chronicleNodesClass::setDefaultQueryOptionsSnapshot();
        try {
            $chronicleNodesClass::getDefaultQueryOptions()->setQueryOptionsFromRequestDto($requestDto);
            $responseDto = new ChronicleNodesGetResponseDto();
            $responseDto->chronicleNodes = $chronicleNodesService->findAll() ?? ChronicleNodes::newInstance();
            // a relation loaded by a method is loaded only here, under the caller's read rights
            $responseDto->chronicleNodes->expand();
        } finally {
            $chronicleNodesClass::restoreDefaultQueryOptionsSnapshot();
        }
        return $responseDto;
    }

    /**
     * One chronicle entry with its text, attention items, numbers and records.
     *
     * @param ChronicleNodeGetRequestDto $requestDto
     * @return ChronicleNodeGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{chronicleNodeId}', requirements: ['chronicleNodeId' => '\d+'])]
    #[Summary('ChronicleNode Details')]
    public function getChronicleNode(ChronicleNodeGetRequestDto $requestDto): ChronicleNodeGetResponseDto
    {
        $this->throwForbiddenUnlessChronicleAccessAllowed();
        $responseDto = new ChronicleNodeGetResponseDto();
        $responseDto->chronicleNode = $this->getChronicleNodesServiceOfEndpoints()->findOrFail($requestDto->chronicleNodeId);
        return $responseDto;
    }

    /**
     * The access hook of every route; empty by default (the rows' rights restrict the reads).
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessChronicleAccessAllowed(): void
    {
    }

    protected function getChronicleNodesServiceOfEndpoints(): ChronicleNodesService
    {
        /** @var ChronicleNodesService $chronicleNodesService */
        $chronicleNodesService = DDDService::instance()->getService(ChronicleNodesService::class);
        return $chronicleNodesService;
    }
}
