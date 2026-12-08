<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatAddressedVerdict;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\UsageLogs\Enums\AIUsageInitiator;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentChatAddressedDecision;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentDecisions;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\Decisions\AgentDecisionCallsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * Decides whether a chat message that does not mention the agent is meant for it (plan 06, Flow 3): one cheap call of
 * the decision model ({@see ArgusAgentChatAddressedDecision}) over the recent transcript of the channel, corrections
 * included. Without an answer (breaker open, timeout, budget, an unusable answer) the fallback rule decides
 * ({@see AgentConnectionChatAddressedVerdict::fromFallbackRule()}). The call is billed to the writing person's account
 * in an envelope of its own.
 */
class AgentConnectionChatAddressedService extends Service
{
    /** @var int The most earlier messages of the channel the classifier reads */
    public const int TRANSCRIPT_MESSAGES = 12;

    /** @var string The site label of the call (logs, breaker reasons) */
    public const string SITE_LABEL = 'chatAddressed';

    public function decide(Account $authorAccount, string $channelName, AgentConnectionThreadMessages $recentMessages, AgentConnectionThreadMessage $newestMessage): AgentConnectionChatAddressedVerdict
    {
        $agentName = ArgusAIAgentConversation::findAgentPersonaNames()->agentName;
        $decision = ArgusAgentChatAddressedDecision::forMessage(
            $agentName,
            $channelName,
            static::buildTranscriptLines($recentMessages, $newestMessage, $agentName),
            static::buildLine($newestMessage, $agentName)
        );
        $decision->budgetAccount = $authorAccount;
        $outcome = $this->runDecision($decision, (int)$authorAccount->id);
        if (!$outcome->answered() || !$decision->decided || $decision->addressedProbability === null) {
            return AgentConnectionChatAddressedVerdict::fromFallbackRule((string)($newestMessage->text ?? ''), $agentName, $outcome->answered() ? 'unusable answer' : $outcome->outcome);
        }
        $verdict = AgentConnectionChatAddressedVerdict::fromProbabilities($decision->addressedProbability, $decision->correctionProbability);
        if (static::isStandingDown($recentMessages, $newestMessage, $agentName)) {
            $verdict->standDown();
        }
        return $verdict;
    }

    /**
     * Whether the agent keeps out of the exchange: the newest message that steers it (a mention, a message that names
     * it, a correction) is a correction, and the newest message itself does not name the agent. A mention never comes
     * here (it starts a turn before the classifier).
     */
    public static function isStandingDown(AgentConnectionThreadMessages $recentMessages, AgentConnectionThreadMessage $newestMessage, string $agentName): bool
    {
        if (AgentConnectionChatAddressedVerdict::namesAgent((string)($newestMessage->text ?? ''), $agentName)) {
            return false;
        }
        $steeringMarker = null;
        foreach ($recentMessages->getElements() as $recentMessage) {
            if ($newestMessage->externalMessageId !== null && $recentMessage->externalMessageId === $newestMessage->externalMessageId) {
                continue;
            }
            if ($recentMessage->marker === AgentConnectionThreadMessage::MARKER_CORRECTION || $recentMessage->marker === AgentConnectionThreadMessage::MARKER_MENTION) {
                $steeringMarker = $recentMessage->marker;
            } elseif ($recentMessage->authorExternalUserId !== null && AgentConnectionChatAddressedVerdict::namesAgent((string)($recentMessage->text ?? ''), $agentName)) {
                $steeringMarker = AgentConnectionThreadMessage::MARKER_MENTION;
            }
        }
        return $steeringMarker === AgentConnectionThreadMessage::MARKER_CORRECTION;
    }

    /** One decision call in its own envelope (the inbound worker has none) */
    protected function runDecision(ArgusAgentChatAddressedDecision $decision, int $authorAccountId): AgentDecisionCallOutcome
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        /** @var AgentDecisionCallsService $agentDecisionCallsService */
        $agentDecisionCallsService = DDDService::instance()->getService(AgentDecisionCallsService::class);
        $decisionModelSettings = AgentDecisionModelSettings::current();
        $envelope = $aIUsageEnvelopesService->openEnvelope($authorAccountId, AgentAIUsageScope::ENVELOPE_AI_CONVERSATION_TURN, AIUsageInitiator::MESSENGER);
        try {
            $outcome = $agentDecisionCallsService->runDecisionBatch(
                ArgusAgentDecisions::forChild($decision, static::SITE_LABEL),
                $decision,
                $decisionModelSettings->timeoutSeconds,
                $decisionModelSettings->breakerSeconds,
                static::SITE_LABEL
            );
            $agentDecisionCallsService->closeCircuitBreakerAfter($outcome, $decision->decided);
            return $outcome;
        } finally {
            $aIUsageEnvelopesService->closeEnvelope($envelope);
        }
    }

    /** @return string[] the messages before the newest, each `<author>: <text>` */
    public static function buildTranscriptLines(AgentConnectionThreadMessages $recentMessages, AgentConnectionThreadMessage $newestMessage, string $agentName): array
    {
        $transcriptLines = [];
        foreach ($recentMessages->getElements() as $recentMessage) {
            if ($newestMessage->externalMessageId !== null && $recentMessage->externalMessageId === $newestMessage->externalMessageId) {
                continue;
            }
            $transcriptLines[] = static::buildLine($recentMessage, $agentName);
        }
        return array_slice($transcriptLines, -static::TRANSCRIPT_MESSAGES);
    }

    public static function buildLine(AgentConnectionThreadMessage $agentConnectionThreadMessage, string $agentName): string
    {
        $author = $agentConnectionThreadMessage->authorExternalUserId === null
            ? $agentName . ' (the agent)'
            : ($agentConnectionThreadMessage->authorName ?? 'someone');
        $line = $author . ': ' . trim((string)($agentConnectionThreadMessage->text ?? ''));
        if ($agentConnectionThreadMessage->marker === AgentConnectionThreadMessage::MARKER_CORRECTION) {
            $line .= ' [told the agent it was not meant]';
        }
        return $line;
    }
}
