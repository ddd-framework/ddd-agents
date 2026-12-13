<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentApplicationWording;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The `delegate` meta-tool offered to the orchestrator: delegate a self-contained task to an isolated sub-agent
 * (a CHILD conversation). Its `skill_names` parameter (the skills the sub-agent preloads) is enum-constrained to the live catalog.
 * `toOpenAiToolSchema()` emits the OpenAI function-tool envelope — the wire shape lives here, not as a hand-built array in the loop.
 *
 * @phpstan-consistent-constructor
 */
class DelegateTool extends ValueObject implements AgentSeededPlanRefusingMetaTool
{
    public const string NAME = 'delegate';

    /** Neither a read nor a write for the stored-call readers. */
    public const ?string DECLARED_EFFECT = null;

    /** The skill catalog whose names constrain the preload `skill_names` enum. */
    protected AISkills $catalog;

    public function __construct()
    {
        parent::__construct();
        unset($this->objectType);
    }

    /** @var string[] the model tiers the host mapped (`AI.delegation.modelTiers`), the lowest first; empty = no `tier` argument */
    protected array $offeredModelTierNames = [];

    /** The facts about the tiers for this model ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService::buildModelTierFactsText()}); null = none. */
    protected ?string $modelTierFacts = null;

    /**
     * The rule of who does what, part of the description in every configuration: judgement stays with the conversation's
     * own model, execution of a clear and complete specification goes to a sub-agent — on the cheapest tier that does
     * it well where tiers are offered.
     */
    public const string DIVISION_OF_WORK_RULE = 'Judgement stays with you: what to make, its style, acceptance, the final look. '
        . 'Execution with a clear, complete specification (bulk text from a spec, a document built from known files, a format '
        . 'conversion, checking a list) can go to a sub-agent, started in the same step as the slow parts; cost is a valid '
        . 'reason for it. Delegate only when the work it saves outweighs a sub-agent\'s start.';

    /** The sentence of the rule that names the tiers, only when tiers are offered. */
    public const string TIER_RULE = 'Give such execution the cheapest `tier` that does it well; never a tier above yours.';

    public static function forCatalog(AISkills $catalog): static
    {
        $tool = new static();
        $tool->catalog = $catalog;
        return $tool;
    }

    /**
     * The tool with the host's model tiers: a `tier` argument (enum of the mapped tiers) and the facts about them in the
     * description. No tier names = unchanged.
     *
     * @param string[] $offeredModelTierNames
     */
    public function withModelTiers(array $offeredModelTierNames, ?string $modelTierFacts): static
    {
        $this->offeredModelTierNames = array_values($offeredModelTierNames);
        $this->modelTierFacts = $offeredModelTierNames === [] ? null : $modelTierFacts;
        return $this;
    }

    /**
     * In a seeded-plan purpose the platform runs the background work itself (the detections and
     * warm-ups of the purpose's tools, as mechanical children); a delegation of the model's own
     * costs a turn to read the results and a model call for work the platform has already covered. Only
     * the closing act's self-contained packages (what the handover step prepares) may be delegated.
     */
    public static function answerSeededPurposeRefusal(): AgentMetaToolCallAnswer
    {
        $agentApplicationWording = AgentApplicationWording::current();
        $backgroundWorkExamples = $agentApplicationWording->seededPlanBackgroundWorkExamples !== ''
            ? ' (' . $agentApplicationWording->seededPlanBackgroundWorkExamples . ')'
            : '';
        return AgentMetaToolCallAnswer::completed(
            'Not delegated: in this ' . $agentApplicationWording->seededPlanConversationName . ' the platform already runs the '
            . 'background work' . $backgroundWorkExamples . ' and the acts are your own mid-dialogue work. Continue with the '
            . 'next plan item yourself; delegate only a self-contained package of the closing act.'
        );
    }

    /**
     * A conversation that may delegate refuses the call under a purpose-seeded plan outside the closing act — with or
     * without a task plan ({@see answerSeededPurposeRefusal()}). The plan-rewrite refusal of {@see UpdateTaskPlanTool}
     * needs a plan; the two conditions differ.
     */
    public static function findSeededPlanRefusal(AgentSeededPlanPurposeFacts $agentSeededPlanPurposeFacts): ?AgentMetaToolCallAnswer
    {
        if ($agentSeededPlanPurposeFacts->conversationMayDelegate
            && $agentSeededPlanPurposeFacts->purposeSeedsItsTaskPlan
            && !$agentSeededPlanPurposeFacts->nextPlanItemIsInClosingAct
        ) {
            return self::answerSeededPurposeRefusal();
        }
        return null;
    }

    /**
     * The lines after the first item's answer on the row of a `parallelTasks` call: the sub-agents the further items
     * started, then the further items the model's guards refused (each with its item number in `parallelTasks`). Empty
     * without further items.
     */
    public static function buildParallelTasksAnswerTail(DelegationSubAgentRecords $furtherItemRecords): string
    {
        $startedNames = [];
        $refusedNames = [];
        $itemNumber = 1;
        foreach ($furtherItemRecords->getElements() as $furtherItemRecord) {
            $itemNumber++;
            if ($furtherItemRecord->isNotRun()) {
                $refusedNames[] = 'item ' . $itemNumber . ' (' . $furtherItemRecord->label . ')';
            } else {
                $startedNames[] = '#' . $furtherItemRecord->number . ' (' . $furtherItemRecord->label . ')';
            }
        }
        $tailSentences = [];
        if ($startedNames !== []) {
            $tailSentences[] = 'This call also started ' . implode(', ', $startedNames) . ' — one sub-agent per further item of '
                . '`parallelTasks`; their rows follow. Each ends with its own notification; none of their results has arrived yet.';
        }
        if ($refusedNames !== []) {
            $tailSentences[] = 'NOT started: ' . implode(', ', $refusedNames)
                . (count($refusedNames) === 1 ? ' — its row carries the reason.' : ' — their rows carry the reason.');
        }
        return $tailSentences === [] ? '' : "\n" . implode(' ', $tailSentences);
    }

