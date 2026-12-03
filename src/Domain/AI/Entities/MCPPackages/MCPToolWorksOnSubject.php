<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * Declares which record a WRITE or DELETE #[MCPTool] works on: the entity class of the record and the argument that
 * names it (an id, or a list of ids for a bulk action that changes exactly these records). After a call that ran
 * without an error the package binds the record to the conversation as WORKED
 * ({@see \DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubject}) and stamps it on the call
 * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$workedSubjects}); a call held for the owner's
 * consent binds it as a try. The class comes from the code, never from the model.
 *
 * Repeatable: a tool that changes rows of several records names each (a membership: the customer and the group).
 * Bound is always the record a person would open to ask "what did the agent do here?" — the customer of an order,
 * not the order. A record the tool knows only after it loaded a row is reported from the tool body
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::addWorkedSubject()}).
 *
 * Never on a read, a list, a search or a finder: they bind nothing (a declaration there is ignored by the writer and
 * reported by {@see MCPToolWorksOnSubjectDeclarations::findViolations()}). An application that binds the tool on its
 * own package class repeats the attribute there.
 *
 *   #[MCPTool, MCPToolEffect(MCPToolEffect::WRITE)]
 *   #[MCPToolWorksOnSubject(Order::class, argument: 'orderId')]
 *   public function cancelOrder(OrderCancelRequestDto $requestDto): OrderMcpResponseDto {}
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
readonly class MCPToolWorksOnSubject
{
    /**
     * @param string $subjectEntityClass the fully qualified entity class of the record
     * @param string $argument the name of the tool argument (a property of the request DTO) that holds the id or the list of ids
     */
    public function __construct(public string $subjectEntityClass, public string $argument)
    {
    }
}
