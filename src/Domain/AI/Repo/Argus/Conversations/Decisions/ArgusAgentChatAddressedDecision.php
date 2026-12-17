<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Conversations\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Prompts\AgentAIPromptNames;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Traits\ArgusAILanguageModelTrait;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;

/**
 * The chat-addressed decision: a message in a chat channel the agent reads (a Slack channel in WATCH or ALWAYS) that
 * does not mention it — is it meant for the agent? Read over the recent transcript of the channel: who wrote what,
 * the agent's own posts, earlier corrections ("das war nicht für dich").
 *
 * Two `noul`: {@see QUESTION_ADDRESSED} (the message is meant for the agent) and {@see QUESTION_CORRECTION} (the
 * message tells the agent that something was not meant for it). The caller maps the probability to SURE / UNSURE / NO
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionChatAddressedService}); a failed call falls back to a rule
 * on the text (fail quiet: a message without the agent's name is read silently).
 *
 * Transport, gates, cost booking and outage behaviour: {@see ArgusAgentDecisionTrait}.
 *
 * @phpstan-consistent-constructor
 */
#[ArgusLoad(
    loadEndpoint: 'POST:https://openrouter.ai/api/v1/systemone',
    cacheLevel: ArgusCache::CACHELEVEL_NONE,
    cacheTtl: ArgusCache::CACHELEVEL_NONE,
    timeout: 2.0
)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::DEFAULT_DECISION_MODEL,
    modelNameSettingPath: AgentDecisionModelSettings::MODEL_SETTING_PATH,
    defaultAIPromptName: AgentAIPromptNames::APP_AI_AGENT_CHAT_ADDRESSED_DECISION,
    aiUsageScope: AgentAIUsageScope::AI_AGENT_DECIDE_TURN,
    enforceBudget: true,
)]
class ArgusAgentChatAddressedDecision extends ValueObject
{
    use ArgusTrait;
    use ArgusAILanguageModelTrait, ArgusAgentDecisionTrait {
        ArgusAgentDecisionTrait::getLoadPayloadInternal insteadof ArgusAILanguageModelTrait;
        ArgusAgentDecisionTrait::handleLoadResponseInternal insteadof ArgusAILanguageModelTrait;
    }

    public const string QUESTION_ADDRESSED = 'newest_message_is_meant_for_the_agent';
    public const string QUESTION_CORRECTION = 'newest_message_says_a_message_was_not_meant_for_the_agent';

    public const string STATE_AGENT_NAME = 'agent_name';
    public const string STATE_CHANNEL = 'channel';
    public const string STATE_TRANSCRIPT = 'transcript';
    public const string STATE_NEWEST_MESSAGE = 'newest_message';

    /** @var int The most characters of one transcript line the decision reads */
    public const int MAX_LINE_CHARS = 500;

    /** @var string The agent's name as people call it in the channel */
    public string $agentName = '';

    /** @var string The channel's name (`#int-operations`) */
    public string $channelName = '';

    /** @var string[] The recent messages before the newest, oldest first, each `<author>: <text>`; the agent's own posts as `<agent name> (the agent): …` */
    public array $transcriptLines = [];

    /** @var string The newest message, `<author>: <text>` */
    public string $newestMessageLine = '';

    public ?float $addressedProbability = null;

    public ?float $correctionProbability = null;

    /**
     * @param string[] $transcriptLines
     */
    public static function forMessage(string $agentName, string $channelName, array $transcriptLines, string $newestMessageLine): static
    {
        $decision = new static();
        $decision->agentName = $agentName;
        $decision->channelName = $channelName;
        $decision->transcriptLines = array_values($transcriptLines);
        $decision->newestMessageLine = $newestMessageLine;
        return $decision;
    }

    /**
     * The two questions. Public so the unit test pins them.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function buildQuestions(): array
    {
        $readingRule = '`' . self::STATE_TRANSCRIPT . '` is the recent chat of `' . self::STATE_CHANNEL . '` in order, each line `author: text`; '
            . 'lines of the agent itself are marked "(the agent)". `' . self::STATE_NEWEST_MESSAGE . '` is the message to judge; it does not '
            . 'mention the agent with an @-mention. The agent is a colleague in the channel called `' . self::STATE_AGENT_NAME . '`.';
        return [
            self::QUESTION_ADDRESSED => [
                'type' => 'noul',
                'instructions' => 'Is `' . self::STATE_NEWEST_MESSAGE . '` meant for the agent, so that a colleague in its place would answer? ' . $readingRule,
                'criteria' => [
                    'true' => 'the message calls the agent by its name or role; answers a question the agent just asked; asks the agent '
                        . 'to go on, correct or redo what it posted ("und für März?", "mach das nochmal kürzer" right after its post); '
                        . 'continues a dialogue in which only the author and the agent speak; or tells the agent that a message was not '
                        . 'meant for it (it then deserves a short acknowledgement)',
                    'false' => 'people talk among themselves; the message answers or addresses another person (by name, by a reply to '
                        . 'that person\'s line); it is a reaction, a thanks or small talk not directed at the agent; the agent was told '
                        . 'earlier in the transcript that this exchange is not for it; or it only mentions the agent in passing '
                        . '("<agent name> hat gestern geholfen", with the name of `' . self::STATE_AGENT_NAME . '`)',
                ],
            ],
            self::QUESTION_CORRECTION => [
                'type' => 'noul',
                'instructions' => 'Does `' . self::STATE_NEWEST_MESSAGE . '` tell the agent that an earlier message, or its own last answer, '
                    . 'was not meant for it or that it should stay out ("das war nicht für dich", "nicht du, <agent name>", "lass mal, wir klären das")? ' . $readingRule,
                'criteria' => [
                    'true' => 'the message says the agent was not asked, should not answer, or should keep out of this exchange',
                    'false' => 'anything else, including criticism of the content of the agent\'s answer',
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function buildState(): array
    {
        $transcript = [];
        foreach ($this->transcriptLines as $transcriptLine) {
            $transcript[] = mb_substr($transcriptLine, 0, self::MAX_LINE_CHARS);
        }
        return [
            self::STATE_AGENT_NAME => $this->agentName,
            self::STATE_CHANNEL => $this->channelName,
            self::STATE_TRANSCRIPT => $transcript,
            self::STATE_NEWEST_MESSAGE => mb_substr($this->newestMessageLine, 0, self::MAX_LINE_CHARS * 2),
        ];
    }

    protected function buildQuestionsForRequest(): array
    {
        return self::buildQuestions();
    }

    protected function applyAnswers(object $answers): bool
    {
        $this->addressedProbability = $this->readNoulProbability($answers, self::QUESTION_ADDRESSED);
        $this->correctionProbability = $this->readNoulProbability($answers, self::QUESTION_CORRECTION);
        return $this->addressedProbability !== null;
    }
}
