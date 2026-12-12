<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;
use ReflectionMethod;

/**
 * Opts an #[MCPTool] method — or a whole MCPPackage — out of the concurrent execution of the calls of one model
 * response (the fork-join of {@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService}). Every tool whose
 * declared effect is READ runs side by side BY DEFAULT ({@see isAdmittedByDefault()}); a READ tool that does one of the
 * things below declares this with the code and the concrete write or state. A WRITE tool stays out unless it declares
 * {@see MCPToolParallelSafe}.
 *
 * The child process of a call loads the conversation fresh, runs the tool, writes only its own call row and exits;
 * nothing it holds in memory reaches the parent. The codes:
 * - {@see CODE_WRITES_SHARED_ROW} W: writes a whole row another call may write, or persists on a read path;
 * - {@see CODE_WRITES_CONVERSATION} C: writes a conversation row or state (a widget, a message, a signal, the working
 *   state, the task plan, loaded capabilities, an owner's consent or permission card);
 * - {@see CODE_META_TOOL} M: a meta tool of the loop;
 * - {@see CODE_ATTACHES_IMAGES} I: attaches images to its result (a child cannot hand image bytes to the turn);
 * - {@see CODE_SHARED_SPACE_STATE} S: claims, warms or counts per-space or per-turn state a sibling could observe half-written;
 * - {@see CODE_DISPATCHES_WITH_MEMORY} D: dispatches work whose message carries the conversation object or the parent's memory;
 * - {@see CODE_PROCESS_STATIC_STATE} B: depends on process-static state the parent set during the turn;
 * - {@see CODE_OWNERS_SCREEN} U: pushes a request to the owner's live screen (the realtime channel) and waits for it.
 *
 *   #[MCPTool, MCPToolEffect(MCPToolEffect::READ), MCPToolNotParallelSafe(MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION, 'writes the file list widget')]
 *   public function showFiles(...): ... {}
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
readonly class MCPToolNotParallelSafe
{
    public const string CODE_WRITES_SHARED_ROW = 'W';

    public const string CODE_WRITES_CONVERSATION = 'C';

    public const string CODE_META_TOOL = 'M';

    public const string CODE_ATTACHES_IMAGES = 'I';

    public const string CODE_SHARED_SPACE_STATE = 'S';

    public const string CODE_DISPATCHES_WITH_MEMORY = 'D';

    public const string CODE_PROCESS_STATIC_STATE = 'B';

    public const string CODE_OWNERS_SCREEN = 'U';

    /** @var string[] Every code */
    public const array CODES = [
        self::CODE_WRITES_SHARED_ROW,
        self::CODE_WRITES_CONVERSATION,
        self::CODE_META_TOOL,
        self::CODE_ATTACHES_IMAGES,
        self::CODE_SHARED_SPACE_STATE,
        self::CODE_DISPATCHES_WITH_MEMORY,
        self::CODE_PROCESS_STATIC_STATE,
        self::CODE_OWNERS_SCREEN,
    ];

    /**
     * @param string $code One of {@see CODES}
     * @param string $reason The concrete write or state (the widget, the row, the counter)
     */
    public function __construct(public string $code, public string $reason = '')
    {
        if (!in_array($code, self::CODES, true)) {
            throw new InvalidArgumentException('MCPToolNotParallelSafe: unknown code "' . $code . '" (one of ' . implode(', ', self::CODES) . ').');
        }
    }

    /** Whether the method or its package opts out */
    public static function isDeclaredOn(ReflectionClass $packageReflectionClass, ReflectionMethod $reflectionMethod): bool
    {
        return $reflectionMethod->getAttributes(self::class) !== [] || $packageReflectionClass->getAttributes(self::class) !== [];
    }

    /**
     * Refuses a tool that declares both #[MCPToolParallelSafe] and this opt-out (on the method or its package, in any
     * mix): the admission reads the declarations as OR, so such a tool would fork although its author opted it out.
     * Called where the tool catalog is built ({@see MCPTool::createFromReflectionMethod()}).
     *
     * @throws LogicException the tool carries both declarations
     */
    public static function throwWhenDeclaredBesideParallelSafe(ReflectionClass $packageReflectionClass, ReflectionMethod $reflectionMethod): void
    {
        if (!self::isDeclaredOn($packageReflectionClass, $reflectionMethod)) {
            return;
        }
        if ($reflectionMethod->getAttributes(MCPToolParallelSafe::class) === [] && $packageReflectionClass->getAttributes(MCPToolParallelSafe::class) === []) {
            return;
        }
        throw new LogicException(sprintf(
            'The tool %s::%s declares both #[MCPToolParallelSafe] and #[MCPToolNotParallelSafe] (on the method or its package): '
            . 'keep the one that holds — a tool that opts out never runs side by side.',
            $packageReflectionClass->getName(),
            $reflectionMethod->getName()
        ));
    }

    /**
     * Whether the tool runs side by side with the other calls of one response without a declaration of its own: its
     * #[MCPToolEffect] is READ, it does not opt out, carries no #[MCPToolImageBudget] (a result with images) and does
     * not run as a background job. A host's contract test lists its READ tools with this and checks each.
     */
    public static function isAdmittedByDefault(ReflectionClass $packageReflectionClass, ReflectionMethod $reflectionMethod): bool
    {
        $effectAttributes = $reflectionMethod->getAttributes(MCPToolEffect::class);
        $effect = $effectAttributes !== [] ? $effectAttributes[0]->newInstance()->effect : null;
        return $effect === MCPToolEffect::READ
            && !self::isDeclaredOn($packageReflectionClass, $reflectionMethod)
            && $reflectionMethod->getAttributes(MCPToolImageBudget::class) === []
            && $packageReflectionClass->getAttributes(MCPToolImageBudget::class) === []
            && $reflectionMethod->getAttributes(MCPToolRunsAsBackgroundJob::class) === [];
    }
}
