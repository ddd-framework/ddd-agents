<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces\Billing;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\ModelCalls\AIModelCall;
use DDD\Domain\AI\Entities\Prompts\AIPrompt;
use DDD\Domain\AI\Repo\Argus\Conversations\Agent\ArgusAgentActivityLines;
use DDD\Domain\AI\Repo\Argus\Conversations\Agent\ArgusAgentAdvisorConsultation;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIConversationCompaction;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIConversationSummary;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * Who pays a model call made for a conversation. A personal or team space names no billing entity; the summary, the
 * compaction and the advisor consultation then billed nobody, and a host's budget gate refused the call ("AI Budget
 * calculations are not possible without an Account set": no title, no summary). Every such call now bills through
 * {@see AgentSpacesService::billModelCallToConversation()}: the billing entity and its account, else the
 * conversation's account — also when the entity names no account.
 */
class ConversationModelCallBillingTest extends UnitTestCase
{
    protected const int CONVERSATION_ACCOUNT_ID = 41;

    protected const int BILLING_ENTITY_ACCOUNT_ID = 42;

    public function testTheSummaryOfAConversationInAPersonalOrTeamSpaceBillsTheConversationsAccount(): void
    {
        foreach (['personal' => new AgentSpace(), 'team' => $this->buildSpaceWithBillingEntity(null)] as $spaceKind => $agentSpace) {
            $conversation = $this->buildConversationInSpace($agentSpace);
            $argusAIConversationSummary = ArgusAIConversationSummary::newInstance();
            $argusAIConversationSummary->setParent($conversation);
            $argusAIConversationSummary->setAIPrompt(new AIPrompt());
            $argusAIConversationSummary->getAIPromptWithParametersApplied();

            $this->assertBudgetGatePasses($argusAIConversationSummary, self::CONVERSATION_ACCOUNT_ID, $spaceKind);
        }
    }

    public function testTheCompactionOfAConversationInAPersonalOrTeamSpaceBillsTheConversationsAccount(): void
    {
        foreach (['personal' => new AgentSpace(), 'team' => $this->buildSpaceWithBillingEntity(null)] as $spaceKind => $agentSpace) {
            $argusAIConversationCompaction = ArgusAIConversationCompaction::newInstance();
            $parentConversation = $this->buildConversationInSpace($agentSpace);
            $argusAIConversationCompaction->setParent($parentConversation);
            $argusAIConversationCompaction->setAIPrompt(new AIPrompt());
            $argusAIConversationCompaction->getAIPromptWithParametersApplied();

            $this->assertBudgetGatePasses($argusAIConversationCompaction, self::CONVERSATION_ACCOUNT_ID, $spaceKind);
        }
    }

    public function testTheAdvisorConsultationOfAConversationInAPersonalOrTeamSpaceBillsTheConversationsAccount(): void
    {
        foreach (['personal' => new AgentSpace(), 'team' => $this->buildSpaceWithBillingEntity(null)] as $spaceKind => $agentSpace) {
            $argusAgentAdvisorConsultation = ArgusAgentAdvisorConsultation::newInstance();
            $billConsultationLikeConversation = new ReflectionMethod(AgentAdvisorConsultationsService::class, 'billConsultationLikeConversation');
            $billConsultationLikeConversation->invoke(
                DDDService::instance()->getService(AgentAdvisorConsultationsService::class),
                $argusAgentAdvisorConsultation,
                $this->buildConversationInSpace($agentSpace)
            );

            $this->assertBudgetGatePasses($argusAgentAdvisorConsultation, self::CONVERSATION_ACCOUNT_ID, $spaceKind);
        }
    }

