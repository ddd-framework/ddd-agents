<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Mandates;

use DDD\Domain\AI\Entities\Mandates\AgentMandateListItems;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\AI\Services\Mandates\AgentMandateAdministrationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Mandates\Dtos\AdminAgentMandateActionPostResponseDto;
use DDD\Presentation\Api\Admin\Mandates\Dtos\AdminAgentMandateIdRequestDto;
use DDD\Presentation\Api\Admin\Mandates\Dtos\AdminAgentMandatesGetRequestDto;
use DDD\Presentation\Api\Admin\Mandates\Dtos\AdminAgentMandatesGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The mandate endpoints of an admin API: the signed-in account sees every mandate it holds — the approved orders of
 * its scheduled tasks with their permissions and drafts, and its standing mandates — and revokes an active one. An
 * application mounts them with one controller of its own, which sets the path prefix, the tag and the access:
 *
 *     #[Route('/ai/agentMandates')]
 *     #[Tag(group: 'AI', name: 'AgentMandates', description: 'The mandates of the agent of the signed-in account')]
 *     class AdminAgentMandatesController extends AdminController
 *     {
 *         use AdminAgentMandatesTrait;
 *
 *         protected function throwForbiddenUnlessAgentMandatesAllowed(): void { … who may use the agent … }
 *     }
 *
 * WHOSE MANDATES. By default only the mandates of the signed-in account, whatever its role: another account's mandate
 * answers `404`. `GET /list?scope=all` lists the mandates of every account with the owner on each row, and the revoke
 * then also reaches another account's mandate — both only where {@see self::isAgentMandatesFleetViewAllowed()}
 * answers true (false by default). Nobody approves here: an order is approved by its owner on the draft
 * (`AdminAgentSchedulesTrait`, `POST /{scheduleId}/approve`).
 *
 * A REVOKED ORDER of a scheduled task ends its permissions with it and the task waits for a new approval (PENDING_APPROVAL,
 * with a draft of the same permissions as the way back); a revoked permission only narrows the order.
 *
 * ACCESS. Every route calls {@see self::throwForbiddenUnlessAgentMandatesAllowed()} first, which refuses by default.
 */
trait AdminAgentMandatesTrait
{
    /** @var string The scope of the list of the signed-in account's own mandates */
    public const string AGENT_MANDATES_SCOPE_OWN = 'own';

    /** @var string The scope of the list of every account's mandates */
    public const string AGENT_MANDATES_SCOPE_ALL = 'all';

