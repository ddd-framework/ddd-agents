<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use ReflectionClass;
use ReflectionMethod;

/**
 * Marks an #[MCPTool] method whose call may outlast the turn: in the agent loop the call runs in a worker of its own
 * (the background job kind `tool.call`, transport `ai_tool_call_jobs`). The turn waits at most the detach window
 * (`AI.backgroundJobs.detachWindowSeconds`, 30 s); a call that ends inside it is answered as any call. A call still
 * running after it is answered "Still running in the background as job #N …", the turn goes on, and the end arrives as
 * a notification followed by the full result as a tool result of the same tool
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService}).
 *
 * The gates of the executor (mandate, managed run, write after an untrusted read) run in the turn before the job
 * starts; a refusal stands in the call's row as always. A call that needs the owner's consent after an untrusted read
 * runs in the turn. A root conversation the admission of the background jobs admits detaches — a worker turn, and a
 * scheduled run up to its cap of jobs per run; elsewhere (a console or evaluation drive, a sub-agent, a recorded-run
 * comparison, a refused admission) the call runs in the turn as before. A tool of the admin audience writes its one
 * audit row in the half that ends the call (refusal of the gates, the body in the worker, a body that never ran).
 *
 * Declare it only when ALL of this holds for the tool (the contract test `MCPToolRunsAsBackgroundJobDeclarationsTest`
 * checks the first three; a conversation write in the worker throws
 * {@see \DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundToolCallWritesConversationException}):
 * - its effect is READ, or WRITE/DELETE of the tool's own records outside the conversation whose write a stop need not
 *   take back (a running call runs to its end after a stop, as in the turn);
 * - it is no meta tool, no WORKSPACE tool (the sandbox detaches itself) and does not ask for the owner's confirmation
 *   (#[MCPToolRequiresOwnerConfirmation]: its consent step decides in the tool body, which runs without the turn);
 * - it writes no row or state of the conversation (no widget, message, signal, working state, task plan, loaded
 *   capabilities), depends on no process-static state of the turn and starts no work whose message carries the
 *   conversation object;
 * - its result carries no image unless the host's image store has a shared tier (`AI.toolCallImageStore`).
 *
 * The limit of the work in the worker is `$limitSeconds` when given, else its #[MCPToolExecutionTimeout]; the job's
 * deadline is that limit plus 60 s. #[MCPToolExecutionTimeout] stays the limit where the call runs in the turn (a
 * console or evaluation drive, a refused admission), which must not hang for the worker's long limit.
 *
 *   #[MCPTool, MCPToolEffect(MCPToolEffect::READ), MCPToolRunsAsBackgroundJob('reads up to 20 files, writes nothing', limitSeconds: 900)]
 *   #[MCPToolExecutionTimeout(300)]
 *   public function readDocuments(...): ... {}
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class MCPToolRunsAsBackgroundJob
{
    /**
     * @param string $reason The rows and the state the author checked (what the tool reads and writes)
     * @param int|null $limitSeconds The limit of the call as a background job (the worker's alarm, the job's deadline
     *   less its grace, "(limit N s)"); null = the tool's #[MCPToolExecutionTimeout]. Capped by
     *   `AI.backgroundJobs.maxRunSeconds`; keep it below the tool worker's time limit
     */
    public function __construct(public string $reason = '', public ?int $limitSeconds = null)
    {
    }

    /**
     * What a declaration on `$reflectionMethod` breaks of the rules above that the code shows: an effect that is not
     * READ, WRITE or DELETE (none declared counts as a write the author never named), a meta tool, an owner
     * confirmation (its consent step decides in the body, without the turn), an image budget (a result with images
     * needs the host's shared image store; not admitted yet). Empty without the attribute or without a breach; an
     * application's contract test runs it over its own packages.
     *
     * @return string[] One line per breach
     */
    public static function findDeclarationViolations(ReflectionClass $packageReflectionClass, ReflectionMethod $reflectionMethod): array
    {
        if ($reflectionMethod->getAttributes(self::class) === []) {
            return [];
        }
        $toolLabel = $packageReflectionClass->getShortName() . '::' . $reflectionMethod->getName();
        $violations = [];
        $effectAttributes = $reflectionMethod->getAttributes(MCPToolEffect::class);
        $effect = $effectAttributes !== [] ? $effectAttributes[0]->newInstance()->effect : null;
        if (!in_array($effect, [MCPToolEffect::READ, MCPToolEffect::WRITE, MCPToolEffect::DELETE], true)) {
            $violations[] = $toolLabel . ': the effect must be READ, WRITE or DELETE (declared: ' . ($effect ?? 'none') . ')';
        }
        if (in_array($reflectionMethod->getName(), AIConversationMessage::META_TOOL_NAMES, true)) {
            $violations[] = $toolLabel . ': a meta tool never runs as a background job';
        }
        if ($reflectionMethod->getAttributes(MCPToolRequiresOwnerConfirmation::class) !== []
            || $packageReflectionClass->getAttributes(MCPToolRequiresOwnerConfirmation::class) !== []
        ) {
            $violations[] = $toolLabel . ': a tool that asks for the owner\'s confirmation never runs as a background job';
        }
        if ($reflectionMethod->getAttributes(MCPToolImageBudget::class) !== []
            || $packageReflectionClass->getAttributes(MCPToolImageBudget::class) !== []
        ) {
            $violations[] = $toolLabel . ': a tool with images does not run as a background job yet';
        }
        return $violations;
    }
}
