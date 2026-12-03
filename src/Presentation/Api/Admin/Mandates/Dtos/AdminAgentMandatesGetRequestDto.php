<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Mandates\Dtos;

use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Infrastructure\Reflection\ReflectionClass;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptions;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptionsTrait;

/**
 * The request of the admin list of mandates: the query options of the mandate set (`filters`, `orderBy`), newest
 * first when no order is asked for, and whose mandates.
 *
 * What a screen filters by: the status (`status in ['ACTIVE','PROPOSED']`), the kind of row through the scope
 * (`scopeType eq 'SCHEDULE'` = the rows of approved orders, `scopeType ne 'SCHEDULE'` = the standing mandates), the
 * action class, the scheduled task (`scheduleId eq '12'`), the connection (`agentConnectionId eq '13'`: what uses a
 * connection) and the order a permission belongs to (`orderMandateId`). The account is a condition of the query the
 * options cannot widen.
 *
 * An application's same-path set that does not repeat `QueryOptionsTrait` (so its other reads stay unpaged) counts as
 * a set without query options for the framework (it reads only a class's own traits): the options are then declared
 * on the package's set ({@see self::getDtoQueryOptions()}), they still land on the application's class
 * ({@see AgentMandates::getDefaultQueryOptions()}) and the list applies them itself
 * ({@see \DDD\Domain\AI\Services\Mandates\AgentMandateAdministrationService::applyListQueryOptions()}).
 */
#[DtoQueryOptions(baseEntity: AgentMandates::class)]
class AdminAgentMandatesGetRequestDto extends RequestDto
{
    use DtoQueryOptionsTrait {
        getDtoQueryOptions as protected getDeclaredDtoQueryOptions;
    }

    /**
     * @var string|null Whose mandates: `own` (the signed-in account's, the default) or `all` (the mandates of every
     * account, with the owner on each row; refused with 403 unless the application allows it for the account)
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $scope = null;

    /**
     * The `#[DtoQueryOptions]` of this request; the package's set when the application's set does not use
     * `QueryOptionsTrait` itself (see the class).
     *
     * @return DtoQueryOptions|null
     */
    public static function getDtoQueryOptions(): ?DtoQueryOptions
    {
        $dtoQueryOptions = static::getDeclaredDtoQueryOptions();
        if ($dtoQueryOptions !== null && !ReflectionClass::instance($dtoQueryOptions->baseEntity)->hasTrait(QueryOptionsTrait::class)) {
            $dtoQueryOptions->baseEntity = AgentMandates::class;
        }
        return $dtoQueryOptions;
    }
}
