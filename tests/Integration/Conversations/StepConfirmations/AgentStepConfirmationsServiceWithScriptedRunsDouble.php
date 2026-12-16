<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use RuntimeException;
use Throwable;

/**
 * The step service on the real table, with the runs of the stored steps scripted (no executor), the signals and the
 * logged failures recorded instead of written, at most {@see MAXIMUM_STEPS_PER_BUNDLE} steps per bundle, and an
 * optional step that joins its bundle right before the list is claimed.
 */
class AgentStepConfirmationsServiceWithScriptedRunsDouble extends AgentStepConfirmationsService
{
    public const int MAXIMUM_STEPS_PER_BUNDLE = 3;

    /** @var int[] The ids of the steps run, in run order */
    public array $runStepIds = [];

    /** @var string[] The tool names whose run throws (a failure in our code) */
    public array $toolNamesThatThrow = [];

    /** @var string[] The tool names whose run answers with an error */
    public array $toolNamesThatFail = [];

    /** @var string[] */
    public array $signals = [];

    /** @var string[] The messages of the logged failures */
    public array $loggedFailures = [];

    /** @var int How many widgets the consent step showed */
    public int $shownWidgetCount = 0;

    /** @var int[] The ids of the steps whose widget was written, in order (a list's card: its head) */
    public array $shownWidgetStepIds = [];

    /** A step opened right before the list is claimed (it joins after the owner's read) */
    public ?AgentToolCallProvenance $provenanceToOpenBeforeClaim = null;

    public ?OwnerConsentRequest $requestToOpenBeforeClaim = null;

    public ?AIConversation $conversationToOpenBeforeClaim = null;

    public function claimAllOpenSteps(AgentStepConfirmations $agentStepConfirmations, string $newStatus, ?int $answeringAccountId): bool
    {
        if ($this->provenanceToOpenBeforeClaim !== null && $this->requestToOpenBeforeClaim !== null && $this->conversationToOpenBeforeClaim !== null) {
            $this->openForStep($this->provenanceToOpenBeforeClaim, $this->conversationToOpenBeforeClaim, $this->requestToOpenBeforeClaim);
            $this->provenanceToOpenBeforeClaim = null;
        }
        return parent::claimAllOpenSteps($agentStepConfirmations, $newStatus, $answeringAccountId);
    }

    protected function runStoredStep(AgentStepConfirmation $agentStepConfirmation, array $toolArguments, AgentToolCallProvenance $callProvenance): ToolResult
    {
        $this->runStepIds[] = (int)$agentStepConfirmation->id;
        $toolName = (string)$agentStepConfirmation->toolName;
        if (in_array($toolName, $this->toolNamesThatThrow, true)) {
            throw new RuntimeException('scripted failure of ' . $toolName);
        }
        if (in_array($toolName, $this->toolNamesThatFail, true)) {
            return new ToolResult('the folder exists already', true);
        }
        return new ToolResult('done: ' . ($toolArguments['name'] ?? $toolName), false);
    }

    public function showStepInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): bool
    {
        $this->shownWidgetCount++;
        $this->shownWidgetStepIds[] = (int)$agentStepConfirmation->id;
        return true;
    }

    public function showBundleHeadInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $bundleHead): bool
    {
        $this->shownWidgetCount++;
        $this->shownWidgetStepIds[] = (int)$bundleHead->id;
        return true;
    }

    protected function signalConversation(AgentStepConfirmation $agentStepConfirmation, string $signalText, bool $resumesConversation = true): void
    {
        $this->signals[] = $signalText;
    }

    protected function logBundleStepFailure(AgentStepConfirmation $bundleStep, Throwable $executionFailure): void
    {
        $this->loggedFailures[] = $executionFailure->getMessage();
    }

    protected function findAgentSpaceOfStep(AgentStepConfirmation $agentStepConfirmation): ?AgentSpace
    {
        return null;
    }

    protected function findConversationIgnoringRights(int $aiConversationId): ?AIConversation
    {
        return null;
    }

    /** The steps the turn start reads ({@see findOpenOrExpiredStepsOfConversation()}), as ids */
    public function findIdsOfStepsReadAtTurnStart(int $aiConversationId): array
    {
        $stepIds = [];
        foreach ($this->findOpenOrExpiredStepsOfConversation($aiConversationId)->getElements() as $agentStepConfirmation) {
            $stepIds[] = (int)$agentStepConfirmation->id;
        }
        return $stepIds;
    }
}
