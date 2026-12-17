<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\Drives\AgentFileTransferSlicesService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * One slice of a background `copyFiles` job ({@see AgentFileTransferSlicesService}): copies a few files of one target
 * folder with one store call, on behalf of the job's call (its conversation's account, its mounts), and prints its
 * result as ONE line `DDD_COPY_FILES_SLICE_RESULT:<json>` for the job's worker. Started by that worker, never by a
 * person; the slice arrives on the input as JSON `{"target": "<workspace path>", "targetFolderPath": "<folder in the
 * mount>", "sources": ["<path or reference>", …]}`. Exit 0 with the result line; 1 with a line `failed: <reason>` (a
 * job that no longer runs, an unreadable input, a failure of the store call).
 */
#[AsCommand(
    name: AgentFileTransferSlicesService::SLICE_COMMAND_NAME,
    description: 'Copies one slice of a background copyFiles job and prints its result (started by the job\'s worker).',
    hidden: true,
)]
class AgentCopyFilesSliceCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this->addArgument('agentBackgroundJobId', InputArgument::REQUIRED, 'The background job whose call the slice works for');
    }

    /**
     * Reads the slice from the input, copies it and prints the result line.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $agentBackgroundJobId = (int)$input->getArgument('agentBackgroundJobId');
        $sliceInput = $this->readSliceInput($input);
        if ($agentBackgroundJobId <= 0 || $sliceInput === null) {
            $output->writeln('failed: the job id or the slice on the input is missing');
            return Command::FAILURE;
        }
        try {
            /** @var AgentFileTransferSlicesService $agentFileTransferSlicesService */
            $agentFileTransferSlicesService = DDDService::instance()->getService(AgentFileTransferSlicesService::class);
            $agentDriveSaveResult = $agentFileTransferSlicesService->runSliceOfJob(
                $agentBackgroundJobId,
                (string)($sliceInput->target ?? ''),
                (string)($sliceInput->targetFolderPath ?? ''),
                array_values(array_map('strval', is_array($sliceInput->sources ?? null) ? $sliceInput->sources : []))
            );
        } catch (Throwable $sliceFailure) {
            $output->writeln('failed: ' . str_replace(["\r", "\n"], ' ', mb_substr($sliceFailure->getMessage(), 0, 300)));
            return Command::FAILURE;
        }
        $output->writeln(AgentFileTransferSlicesService::encodeSliceResultLine($agentDriveSaveResult));
        return Command::SUCCESS;
    }

    /** The slice the worker wrote on the input; null when it is missing or no JSON object */
    protected function readSliceInput(InputInterface $input): ?object
    {
        $inputStream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $inputStream ??= defined('STDIN') ? STDIN : null;
        if (!is_resource($inputStream)) {
            return null;
        }
        $inputJson = stream_get_contents($inputStream);
        $sliceInput = is_string($inputJson) && trim($inputJson) !== '' ? json_decode($inputJson, false) : null;
        return is_object($sliceInput) ? $sliceInput : null;
    }
}
