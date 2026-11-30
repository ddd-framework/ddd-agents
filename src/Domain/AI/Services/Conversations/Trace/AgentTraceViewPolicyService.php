<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\Service;

/**
 * THE override point of who sees what of the turn trace: the trace view policy of one reader for one conversation
 * ({@see AgentTraceViewPolicy}: the highest level, the default level, whether the switch is shown). Every trace read
 * of the package asks it: the chat's trace routes ({@see \DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationTraceTrait}),
 * the conversation read the chat opens with ({@see \DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait},
 * field `traceViewPolicy`) and the inspection routes ({@see \DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsInspectTrait}).
 * The controller hooks `isAgentDebugAllowed()`, `findAllowedTraceDetailLevel()` and `findInspectTraceDetailLevel()`
 * are thin delegations to this service.
 *
 * An application replaces it by a same-path subclass (`App\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService`)
 * or a container definition, and overrides {@see self::findPolicyForReader()}:
 *
 *     public function findPolicyForReader(Account $reader, ?AIConversation $conversation, string $surface = self::SURFACE_CHAT): AgentTraceViewPolicy
 *     {
 *         return $reader->holdsTheDebugRightOfTheApplication()
 *             ? AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_STEPS)
 *             : AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_STEPS);
 *     }
 *
 * The default is the package's behaviour before the policy existed: the chat reads STEPS (no debug right in the
 * package), an inspector who passed the inspection gate reads DEBUG.
 */
class AgentTraceViewPolicyService extends Service
{
    /** @var string The chat of the conversation's owner: the trace routes and the conversation read */
    public const string SURFACE_CHAT = 'CHAT';

    /** @var string The inspection of agent conversations (an admin who passed the inspection gate) */
    public const string SURFACE_INSPECT = 'INSPECT';

    /**
     * The trace view policy of one reader for one conversation.
     *
     * @param Account $reader the signed-in account that reads
     * @param AIConversation|null $conversation the conversation read; null for a read that names none (the
     *     parameterless controller hooks)
     * @param string $surface one of the SURFACE_* constants: where the reader reads
     * @return AgentTraceViewPolicy
     */
    public function findPolicyForReader(Account $reader, ?AIConversation $conversation, string $surface = self::SURFACE_CHAT): AgentTraceViewPolicy
    {
        if ($surface === self::SURFACE_INSPECT) {
            return AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG);
        }
        return AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_STEPS);
    }

    /**
     * The trace view policy of a read without a signed-in account (an application whose access hook lets one through).
     *
     * @param AIConversation|null $conversation
     * @param string $surface one of the SURFACE_* constants
     * @return AgentTraceViewPolicy default: STEPS on every surface
     */
    public function findPolicyWithoutReader(?AIConversation $conversation, string $surface = self::SURFACE_CHAT): AgentTraceViewPolicy
    {
        return AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_STEPS);
    }

    /**
     * The trace view policy of the signed-in account ({@see AuthService::getAccount()}): the entry the controllers use.
     *
     * @param AIConversation|null $conversation the conversation read; null for a read that names none
     * @param string $surface one of the SURFACE_* constants
     * @return AgentTraceViewPolicy
     */
    public function findPolicyForSignedInReader(?AIConversation $conversation, string $surface = self::SURFACE_CHAT): AgentTraceViewPolicy
    {
        $reader = AuthService::instance()->getAccount();
        if (!$reader instanceof Account) {
            return $this->findPolicyWithoutReader($conversation, $surface);
        }
        return $this->findPolicyForReader($reader, $conversation, $surface);
    }
}
