<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSet;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\UsageLogs\Enums\AIUsageInitiator;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A helper runner of a picture set ({@see AgentToolRunSetsService::startHelperRunnersOfSet()}): claims items of the
 * set, starts their provider calls and drives their turns beside the set run's worker, then writes how many turns it
 * drove and the contact-sheet tiles of its pictures to the result file the set run reads
 * ({@see AgentToolRunSetsService::runToolRunSetAsHelperRunner()}). Started by the set run, never by a person.
 *
 * It works like the turn worker that started it: as the account of the worker's message (`--account`), inside a turn
 * envelope of its own (initiator Messenger), with the entity rights of that account.
 */
#[AsCommand(
    name: AgentToolRunSetsService::HELPER_RUNNER_COMMAND_NAME,
    description: 'Helper runner of a picture set: drives item turns of the set beside the set run (started by the set run).',
    hidden: true,
)]
class AgentRunToolRunSetCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('parentConversationId', InputArgument::REQUIRED, 'The conversation that holds the set\'s delegate rows')
            ->addArgument('producingToolCallId', InputArgument::REQUIRED, 'The id of the tool call that started the set')
            ->addArgument('itemToolName', InputArgument::REQUIRED, 'The tool every item runs')
            ->addOption('max-held-items', null, InputOption::VALUE_REQUIRED, 'The items this runner holds at most at once', '1')
            ->addOption('result-file', null, InputOption::VALUE_REQUIRED, 'The file the runner writes its result to (in the system\'s temporary directory)')
            ->addOption('account', null, InputOption::VALUE_REQUIRED, 'The account of the set run\'s worker message');
    }

    /**
     * Drives the runner's share of the set's item turns; 0 when it ran (also with no item left to claim).
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        set_time_limit(AgentToolRunSetsService::HELPER_RUNNER_TIMEOUT_SECONDS);
        DDDService::instance()->raiseMemoryLimitToAtLeast('1024M');
        $parentConversationId = (int)$input->getArgument('parentConversationId');
        $producingToolCallId = trim((string)$input->getArgument('producingToolCallId'));
        $resultFilePath = (string)$input->getOption('result-file');
        if ($parentConversationId <= 0 || $producingToolCallId === '' || $resultFilePath === '') {
            $output->writeln('<error>parentConversationId, producingToolCallId and --result-file are required.</error>');
            return Command::FAILURE;
        }
        $accountId = (int)$input->getOption('account');
        if ($accountId > 0) {
            AuthService::instance()->setAccountId($accountId);
        }
        $usageEnvelopeContext = $this->openUsageEnvelope($accountId > 0 ? $accountId : null, AgentAIUsageScope::ENVELOPE_AI_CONVERSATION_TURN, AIUsageInitiator::MESSENGER);
        try {
            /** @var AgentToolRunSetsService $agentToolRunSetsService */
            $agentToolRunSetsService = DDDService::instance()->getService(AgentToolRunSetsService::class);
            $drivenItemCount = $agentToolRunSetsService->runToolRunSetAsHelperRunner(
                new AgentToolRunSet($parentConversationId, $producingToolCallId, (string)$input->getArgument('itemToolName')),
                max(1, (int)$input->getOption('max-held-items')),
                $resultFilePath
            );
        } finally {
            $this->closeUsageEnvelope($usageEnvelopeContext);
        }
        $output->writeln(json_encode(['drivenItems' => $drivenItemCount], JSON_THROW_ON_ERROR));
        return Command::SUCCESS;
    }
}
