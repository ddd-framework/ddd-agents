<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReferences;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * The states of a conversation's files for the reader ({@see AgentConversationFileStatesProvider}), and the single
 * switch of who sees the scan state, `AI.conversationFiles.scanStateForEveryReader`:
 *
 * - true (the default, {@see DEFAULT_SCAN_STATE_FOR_EVERY_READER}): every reader of the conversation sees the scan
 *   state of its files, also of a file outside the reader's drive rights (the provider reads ONLY the state for such a
 *   file: no node, no space, no reason); preview and download still follow the reader's own drive rights;
 * - false: the scan state follows preview and download, so a file the reader cannot see in the drive is listed with
 *   name and source only.
 *
 * Without a provider every file is answered without a state. A provider failure is logged and answered without
 * states; a config file that cannot be read throws.
 */
class AgentConversationFileStatesService extends Service
{
    /** The configuration key of the switch */
    public const string CONFIG_SCAN_STATE_FOR_EVERY_READER = 'AI.conversationFiles.scanStateForEveryReader';

    /** The most references one call asks for */
    public const int MAX_REFERENCES_PER_CALL = 500;

    /**
     * Everyone who may read the conversation sees the scan state of its files: the state is no content; preview and
     * download stay bound to the reader's drive rights. A host sets the key false to show a state only to readers with
     * drive rights.
     */
    public const bool DEFAULT_SCAN_STATE_FOR_EVERY_READER = true;

    /** @var iterable<AgentConversationFileStatesProvider> */
    protected iterable $agentConversationFileStatesProviders = [];

    /** @param iterable<AgentConversationFileStatesProvider> $agentConversationFileStatesProviders */
    #[Required]
    public function setAgentConversationFileStatesProviders(
        #[AutowireIterator(AgentConversationFileStatesProvider::TAG)]
        iterable $agentConversationFileStatesProviders
    ): void {
        $this->agentConversationFileStatesProviders = $agentConversationFileStatesProviders;
    }

    public function findProvider(): ?AgentConversationFileStatesProvider
    {
        foreach ($this->agentConversationFileStatesProviders as $agentConversationFileStatesProvider) {
            return $agentConversationFileStatesProvider;
        }
        return null;
    }

    /**
     * Whether every reader sees the scan state, also of a file outside the reader's drive rights (the switch), read
     * with `Config::getSetting()`: the application's value, else the package default
     * {@see DEFAULT_SCAN_STATE_FOR_EVERY_READER} for a missing key. A config file that cannot be read throws.
     */
    public function isScanStateShownToEveryReader(): bool
    {
        $settingValue = Config::getSetting(self::CONFIG_SCAN_STATE_FOR_EVERY_READER);
        return $settingValue === null ? self::DEFAULT_SCAN_STATE_FOR_EVERY_READER : (bool)$settingValue;
    }

    /**
     * The states of the given files for the signed-in reader, by reference key. A file outside the reader's drive
     * rights keeps no state unless {@see isScanStateShownToEveryReader()}.
     */
    public function findFileStates(AIConversation $conversation, AgentConversationFileReferences $agentConversationFileReferences): AgentConversationFileStates
    {
        $agentConversationFileStatesProvider = $this->findProvider();
        if ($agentConversationFileStatesProvider === null || $agentConversationFileReferences->count() === 0) {
            return new AgentConversationFileStates();
        }
        // outside the provider's try: a config file that cannot be read surfaces, it is no provider failure
        $isScanStateShownToEveryReader = $this->isScanStateShownToEveryReader();
        try {
            $references = $agentConversationFileReferences->count() > self::MAX_REFERENCES_PER_CALL
                ? $this->sliceReferences($agentConversationFileReferences)
                : $agentConversationFileReferences;
            $agentConversationFileStates = $agentConversationFileStatesProvider->findFileStates($conversation, $references, $isScanStateShownToEveryReader);
        } catch (Throwable $providerFailure) {
            DDDService::instance()->getLogger()->warning('[AgentConversationFileStates] states not read', [
                'aiConversationId' => $conversation->id ?? null,
                'reason' => $providerFailure::class . ': ' . mb_substr($providerFailure->getMessage(), 0, 200),
            ]);
            return new AgentConversationFileStates();
        }
        // a file outside the reader's drive rights keeps at most its scan state (switch on), never a node, a space or a
        // reason: no link and nothing of the file beyond what the list already shows
        foreach ($agentConversationFileStates->getElements() as $agentConversationFileState) {
            if ($agentConversationFileState->isVisibleToReader) {
                continue;
            }
            if (!$isScanStateShownToEveryReader) {
                $agentConversationFileState->state = null;
            }
            $agentConversationFileState->refusalReason = null;
            $agentConversationFileState->driveNodeId = null;
            $agentConversationFileState->driveSpaceId = null;
        }
        return $agentConversationFileStates;
    }

    protected function sliceReferences(AgentConversationFileReferences $agentConversationFileReferences): AgentConversationFileReferences
    {
        $slicedReferences = new AgentConversationFileReferences();
        foreach (array_slice($agentConversationFileReferences->getElements(), 0, self::MAX_REFERENCES_PER_CALL) as $agentConversationFileReference) {
            $slicedReferences->add($agentConversationFileReference);
        }
        return $slicedReferences;
    }
}
