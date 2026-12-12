<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the anchored spaces ({@see AgentSpaceAnchorsService}): per anchor its kind, the agent space, the account of a
 * personal space or the audience key of a shared one, and when it was created. Read-only; says why nothing is listed
 * while the table is missing. Lists the rows even while a kind is switched off (they stay, refused).
 *
 *   php bin/console app:agent:space-anchors:list
 *   php bin/console app:agent:space-anchors:list --format=json
 */
#[AsCommand(
    name: 'app:agent:space-anchors:list',
    description: 'List the anchored agent spaces (shared and personal) with their agent space ids; read-only.',
)]
class AgentSpaceAnchorsListCommand extends AgentConsoleCommand
{
    public const string OPTION_FORMAT = 'format';

    public const string FORMAT_TEXT = 'text';

    public const string FORMAT_JSON = 'json';

    protected function configure(): void
    {
        $this->addOption(static::OPTION_FORMAT, null, InputOption::VALUE_REQUIRED, 'text or json', static::FORMAT_TEXT);
    }

    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    /**
     * @return int `Command::SUCCESS`; `Command::INVALID` for an unknown format
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $outputFormat = (string)$input->getOption(static::OPTION_FORMAT);
        if (!in_array($outputFormat, [static::FORMAT_TEXT, static::FORMAT_JSON], true)) {
            $output->writeln("<error>--format must be text or json, not '$outputFormat'</error>");
            return Command::INVALID;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        $configuration = $agentSpaceAnchorsService->getConfiguration();
        $isTableAvailable = $agentSpaceAnchorsService->isAnchorTableAvailable();
        $listedAnchorRows = [];
        foreach ($agentSpaceAnchorsService->findAllAgentSpaceAnchors()->getElements() as $agentSpaceAnchor) {
            $listedAnchorRows[] = [
                'id' => (int)$agentSpaceAnchor->id,
                'kind' => $agentSpaceAnchor->findKind(),
                'agentSpaceId' => (int)$agentSpaceAnchor->agentSpaceId,
                'personalAccountId' => $agentSpaceAnchor->personalAccountId,
                'sharedAudienceKey' => $agentSpaceAnchor->sharedAudienceKey,
                'created' => $agentSpaceAnchor->getCreatedTime()?->format('Y-m-d H:i:s'),
            ];
        }
        if ($outputFormat === static::FORMAT_JSON) {
            $output->writeln((string)json_encode([
                'sharedEnabled' => $configuration->isSharedEnabled(),
                'personalEnabled' => $configuration->isPersonalEnabled(),
                'tableAvailable' => $isTableAvailable,
                'count' => count($listedAnchorRows),
                'agentSpaceAnchors' => $listedAnchorRows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return Command::SUCCESS;
        }
        $output->writeln(sprintf('Shared: %s, personal: %s', $configuration->isSharedEnabled() ? 'on' : 'off', $configuration->isPersonalEnabled() ? 'on' : 'off'));
        if (!$isTableAvailable) {
            $output->writeln('<comment>The table AgentSpaceAnchors does not exist yet.</comment>');
            return Command::SUCCESS;
        }
        $table = new Table($output);
        $table->setHeaders(['Anchor', 'Kind', 'Agent space', 'Account', 'Shared audience', 'Created']);
        foreach ($listedAnchorRows as $listedAnchorRow) {
            $table->addRow([$listedAnchorRow['id'], $listedAnchorRow['kind'] ?? '-', $listedAnchorRow['agentSpaceId'], $listedAnchorRow['personalAccountId'] ?? '-', $listedAnchorRow['sharedAudienceKey'] ?? '-', $listedAnchorRow['created'] ?? '-']);
        }
        $table->render();
        return Command::SUCCESS;
    }
}