    public function testABillingEntityWithAnAccountBillsThatAccountWithTheEntity(): void
    {
        $billingEntity = new BillingEntityWithAccountDouble();
        $billingEntity->accountOfTest = $this->buildAccount(self::BILLING_ENTITY_ACCOUNT_ID);
        $argusAIConversationSummary = ArgusAIConversationSummary::newInstance();
        $parentConversation = $this->buildConversationInSpace($this->buildSpaceWithBillingEntity($billingEntity));
        $argusAIConversationSummary->setParent($parentConversation);
        $argusAIConversationSummary->setAIPrompt(new AIPrompt());
        $argusAIConversationSummary->getAIPromptWithParametersApplied();

        $this->assertBudgetGatePasses($argusAIConversationSummary, self::BILLING_ENTITY_ACCOUNT_ID, 'entity with account');
        self::assertSame($billingEntity, $argusAIConversationSummary->getEntityWithinAccountBilledForAICosts());
    }

    public function testABillingEntityWithoutAnAccountBillsTheConversationsAccountWithTheEntity(): void
    {
        $billingEntity = new AgentSpace();
        $argusAIConversationCompaction = ArgusAIConversationCompaction::newInstance();
        $parentConversation = $this->buildConversationInSpace($this->buildSpaceWithBillingEntity($billingEntity));
        $argusAIConversationCompaction->setParent($parentConversation);
        $argusAIConversationCompaction->setAIPrompt(new AIPrompt());
        $argusAIConversationCompaction->getAIPromptWithParametersApplied();

        $this->assertBudgetGatePasses($argusAIConversationCompaction, self::CONVERSATION_ACCOUNT_ID, 'entity without account');
        self::assertSame($billingEntity, $argusAIConversationCompaction->getEntityWithinAccountBilledForAICosts());
    }

    public function testACallHoldingOnlyABillingEntityFallsBackToItsBudgetAccount(): void
    {
        $argusAgentActivityLines = ArgusAgentActivityLines::newInstance();
        $argusAgentActivityLines->billingEntity = null;
        $argusAgentActivityLines->budgetAccount = $this->buildAccount(self::CONVERSATION_ACCOUNT_ID);
        $argusAgentActivityLines->setAIPrompt(new AIPrompt());
        $argusAgentActivityLines->getAIPromptWithParametersApplied();

        $this->assertBudgetGatePasses($argusAgentActivityLines, self::CONVERSATION_ACCOUNT_ID, 'activity lines');
    }

    public function testWithoutEntityAndAccountTheFakeGateRefusesTheCall(): void
    {
        $argusAIConversationSummary = ArgusAIConversationSummary::newInstance();
        $this->expectException(InternalErrorException::class);
        $this->refuseModelCallWithoutBilledAccount($argusAIConversationSummary);
    }

    /** The budget gate of a host: refuses a call without a billed account, as the reporting host's gate does. */
    protected function refuseModelCallWithoutBilledAccount(object $argusModelCall): AIModelCall
    {
        $buildAIModelCall = new ReflectionMethod($argusModelCall, 'buildAIModelCall');
        /** @var AIModelCall $aiModelCall */
        $aiModelCall = $buildAIModelCall->invoke($argusModelCall);
        if ($aiModelCall->accountBilledForAICosts === null) {
            throw new InternalErrorException('AI Budget calculations are not possible without an Account set');
        }
        return $aiModelCall;
    }

    protected function assertBudgetGatePasses(object $argusModelCall, int $expectedAccountId, string $case): void
    {
        $aiModelCall = $this->refuseModelCallWithoutBilledAccount($argusModelCall);
        self::assertSame($expectedAccountId, (int)$aiModelCall->accountBilledForAICosts->id, $case);
    }

    protected function buildConversationInSpace(AgentSpace $agentSpace): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->account = $this->buildAccount(self::CONVERSATION_ACCOUNT_ID);
        $conversation->agentSpace = $agentSpace;
        return $conversation;
    }

    protected function buildSpaceWithBillingEntity(?AgentSpace $billingEntity): AgentSpaceWithBillingEntityDouble
    {
        $agentSpace = new AgentSpaceWithBillingEntityDouble();
        $agentSpace->billingEntityOfTest = $billingEntity;
        return $agentSpace;
    }

    protected function buildAccount(int $accountId): Account
    {
        $account = new Account();
        $account->id = $accountId;
        return $account;
    }
}
