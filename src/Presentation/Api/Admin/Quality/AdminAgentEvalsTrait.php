<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunAlreadyRunningException;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException;
use DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuitePlanService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalActiveRunGetResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalCaseFollowUpSelectionGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalEstimatePostRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalEstimatePostResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalFollowUpSelectionGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalFollowUpSelectionGetResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalRunGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalRunPostRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalRunResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalSuitesGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use Symfony\Component\HttpFoundation\Response;

/**
 * The eval-run endpoints of an admin API: what can be selected, the estimate of a selection, the start of a run, the
 * active run, the progress of a run, its stop, and the selections of follow-up runs. An application mounts them with
 * one controller of its own, which sets the path prefix, the tag and the access:
 *
 *     #[Route('/ai/agentEvals')]
 *     #[Tag(group: 'AI', name: 'AgentEvals', description: 'Start, watch and stop eval runs of the agent')]
 *     class AdminAgentEvalsController extends AdminController
 *     {
 *         use AdminAgentEvalsTrait;
 *
 *         protected function throwForbiddenUnlessAgentEvalsAllowed(): void { … the oversight role … }
 *         protected function throwForbiddenUnlessAgentEvalRunStartAllowed(): void { … who may spend money … }
 *     }
 *
 * ACCESS. Every read (the catalog, the estimate, the active run, the progress, the follow-up selections) calls
 * {@see self::throwForbiddenUnlessAgentEvalsAllowed()} first; the start and the stop call
 * {@see self::throwForbiddenUnlessAgentEvalRunStartAllowed()} first. Both refuse by default. A host that classifies
 * its admin routes (read / write) lists `POST /runs` and `POST /runs/{evalRunId}/stop` as writes; `POST /estimates`
 * reads only.
 *
 * READS. The routes read the runs and cases without the read rights of the evaluation rows: the access hooks decide who
 * may call (as in the quality view).
 *
 * What runs where: the start writes the run row and dispatches {@see \DDD\Domain\AI\MessageHandlers\Evals\AgentEvalSuiteRunMessage}
 * (transport `ai_eval_runs`); a worker runs the suite command for it ({@see AgentEvalSuiteRunJobsService}). The reads
 * call the reaper first, so a run whose worker is gone ends before it is shown.
 *
 * Refusals of the start: 422 with `refusalCode` `eval_run_schema_missing`, `usage_log_off`, `cap_missing`,
 * `nothing_to_run`, `unknown_suite`, `unknown_model`, `cap_below_estimate`, `estimate_changed` (the last three with the
 * fresh `estimate`); 409 `eval_run_already_running` with the running run's `evalRunId`, `origin`,
 * `startedByAccountId`, `startedAt`, `status`.
 */
