<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbounds;
use DDD\Domain\AI\Services\Connections\AgentConnectionDroppedInboundsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The recent inbound events that no worker got, newest first, each with its level: `warning` for a drop that may have
 * been a person's message (a channel message, a mention, a message a person posted through another app, an event of a
 * workspace without a system connection), `debug` for the rest (a bot's or the agent's own message, a housekeeping
 * subtype). Per drop: when, why, which event type and subtype, which workspace and app, who posted it (a bot id, the
 * app it was posted through, whether that is the agent's app, whether it names a user and whether that user is the
 * agent's bot user; never the user's id), how it arrived, the stage, and the keys the system connection was looked up by.
 * Read-only; for a person without access to the logs. The list is kept by {@see AgentConnectionDroppedInboundsService}
 * in the cache of the connections' locks and counters; with APCu the console sees only its own process's drops (a
 * note says so).
 *
 *   php bin/console app:agent:connections:inbound-drops --limit=20
 *   php bin/console app:agent:connections:inbound-drops --level=warning
 *   php bin/console app:agent:connections:inbound-drops --format=json
 */
#[AsCommand(
    name: 'app:agent:connections:inbound-drops',
    description: 'Show the recent inbound events (Slack) that no worker got, warnings (maybe a person\'s message) and debug drops; read-only, no message text.',
)]
class AgentConnectionsInboundDropsCommand extends AgentConsoleCommand
{
    public const string OPTION_LIMIT = 'limit';

    public const string OPTION_FORMAT = 'format';

    public const string OPTION_LEVEL = 'level';

    public const string LEVEL_ALL = 'all';

    public const string FORMAT_TEXT = 'text';

    public const string FORMAT_JSON = 'json';

    public const int DEFAULT_LIMIT = 20;

    protected function configure(): void
    {
        $this
            ->addOption(static::OPTION_LIMIT, null, InputOption::VALUE_REQUIRED, 'How many drops, newest first (1 to ' . AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS . ')', (string)static::DEFAULT_LIMIT)
            ->addOption(static::OPTION_FORMAT, null, InputOption::VALUE_REQUIRED, 'text or json', static::FORMAT_TEXT)
            ->addOption(static::OPTION_LEVEL, null, InputOption::VALUE_REQUIRED, 'warning, debug or all', static::LEVEL_ALL);
    }

    /**
     * Prints the recent drops.
     *
     * @return int `Command::SUCCESS`; `Command::INVALID` for an unknown format or level, or a limit that is no positive number
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $outputFormat = (string)$input->getOption(static::OPTION_FORMAT);
        if (!in_array($outputFormat, [static::FORMAT_TEXT, static::FORMAT_JSON], true)) {
            $output->writeln("<error>--format must be text or json, not '$outputFormat'</error>");
            return Command::INVALID;
        }
        $limitOption = (string)$input->getOption(static::OPTION_LIMIT);
        if (!ctype_digit($limitOption) || (int)$limitOption < 1) {
            $output->writeln("<error>--limit must be a positive number, not '$limitOption'</error>");
            return Command::INVALID;
        }
        $levelOption = (string)$input->getOption(static::OPTION_LEVEL);
        if (!in_array($levelOption, [AgentConnectionDroppedInbound::LEVEL_WARNING, AgentConnectionDroppedInbound::LEVEL_DEBUG, static::LEVEL_ALL], true)) {
            $output->writeln("<error>--level must be warning, debug or all, not '$levelOption'</error>");
            return Command::INVALID;
        }
        $agentConnectionDroppedInboundsService = $this->getAgentConnectionDroppedInboundsService();
        $agentConnectionDroppedInbounds = $agentConnectionDroppedInboundsService->findRecentDroppedInbounds((int)$limitOption, $levelOption !== static::LEVEL_ALL ? $levelOption : null);
        if ($outputFormat === static::FORMAT_JSON) {
            $output->writeln((string)json_encode($this->buildJsonDocument($agentConnectionDroppedInboundsService, $agentConnectionDroppedInbounds), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return Command::SUCCESS;
        }
        $this->printDropsAsText($agentConnectionDroppedInboundsService, $agentConnectionDroppedInbounds, $output);
        return Command::SUCCESS;
    }

    /**
     * `cacheGroup`, `cacheBackend`, `sharedWithWebProcesses`, `count`, `drops` (each a stored drop document, with
     * `level`, `hasBotId`, `appId`, `hasUser`, `isOwnApp`, `isOwnBotUser`, `subtype`)
     *
     * @return array<string, mixed>
     */
    protected function buildJsonDocument(AgentConnectionDroppedInboundsService $agentConnectionDroppedInboundsService, AgentConnectionDroppedInbounds $agentConnectionDroppedInbounds): array
    {
        $drops = [];
        foreach ($agentConnectionDroppedInbounds->getElements() as $agentConnectionDroppedInbound) {
            $drops[] = $agentConnectionDroppedInbound->toStoredArray();
        }
        return [
            'cacheGroup' => $agentConnectionDroppedInboundsService->findCacheGroup(),
            'cacheBackend' => $agentConnectionDroppedInboundsService->describeCacheBackend(),
            'sharedWithWebProcesses' => $agentConnectionDroppedInboundsService->isCacheSharedWithWebProcesses(),
            'count' => count($drops),
            'drops' => $drops,
        ];
    }