    /** Nothing for the loop to do after this tool's call. */
    public static function afterStep(ToolCall $toolCall): ?AgentAfterStepRequest
    {
        return null;
    }

    /** No work request: the tool answers its call itself (`delegate` still spawns through the loop). */
    public static function workRequest(ToolCall $toolCall): ?AgentToolCallWorkRequest
    {
        return null;
    }

    public function getToolName(): string
    {
        return self::NAME;
    }

    /**
     * The OpenAI function-tool envelope: ONE call starts ONE sub-agent — an agent task (`task` +
     * `skill_names`) or one call of an offered tool (`toolName` + `toolArguments`, the arguments as a JSON object text so
     * every provider of the catalog accepts the schema). `parallelTasks` starts one sub-agent per item, each item with
     * the properties of one task ({@see buildTaskProperties()}).
     *
     * @return array<string, mixed>
     */
    public function toOpenAiToolSchema(): array
    {
        $names = [];
        foreach ($this->catalog->getElements() as $skill) {
            $names[] = $skill->name;
        }
        $taskProperties = $this->buildTaskProperties($names);

        return [
            'type' => 'function',
            'function' => [
                'name' => self::NAME,
                'description' => 'Start a sub-agent for ONE self-contained task, or several at once: ONE call whose '
                    . '`parallelTasks` holds one item per sub-agent. A sub-agent cannot see this conversation (put everything it '
                    . 'needs in its task), cannot delegate and returns only its result. It takes EITHER `task` + `skill_names` '
                    . '(agent work) OR `toolName` + `toolArguments` (one call of a tool offered to you, run in the background). '
                    . 'A tool that fans out by itself (a picture set: `generateImageSet`) is called directly, never through delegate. '
                    . 'The call answers at once with each sub-agent\'s number (#N); each result arrives later as its own '
                    . 'notification. Meanwhile do the work that does not need them, or answer with what you have and say in one '
                    . 'sentence what is still running — never an empty answer, never a result that has not arrived. For parallel '
                    . 'or long work; a quick lookup, a dependent step or data you need raw is faster inline. '
                    . self::DIVISION_OF_WORK_RULE
                    . ($this->offeredModelTierNames !== [] ? ' ' . self::TIER_RULE : '')
                    . ($this->modelTierFacts !== null && $this->modelTierFacts !== '' ? "\n" . $this->modelTierFacts : ''),
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        DelegateToolArguments::PARALLEL_TASKS_ARGUMENT => [
                            'type' => 'array',
                            'description' => 'Several sub-agents in this ONE call, one self-contained item each (the same '
                                . 'properties as one task; `skill_names` from the top-level list). With it, the top-level task '
                                . 'properties are not read.',
                            'items' => [
                                'type' => 'object',
                                'properties' => $this->buildTaskProperties([]),
                            ],
                        ],
                    ] + $taskProperties,
                    'required' => [],
                ],
            ],
        ];
    }

    /**
     * The properties of one task — the call's own and each item's of `parallelTasks`. The skill enum rides the call's
     * own `skill_names` only (`$names` empty: an item's `skill_names` names the same skills without repeating the enum).
     *
     * @param string[] $names the skill names of the catalog
     * @return array<string, mixed>
     */
    protected function buildTaskProperties(array $names): array
    {
        $skillNamesItems = $names === [] ? ['type' => 'string'] : ['type' => 'string', 'enum' => $names];
        return [
            'label' => [
                'type' => 'string',
                'description' => 'A short name, at most 40 characters.',
            ],
            'task' => [
                'type' => 'string',
                'description' => 'The self-contained task, with all context it needs.',
            ],
            'skill_names' => [
                'type' => 'array',
                'items' => $skillNamesItems,
                'description' => 'The skills the sub-agent preloads; it starts with none of yours.',
            ],
            'toolName' => [
                'type' => 'string',
                'description' => 'Instead of a task: the ONE tool to call (offered to you now).',
            ],
            'toolArguments' => [
                'type' => 'string',
                'description' => 'With toolName: its arguments as a JSON object text, e.g. {"url": "https://example.com"}.',
            ],
        ] + $this->buildModelTierProperty();
    }

    /**
     * The `tier` property of one task — only when the host mapped tiers (an agent task's model; a tool run has none).
     *
     * @return array<string, mixed>
     */
    protected function buildModelTierProperty(): array
    {
        if ($this->offeredModelTierNames === []) {
            return [];
        }
        return [
            DelegateToolArguments::MODEL_TIER_ARGUMENT => [
                'type' => 'string',
                'enum' => $this->offeredModelTierNames,
                'description' => 'With task: the model tier of the sub-agent (see the tiers above); without it, the default.',
            ],
            DelegateToolArguments::FINAL_CHECK_ARGUMENT => [
                'type' => 'boolean',
                'description' => 'With task: true for the final check of produced work (look at every page and picture against '
                    . 'the request). Such a sub-agent may run on a tier above yours (default: the highest); fix what it finds.',
            ],
        ];
    }
}