trait AdminAgentEvalsTrait
{
    /**
     * The suites an operator can select with their cases, the facts of this environment (stage, run slot, job columns,
     * usage log, why write cases are skipped, processes, default models, cap presets) and the active run.
     *
     * @return AdminAgentEvalSuitesGetResponseDto
     * @throws ForbiddenException
     */
    #[Get('/suites')]
    #[Summary('AgentEvals Suites List')]
    public function listAgentEvalSuites(): AdminAgentEvalSuitesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalsAllowed();
        $agentEvalSuiteRunJobsService = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints();
        /** @var AgentEvalSuitePlanService $agentEvalSuitePlanService */
        $agentEvalSuitePlanService = DDDService::instance()->getService(AgentEvalSuitePlanService::class);
        $responseDto = new AdminAgentEvalSuitesGetResponseDto();
        $responseDto->suites = $agentEvalSuitePlanService->buildSuiteCatalog();
        $responseDto->environment = $agentEvalSuiteRunJobsService->buildRunEnvironment();
        $responseDto->activeRun = $agentEvalSuiteRunJobsService->findActiveRun();
        return $responseDto;
    }

    /**
     * The estimate of a selection on this stage now: the case runs, the cost by part (units measured, assumed or
     * default), the range of former runs of the same selection, the wall time, the skipped write cases, the cap presets
     * and what blocks a start. Writes nothing.
     *
     * @param AdminAgentEvalEstimatePostRequestDto $requestDto
     * @return AdminAgentEvalEstimatePostResponseDto
     * @throws ForbiddenException
     */
    #[Post('/estimates')]
    #[Summary('AgentEvals Estimate')]
    public function estimateAgentEvalRun(AdminAgentEvalEstimatePostRequestDto $requestDto): AdminAgentEvalEstimatePostResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalsAllowed();
        $agentEvalRunSelection = $this->normalizeAgentEvalRunSelection($requestDto->selection);
        /** @var AgentEvalRunEstimateService $agentEvalRunEstimateService */
        $agentEvalRunEstimateService = DDDService::instance()->getService(AgentEvalRunEstimateService::class);
        $responseDto = new AdminAgentEvalEstimatePostResponseDto();
        $responseDto->selection = $agentEvalRunSelection;
        $responseDto->estimate = $agentEvalRunEstimateService->estimateSelection($agentEvalRunSelection);
        return $responseDto;
    }

    /**
     * Starts an eval run (201): the row is written PREPARING and a worker claims it. Refused with 422 or 409 (see the
     * trait).
     *
     * @param AdminAgentEvalRunPostRequestDto $requestDto
     * @return AdminAgentEvalRunResponseDto
     * @throws ForbiddenException
     * @throws AgentEvalRunStartRefusedException
     * @throws AgentEvalRunAlreadyRunningException
     */
    #[Post('/runs')]
    #[Summary('AgentEvals Run Start')]
    public function startAgentEvalRun(AdminAgentEvalRunPostRequestDto $requestDto): AdminAgentEvalRunResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalRunStartAllowed();
        $responseDto = new AdminAgentEvalRunResponseDto();
        $responseDto->evalRun = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints()->startRun(
            $this->normalizeAgentEvalRunSelection($requestDto->selection),
            $requestDto->maxCostInUSD,
            $requestDto->confirmedEstimatedCostInUSD,
            $this->findAgentEvalOperatorAccountId(),
            $requestDto->followUpOfEvalRunId
        );
        $responseDto->setStatusCode(Response::HTTP_CREATED);
        return $responseDto;
    }

    /**
     * The run that holds the run slot of this stage now (after the reaper); `evalRun` null when none runs.
     *
     * @return AdminAgentEvalActiveRunGetResponseDto
     * @throws ForbiddenException
     */
    #[Get('/runs/active')]
    #[Summary('AgentEvals Active Run')]
    public function getActiveAgentEvalRun(): AdminAgentEvalActiveRunGetResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalsAllowed();
        $responseDto = new AdminAgentEvalActiveRunGetResponseDto();
        $responseDto->evalRun = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints()->findActiveRun();
        return $responseDto;
    }

    /**
     * One run as stored now (after the reaper): its state, the progress its process writes every few seconds (counts,
     * running and queued case runs, cost so far by part, projection), its cap and estimate. Poll it while the run is
     * active.
     *
     * @param AdminAgentEvalRunGetRequestDto $requestDto
     * @return AdminAgentEvalRunResponseDto
     * @throws ForbiddenException
     * @throws NotFoundException `eval_run_not_found`
     */
    #[Get('/runs/{evalRunId}/progress', requirements: ['evalRunId' => '\d+'])]
    #[Summary('AgentEvals Run Progress')]
    public function getAgentEvalRunProgress(AdminAgentEvalRunGetRequestDto $requestDto): AdminAgentEvalRunResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalsAllowed();
        $agentEvalSuiteRunJobsService = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints();
        $agentEvalSuiteRunJobsService->reapStaleRuns();
        $responseDto = new AdminAgentEvalRunResponseDto();
        $responseDto->evalRun = $this->findAgentEvalRunOrThrow($requestDto->evalRunId);
        return $responseDto;
    }

    /**
     * Stops a run: a run not claimed yet ends at once (STOPPED / START_CANCELLED); a running run becomes STOPPING (its
     * process drops the queue as NOT_RUN within seconds, running read cases end, running writes finish and restore,
     * then it closes STOPPED). A run already stopping or ended is answered as it is.
     *
     * @param AdminAgentEvalRunGetRequestDto $requestDto
     * @return AdminAgentEvalRunResponseDto
     * @throws ForbiddenException
     * @throws NotFoundException `eval_run_not_found`
     */
    #[Post('/runs/{evalRunId}/stop', requirements: ['evalRunId' => '\d+'])]
    #[Summary('AgentEvals Run Stop')]
    public function stopAgentEvalRun(AdminAgentEvalRunGetRequestDto $requestDto): AdminAgentEvalRunResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalRunStartAllowed();
        $agentEvalSuiteRun = $this->findAgentEvalRunOrThrow($requestDto->evalRunId);
        $responseDto = new AdminAgentEvalRunResponseDto();
        $responseDto->evalRun = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints()->requestStop($agentEvalSuiteRun, $this->findAgentEvalOperatorAccountId());
        return $responseDto;
    }

    /**
     * The selection of a follow-up of a run: REST — exactly its NOT_RUN case runs (the cost cap or a stop came first);
     * REPEAT — its selection again. Estimate it, then start it with `followUpOfEvalRunId`. A selection without case
     * runs carries `emptyReasonCode` and `emptyReason` (nothing to prepare).
     *
     * @param AdminAgentEvalFollowUpSelectionGetRequestDto $requestDto
     * @return AdminAgentEvalFollowUpSelectionGetResponseDto
     * @throws BadRequestException for another kind
     * @throws ForbiddenException
     * @throws NotFoundException `eval_run_not_found`
     */
    #[Get('/runs/{evalRunId}/followUpSelection', requirements: ['evalRunId' => '\d+'])]
    #[Summary('AgentEvals Run FollowUp Selection')]
    public function getAgentEvalRunFollowUpSelection(AdminAgentEvalFollowUpSelectionGetRequestDto $requestDto): AdminAgentEvalFollowUpSelectionGetResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalsAllowed();
        $agentEvalSuiteRun = $this->findAgentEvalRunOrThrow($requestDto->evalRunId);
        $responseDto = new AdminAgentEvalFollowUpSelectionGetResponseDto();
        $responseDto->kind = strtoupper(trim($requestDto->kind));
        $agentEvalSuiteRunJobsService = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints();
        $responseDto->selection = $agentEvalSuiteRunJobsService->buildFollowUpSelection($agentEvalSuiteRun, $requestDto->kind);
        $responseDto->caseRunCount = $responseDto->selection->countCaseRuns();
        $responseDto->emptyReasonCode = $agentEvalSuiteRunJobsService->findFollowUpEmptyReasonCode($agentEvalSuiteRun, $requestDto->kind, $responseDto->selection);
        $responseDto->emptyReason = $agentEvalSuiteRunJobsService->findFollowUpEmptyReasonText($responseDto->emptyReasonCode);
        $responseDto->followUpOfEvalRunId = (int)$agentEvalSuiteRun->id;
        return $responseDto;
    }

    /**
     * The selection of one stored case again (its suite, case, model and flavor; the harness models of its run).
     *
     * @param AdminAgentEvalCaseFollowUpSelectionGetRequestDto $requestDto
     * @return AdminAgentEvalFollowUpSelectionGetResponseDto
     * @throws ForbiddenException
     * @throws NotFoundException `eval_case_not_found`
     */
    #[Get('/cases/{evalCaseId}/followUpSelection', requirements: ['evalCaseId' => '\d+'])]
    #[Summary('AgentEvals Case FollowUp Selection')]
    public function getAgentEvalCaseFollowUpSelection(AdminAgentEvalCaseFollowUpSelectionGetRequestDto $requestDto): AdminAgentEvalFollowUpSelectionGetResponseDto
    {
        $this->throwForbiddenUnlessAgentEvalsAllowed();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentEvalSuiteCase = AgentEvalSuiteCase::getService()->find($requestDto->evalCaseId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$agentEvalSuiteCase instanceof AgentEvalSuiteCase) {
            throw new NotFoundException('eval_case_not_found');
        }
        $responseDto = new AdminAgentEvalFollowUpSelectionGetResponseDto();
        $responseDto->kind = 'CASE';
        $agentEvalSuiteRunJobsService = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints();
        $responseDto->selection = $agentEvalSuiteRunJobsService->buildSelectionForCase($agentEvalSuiteCase);
        $responseDto->caseRunCount = $responseDto->selection->countCaseRuns();
        if ($responseDto->caseRunCount === 0) {
            $responseDto->emptyReasonCode = AgentEvalSuiteRunJobsService::FOLLOW_UP_EMPTY_REASON_CASES_WITHOUT_SUITE;
            $responseDto->emptyReason = $agentEvalSuiteRunJobsService->findFollowUpEmptyReasonText($responseDto->emptyReasonCode);
        }
        $responseDto->followUpOfEvalRunId = $agentEvalSuiteCase->agentEvalSuiteRunId;
        return $responseDto;
    }

    /**
     * The access hook of every read route, called first. Refuses by default; the application overrides it and returns
     * for the accounts that may see the eval runs and their costs.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentEvalsAllowed(): void
    {
        throw new ForbiddenException('The eval runs of the agent are not available for this account.');
    }

    /**
     * The access hook of the start and the stop, called first. Refuses by default; the application overrides it and
     * returns for the accounts that may start runs (they spend money on model calls) and stop them.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentEvalRunStartAllowed(): void
    {
        throw new ForbiddenException('Starting or stopping eval runs of the agent is not available for this account.');
    }

    /**
     * The run, read fresh without the read rights of the evaluation rows (the access hooks decide who may call, as in
     * the quality view); `eval_run_not_found` when there is none.
     */
    protected function findAgentEvalRunOrThrow(int $evalRunId): AgentEvalSuiteRun
    {
        $agentEvalSuiteRun = $this->getAgentEvalSuiteRunJobsServiceOfEndpoints()->findRun($evalRunId);
        if (!$agentEvalSuiteRun instanceof AgentEvalSuiteRun) {
            throw new NotFoundException('eval_run_not_found');
        }
        return $agentEvalSuiteRun;
    }

    /** The selection as the services take it: every list trimmed and without duplicates, the default model normalized. */
    protected function normalizeAgentEvalRunSelection(AgentEvalRunSelection $agentEvalRunSelection): AgentEvalRunSelection
    {
        $normalizedSelection = AgentEvalRunSelection::fromFilters(
            $agentEvalRunSelection->suites,
            $agentEvalRunSelection->modelNames,
            $agentEvalRunSelection->flavors,
            $agentEvalRunSelection->caseIds,
            $agentEvalRunSelection->skill
        );
        $normalizedSelection->judgeModelName = trim((string)$agentEvalRunSelection->judgeModelName) !== '' ? trim((string)$agentEvalRunSelection->judgeModelName) : null;
        $normalizedSelection->driverModelName = trim((string)$agentEvalRunSelection->driverModelName) !== '' ? trim((string)$agentEvalRunSelection->driverModelName) : null;
        $normalizedSelection->caseRuns = $agentEvalRunSelection->caseRuns;
        return $normalizedSelection;
    }

    /** The signed-in account's id (the starter and the stopper of a run); null without one. */
    protected function findAgentEvalOperatorAccountId(): ?int
    {
        $account = AuthService::instance()->getAccount();
        return isset($account?->id) ? (int)$account->id : null;
    }

    protected function getAgentEvalSuiteRunJobsServiceOfEndpoints(): AgentEvalSuiteRunJobsService
    {
        /** @var AgentEvalSuiteRunJobsService $agentEvalSuiteRunJobsService */
        $agentEvalSuiteRunJobsService = DDDService::instance()->getService(AgentEvalSuiteRunJobsService::class);
        return $agentEvalSuiteRunJobsService;
    }
}