    /**
     * The account's mandates, newest first, the rows of approved orders included, each with what it allows, the
     * scheduled task and the connection it is bound to, who granted it how and when it was last used. With `scope=all`
     * the mandates of every account, each with its owner.
     *
     * @param AdminAgentMandatesGetRequestDto $requestDto
     * @return AdminAgentMandatesGetResponseDto
     * @throws BadRequestException for a `scope` that is neither `own` nor `all`, or a filter the mandate set refuses
     * @throws ForbiddenException also for `scope=all` without the right to see every account's mandates
     */
    #[Get('/list')]
    #[Summary('AgentMandates List')]
    public function listAgentMandates(AdminAgentMandatesGetRequestDto &$requestDto): AdminAgentMandatesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentMandatesAllowed();
        $account = $this->findAccountOfAdministeredAgentMandates();
        $listsMandatesOfEveryAccount = $this->readAgentMandatesScope($requestDto->scope) === self::AGENT_MANDATES_SCOPE_ALL;
        if ($listsMandatesOfEveryAccount && !$this->isAgentMandatesFleetViewAllowed()) {
            throw new ForbiddenException('The mandates of every account are not available for this account.');
        }
        $agentMandateAdministrationService = $this->getAgentMandateAdministrationServiceOfEndpoints();
        /** @var class-string<AgentMandates> $agentMandatesClass */
        $agentMandatesClass = DDDService::instance()->getContainerServiceClassNameForClass(AgentMandates::class) ?? AgentMandates::class;
        // The default query options are kept per class: they are set for this one read and put back after it.
        $agentMandatesClass::setDefaultQueryOptionsSnapshot();
        try {
            $agentMandatesClass::applyQueryOptionsFromRequestDto($requestDto);
            $agentMandates = $listsMandatesOfEveryAccount
                ? $agentMandateAdministrationService->findMandatesOfEveryAccount()
                : $agentMandateAdministrationService->findMandatesOfAccount($account);
            // the query fetch-joins the relations a database load serves; a relation loaded by a method (e.g.
            // `expand=sourceConversation`) is loaded only here, under the caller's read rights
            $agentMandates->expand();
        } finally {
            $agentMandatesClass::restoreDefaultQueryOptionsSnapshot();
        }
        $responseDto = new AdminAgentMandatesGetResponseDto();
        $responseDto->scope = $listsMandatesOfEveryAccount ? self::AGENT_MANDATES_SCOPE_ALL : self::AGENT_MANDATES_SCOPE_OWN;
        $responseDto->items = $agentMandateAdministrationService->buildListItems($agentMandates);
        $this->completeAgentMandateListItems($responseDto->items, $listsMandatesOfEveryAccount);
        return $responseDto;
    }

    /**
     * Revokes an active mandate of the account (another account's only with the fleet view). A revoked order of a
     * scheduled task ends its permissions and the task waits for a new approval.
     *
     * @param AdminAgentMandateIdRequestDto $requestDto
     * @return AdminAgentMandateActionPostResponseDto
     * @throws BadRequestException for a mandate that is not active
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    #[Post('/{mandateId}/revoke', requirements: ['mandateId' => '\d+'])]
    #[Summary('AgentMandate Revoke')]
    public function revokeAgentMandate(AdminAgentMandateIdRequestDto $requestDto): AdminAgentMandateActionPostResponseDto
    {
        $this->throwForbiddenUnlessAgentMandatesAllowed();
        $account = $this->findAccountOfAdministeredAgentMandates();
        $agentMandateAdministrationService = $this->getAgentMandateAdministrationServiceOfEndpoints();
        $revokedAgentMandate = $agentMandateAdministrationService->revokeMandate($account, $requestDto->mandateId, $this->isAgentMandatesFleetViewAllowed());
        /** @var AgentMandates $agentMandates */
        $agentMandates = AgentMandates::newInstance();
        $agentMandates->add($revokedAgentMandate);
        $agentMandateListItems = $agentMandateAdministrationService->buildListItems($agentMandates);
        $this->completeAgentMandateListItems($agentMandateListItems, (int)($revokedAgentMandate->accountId ?? 0) !== (int)$account->id);
        $responseDto = new AdminAgentMandateActionPostResponseDto();
        $responseDto->item = $agentMandateListItems->first();
        return $responseDto;
    }

    /**
     * The access hook of every mandate route, called first. Refuses by default; the application overrides it and
     * returns for the accounts that may use the agent.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentMandatesAllowed(): void
    {
        throw new ForbiddenException('The mandates of the agent are not available for this account.');
    }

    /**
     * Whether the signed-in account may see every account's mandates (`scope=all`) and revoke another account's.
     * Default: false. An application answers true for its operators.
     *
     * @return bool
     */
    protected function isAgentMandatesFleetViewAllowed(): bool
    {
        return false;
    }

    /**
     * How the application names accounts: the owners of the listed mandates (list of every account) and the accounts
     * that granted them. Default: none — a row then carries the account ids only.
     *
     * @param int[] $accountIds
     * @return array<int, string> account id => label; an account without a label is left out
     */
    protected function findAgentMandateAccountLabels(array $accountIds): array
    {
        return [];
    }

    /**
     * The last uses the application records for its own action classes (the package fills the uses of the connection
     * steps it audits). Default: nothing more. An application that records the steps of its classes elsewhere sets
     * {@see \DDD\Domain\AI\Entities\Mandates\AgentMandateListItem::$lastUsedAt} here (the newer one wins).
     *
     * @param AgentMandateListItems $agentMandateListItems
     * @return void
     */
    protected function applyLastUsesOfAgentMandates(AgentMandateListItems $agentMandateListItems): void
    {
    }

    /**
     * Adds what the application knows to the list items: the account labels and its own last uses.
     *
     * @param AgentMandateListItems $agentMandateListItems
     * @param bool $namesOwners whether the rows show their owner (the list of every account)
     * @return void
     */
    protected function completeAgentMandateListItems(AgentMandateListItems $agentMandateListItems, bool $namesOwners): void
    {
        $accountIds = $agentMandateListItems->getAccountIdsToName();
        $accountLabelsById = $accountIds === [] ? [] : $this->findAgentMandateAccountLabels($accountIds);
        foreach ($agentMandateListItems->getElements() as $agentMandateListItem) {
            $grantedByAccountId = $agentMandateListItem->mandate->grantedByAccountId ?? null;
            $grantedByLabel = $grantedByAccountId !== null ? trim((string)($accountLabelsById[(int)$grantedByAccountId] ?? '')) : '';
            $agentMandateListItem->grantedByAccountLabel = $grantedByLabel !== '' ? $grantedByLabel : null;
            if ($namesOwners) {
                $ownerLabel = trim((string)($accountLabelsById[(int)($agentMandateListItem->mandate->accountId ?? 0)] ?? ''));
                $agentMandateListItem->ownerAccountLabel = $ownerLabel !== '' ? $ownerLabel : null;
            }
        }
        $this->applyLastUsesOfAgentMandates($agentMandateListItems);
    }

    /**
     * The scope a list request names: `own` when it names none.
     *
     * @param string|null $scope
     * @return string
     * @throws BadRequestException for any other word
     */
    protected function readAgentMandatesScope(?string $scope): string
    {
        $scope = strtolower(trim((string)$scope));
        if ($scope === '' || $scope === self::AGENT_MANDATES_SCOPE_OWN) {
            return self::AGENT_MANDATES_SCOPE_OWN;
        }
        if ($scope === self::AGENT_MANDATES_SCOPE_ALL) {
            return self::AGENT_MANDATES_SCOPE_ALL;
        }
        throw new BadRequestException('`scope` is `own` or `all`.');
    }

    /**
     * The account whose mandates the routes handle: the signed-in account.
     *
     * @return Account
     * @throws ForbiddenException without a signed-in account
     */
    protected function findAccountOfAdministeredAgentMandates(): Account
    {
        $account = AuthService::instance()->getAccount();
        if (!$account instanceof Account || !isset($account->id)) {
            throw new ForbiddenException('The mandates of the agent need a signed-in account.');
        }
        return $account;
    }

    protected function getAgentMandateAdministrationServiceOfEndpoints(): AgentMandateAdministrationService
    {
        /** @var AgentMandateAdministrationService $agentMandateAdministrationService */
        $agentMandateAdministrationService = DDDService::instance()->getService(AgentMandateAdministrationService::class);
        return $agentMandateAdministrationService;
    }
}
