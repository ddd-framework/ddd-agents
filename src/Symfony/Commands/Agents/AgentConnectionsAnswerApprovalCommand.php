<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Services\Connections\AgentConnectionApprovalRequestsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Answers an open approval request of AgentConnections from the console, the way a person answers it in the admin
 * (same checks, same execution of the approved step). For dev and test environments only: it refuses in any other
 * environment, so an approval in production always comes from a person in a channel.
 */
#[AsCommand(
    name: 'app:agent:connections:answer-approval',
    description: 'Dev/test only: answer an open AgentConnection approval request (APPROVE or REJECT) as an account.',
)]
class AgentConnectionsAnswerApprovalCommand extends AgentConsoleCommand
{
    public const array ALLOWED_ENVIRONMENTS = ['dev', 'test'];

    protected function configure(): void
    {
        $this->addOption('id', null, InputOption::VALUE_REQUIRED, 'The id of the approval request')
            ->addOption('answer', null, InputOption::VALUE_REQUIRED, 'APPROVE or REJECT', AgentConnectionApprovalRequest::OPTION_APPROVE)
            ->addOption('accountId', null, InputOption::VALUE_REQUIRED, 'The answering account (default: the account of the request)');
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $environment = DDDService::instance()->getKernel()->getEnvironment();
        if (!in_array($environment, static::ALLOWED_ENVIRONMENTS, true)) {
            $output->writeln(sprintf('Refused: only in %s (this is %s).', implode(' or ', static::ALLOWED_ENVIRONMENTS), $environment));
            return self::FAILURE;
        }
        $requestId = (int)$input->getOption('id');
        $answer = strtoupper((string)$input->getOption('answer'));
        if ($requestId <= 0 || !in_array($answer, [AgentConnectionApprovalRequest::OPTION_APPROVE, AgentConnectionApprovalRequest::OPTION_REJECT], true)) {
            $output->writeln('Needs --id=<request id> and --answer=APPROVE|REJECT.');
            return self::INVALID;
        }
        /** @var AgentConnectionApprovalRequestsService $approvalRequestsService */
        $approvalRequestsService = DDDService::instance()->getService(AgentConnectionApprovalRequestsService::class);
        $approvalRequest = $approvalRequestsService->findIgnoringRights($requestId);
        if (!$approvalRequest instanceof AgentConnectionApprovalRequest) {
            $output->writeln(sprintf('No approval request #%d.', $requestId));
            return self::FAILURE;
        }
        $answeringAccountId = $input->getOption('accountId') !== null ? (int)$input->getOption('accountId') : (int)$approvalRequest->accountId;
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $answeredRequest = $approvalRequestsService->answer($approvalRequest, $answer, $answeringAccountId, AgentConnectionApprovalRequest::ANSWERED_VIA_ADMIN);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $output->writeln(sprintf('Request #%d: %s (%s).', $requestId, $answeredRequest->status, $answeredRequest->summary));
        return self::SUCCESS;
    }
}