    protected function printDropsAsText(AgentConnectionDroppedInboundsService $agentConnectionDroppedInboundsService, AgentConnectionDroppedInbounds $agentConnectionDroppedInbounds, OutputInterface $output): void
    {
        $output->writeln('Cache: ' . ($agentConnectionDroppedInboundsService->findCacheGroup() ?? 'default group') . ' (' . $agentConnectionDroppedInboundsService->describeCacheBackend() . ')');
        if (!$agentConnectionDroppedInboundsService->isCacheSharedWithWebProcesses()) {
            $output->writeln('<comment>This cache is kept per process family: drops of the web server (Events API) are not visible here. Set AI.agentConnections.lockCacheGroup or configure the redis cache group.</comment>');
        }
        if ($agentConnectionDroppedInbounds->count() === 0) {
            $output->writeln('No dropped inbound events kept.');
            return;
        }
        $table = new Table($output);
        $table->setHeaders(['dropped at', 'level', 'reason', 'event', 'subtype', 'workspace', 'app', 'posted by', 'mode (configured)', 'stage (config)', 'looked up by', 'stage connections']);
        foreach ($agentConnectionDroppedInbounds->getElements() as $agentConnectionDroppedInbound) {
            $table->addRow($this->buildTableRow($agentConnectionDroppedInbound));
        }
        $table->render();
    }

    /** @return string[] the cells of one drop */
    protected function buildTableRow(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): array
    {
        $storedDrop = $agentConnectionDroppedInbound->toStoredArray();
        return [
            (string)($storedDrop['droppedAt'] ?? '-'),
            (string)$storedDrop['level'],
            $storedDrop['reason'] . ($storedDrop['ignoredReason'] !== null ? ' (' . $storedDrop['ignoredReason'] . ')' : ''),
            $storedDrop['eventType'] !== '' ? (string)$storedDrop['eventType'] : '-',
            (string)($storedDrop['eventSubtype'] ?? $storedDrop['subtype'] ?? '-'),
            (string)($storedDrop['externalAccountId'] ?? '-'),
            (string)($storedDrop['providerAppId'] ?? '-'),
            $this->describePostedBy($storedDrop),
            ($storedDrop['inboundMode'] ?? '-') . ' (' . ($storedDrop['configuredInboundMode'] ?? '-') . ')',
            ($storedDrop['stage'] ?? '-') . ' (' . ($storedDrop['configStage'] ?? '-') . ')',
            $storedDrop['lookupKeys'] !== [] ? implode(', ', $storedDrop['lookupKeys']) : '-',
            $storedDrop['lookupKeys'] !== [] ? ($storedDrop['candidateExternalAccountIds'] !== [] ? implode(', ', $storedDrop['candidateExternalAccountIds']) : 'none') : '-',
        ];
    }

    /**
     * Who posted the event, without naming the author: `bot_id`, the app it was posted through (`own app` or `app A9`),
     * `own bot user`, `a user` or `no user` (e.g. `bot_id, app A9, a user`: a person through another app)
     *
     * @param array<string, mixed> $storedDrop
     */
    protected function describePostedBy(array $storedDrop): string
    {
        $postedByParts = [];
        if ($storedDrop['hasBotId'] === true) {
            $postedByParts[] = 'bot_id';
        }
        if ($storedDrop['isOwnApp'] === true) {
            $postedByParts[] = 'own app';
        } elseif ($storedDrop['appId'] !== null) {
            $postedByParts[] = 'app ' . $storedDrop['appId'];
        }
        if ($storedDrop['isOwnBotUser'] === true) {
            $postedByParts[] = 'own bot user';
        } else {
            $postedByParts[] = $storedDrop['hasUser'] === true ? 'a user' : 'no user';
        }
        return implode(', ', $postedByParts);
    }

    protected function getAgentConnectionDroppedInboundsService(): AgentConnectionDroppedInboundsService
    {
        /** @var AgentConnectionDroppedInboundsService $agentConnectionDroppedInboundsService */
        $agentConnectionDroppedInboundsService = DDDService::instance()->getService(AgentConnectionDroppedInboundsService::class);
        return $agentConnectionDroppedInboundsService;
    }
}
