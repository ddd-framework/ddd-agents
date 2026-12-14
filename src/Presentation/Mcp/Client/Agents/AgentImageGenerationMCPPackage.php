<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolCallCostArgumentsResolver;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoal;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRefusal;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolStartsToolRunsOfItsOwn;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget;
use DDD\Domain\AI\Entities\Conversations\Entitlements\AgentAccountRights;
use DDD\Domain\AI\Entities\Conversations\Widgets\ImageGalleryConversationWidget;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\Files\Images\AgentImageSetItem;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPRequiresAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnPictureTotals;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolCallCostEstimator;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolCallsWriteOwnRows;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolCompactedAfterTurn;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolExecutionTimeout;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolOwnerFacingSubject;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRetriedOnceInToolRun;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolReturnsTrustedContent;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageBackgroundRemovalRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageEditRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageEnhanceRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageModelsListRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageSetGenerateRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImagesGenerateRequestDto;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use Throwable;

/**
 * The agent's image tools (skill `Agent.ImageGeneration`): new images from a prompt, optionally with reference
 * pictures (`generateImages`), changes of existing pictures with an optional mask (`editImage`), an improved and
 * enlarged copy (`enhanceImage`), the subject cut out on a transparent background (`removeBackground`), and the models
 * offered with what each can do (`listImageModels`). The providers and models are ddd-ai's
 * (`AIImageGenerationService`): only configured providers are offered.
 *
 * Every result is a NEW file in the visible folder `AI.agentImageGeneration.folderName` of the conversation's own
 * drive (permanent, malware-scanned, AI-marked, the prompt, model and sources in its description); an original is
 * never overwritten. The result names each file by its reference (`drive/<id>`), so `viewImages`, `showImages`,
 * `copyFiles` and the host's tools that take a drive file work with it at once, and the tool shows the released
 * pictures to the owner as a gallery.
 *
 * Why four writing tools and not one with a mode: each is one intent the model meets in the owner's words ("make",
 * "change", "make it sharper / bigger", "cut it out"), and each has its own honest promise (an enhancement and a
 * background removal by a model without an upscaler or a segmentation model REDRAW the picture; the tool says so).
 *
 * Time: a call runs in the turn (up to 200 s, about 30 s typical; several pictures go through `delegate` tool runs): it writes the gallery into the chat, which a background job may not
 * (OpenAI's guide: complex prompts up to two minutes; measured 7–25 s for one image). Not parallel-safe (a widget).
 */
#[MCPRequiresAccountRights(AgentAccountRights::USE_IMAGE_GENERATION)]
class AgentImageGenerationMCPPackage extends MCPPackage implements MCPToolCallCostEstimator, MCPToolCallCostArgumentsResolver
{
    public static ?string $name = 'agent.imageGeneration';

    public static ?string $description = 'Generate images with AI (also from reference pictures), edit, enhance or cut out existing pictures; every result is a new file in the drive.';

    /** @var int The time limit of an image call in the turn */
    public const int TOOL_TIMEOUT_SECONDS = 200;

    /** @var string The reason of the time limit */
    public const string TOOL_TIMEOUT_REASON = 'one image provider call (up to 180 s for a complex prompt) plus the drive write and its scan wait';

    /** @var string The quality of an enhancement and a cut-out without a named one */
    public const string DEFAULT_QUALITY_OF_FAITHFUL_OPERATIONS = 'high';

    /** @var int The fewest pictures of one `generateImageSet` call (one picture is a `generateImages` call) */
    public const int IMAGE_SET_MIN_ITEMS = 2;

    /** @var int The most pictures of one `generateImageSet` call: what one gallery shows without a pick */
    public const int IMAGE_SET_MAX_ITEMS = ImageGalleryConversationWidget::MAX_FILES_WITHOUT_SELECTION;

    /** @var int The longest shared description of a set, in characters */
    public const int IMAGE_SET_SHARED_DESCRIPTION_MAX_LENGTH = 4000;

    /** @var int The longest prompt of one item, in characters */
    public const int IMAGE_SET_ITEM_PROMPT_MAX_LENGTH = 1500;

    /** @var string Why a finished picture call rides as one line in later turns */
    public const string COMPACTED_AFTER_TURN_REASON = 'the pictures are files in the drive; the prompt and the long result are spent once the turn ended';

    /** @var string Why a failed picture call of a tool run is tried once more */
    public const string RETRY_ONCE_REASON = 'a failed image call made and charged nothing; a rate limit of the provider passes once the wave thins out';

    /** The note of a call in a tool run: its pictures are in the wave's one gallery */
    public const string GALLERY_OF_WAVE_NOTE = 'These pictures are shown to the owner in ONE gallery together with those of the other picture runs, once every picture run ended.';

    /** Why the writing tools run side by side with the other calls of a response */
    public const string PARALLEL_SAFE_REASON = 'writes only new drive files and their own usage row; reads its input pictures; attaches no picture to its result; in a child its gallery goes to the turn';

    /** Why several calls of one writing tool run side by side */
    public const string OWN_ROWS_REASON = 'each call writes new files of its own, never a row another call writes';

    /** The note of a call that ran beside others: its pictures are in the response's one gallery */
    public const string GALLERY_OF_RESPONSE_NOTE = 'These pictures are shown to the owner together with those of the other calls of this response, in ONE gallery once every call ended. Go on with the task; when you report, say in one short line what was made, never paste references or file paths. '
        . self::USE_IN_A_DOCUMENT_NOTE;

    /**
     * @var string How pictures reach a document built in the sandbox: copied into the work folder, never searched for;
     *      only the finished document goes to `out/` (every file there is delivered to the owner)
     */
    public const string USE_IN_A_DOCUMENT_NOTE = 'To build a document with them in the sandbox, copyFiles them into work/<task>/ first (they are in the drive, not in the workspace); only the finished document goes to out/.';

    /** @var string The platform note after written results */
    public const string RESULT_NOTE = 'The released pictures are already shown to the owner as a gallery. Go on with the task; when you report, say in one short line what was made, never paste references or file paths. '
        . 'To look at a result yourself use viewImages; to use one elsewhere (a presentation, a record, a post) pass its drive reference to that tool. '
        . self::USE_IN_A_DOCUMENT_NOTE;

    /** @var string The platform note of a redrawn result */
    public const string RERENDER_NOTE = 'The model REDREW the picture (no pixel-faithful upscaler or cut-out model here): faces, text, logos and small details may have changed. '
        . 'Look at the result with viewImages before you call it faithful, and tell the owner when something changed.';

    /** @var string[] The tools whose calls make pictures: the picture totals of a turn sum them ({@see buildTurnPictureTotalsLine()}) */
    public const array PICTURE_TOOL_NAMES = ['generateImages', 'generateImageSet', 'editImage', 'enhanceImage', 'removeBackground'];

    /** @var string The line of a picture result naming the turn's picture total (`%s`: the amount); the line now: {@see TURN_PICTURE_TOTALS_LINE} */
    public const string TURN_PICTURE_COST_LINE = 'Pictures of this turn so far: $%s in all (every picture set and single picture call); when you report the cost, name this sum.';

    /** @var string The start of the line naming the turn's picture totals: a later total replaces the line that starts so */
    public const string TURN_PICTURE_TOTALS_LINE_PREFIX = 'Pictures of this turn so far: ';

    /**
     * @var string The last line of every picture result: the turn's picture count and cost so far, counted by the platform
     * over the whole turn (`%1$d`: the pictures, `%2$s`: the amount)
     */
    public const string TURN_PICTURE_TOTALS_LINE = self::TURN_PICTURE_TOTALS_LINE_PREFIX . '%1$d, $%2$s (every picture call, set and picture run of this turn, counted by the platform). '
        . 'When you name how many pictures were made or what they cost, name these figures; never add single costs up yourself.';

    /** @var string The platform note naming the results' folder (`%s`: its reference) */
    public const string FOLDER_NOTE = 'The pictures lie in the folder %1$s. When the owner asks where they are or in which folder: one short line and showFiles {"paths": ["%1$s"]} (the folder card), no search.';

    /** Offered only while a provider is configured, a file store keeps the results and the feature is on */
    public static function isAvailable(): bool
    {
        try {
            /** @var AgentImageGenerationService $agentImageGenerationService */
            $agentImageGenerationService = DDDService::instance()->getService(AgentImageGenerationService::class);
            return $agentImageGenerationService->isAvailable();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Generates NEW images from a prompt (1–4 variants per call) and saves each as a new file in the drive's AI images
     * folder; the released ones are shown to the owner as a gallery. With `references` (pictures of the drive, the
     * media library or the chat) the image follows their look, product, person or logo. Write the prompt in full:
     * subject, setting, style, light, composition, text in quotes. Costs money per image: make variants only when the
     * owner wants a choice. One call takes about 30 s; the calls of one response run side by side and show in ONE gallery: two
     * or more DIFFERENT pictures are one call each in one response (the shared style in the same words); a long list for
     * a document goes through ONE `delegate` call whose `parallelTasks` holds one tool-run item per picture. Leave `quality`
     * out (its default follows the conversation's goals, `medium` without goals) unless the owner asks for a quality;
     * `listImageModels` names the price of each quality.
     *
     * @example {"prompt": "A cyclist in a yellow rain jacket riding along a wet city street at dusk, reflections of shop lights, cinematic photo, low angle", "size": "landscape"}
     * @example {"prompt": "A flat, friendly bicycle icon in turquoise (#06D6E3), thick rounded lines, no text", "transparentBackground": true, "count": 3}
     * @example {"prompt": "The product from the reference on a wooden table in morning light, same colours and logo", "references": ["drive/812"]}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, resultIsReusedWithinTurn: false)]
    #[MCPToolExecutionTimeout(self::TOOL_TIMEOUT_SECONDS, self::TOOL_TIMEOUT_REASON)]
    #[MCPToolParallelSafe(self::PARALLEL_SAFE_REASON)]
    #[MCPToolCallsWriteOwnRows(self::OWN_ROWS_REASON)]
    #[MCPToolRetriedOnceInToolRun(20, self::RETRY_ONCE_REASON)]
    #[MCPToolCompactedAfterTurn(self::COMPACTED_AFTER_TURN_REASON)]
    #[MCPToolOwnerFacingSubject('AI image')]
    #[MCPToolSummary('Generate new images from a prompt (1–4 variants of ONE picture, optionally guided by reference pictures); each is saved as a new drive file and shown to the owner. About 30 s; several different pictures: one call each in ONE response, they run side by side and show in one gallery.')]
    public function generateImages(
        AgentImagesGenerateRequestDto $requestDto,
        AgentImageGenerationService $agentImageGenerationService,
        AIConversationMessagesService $aIConversationMessagesService,
        AgentToolCallProvenance $callProvenance
    ): MCPToolResponse {
        $qualityOfCall = $this->resolvePictureQualityOfCall($requestDto->quality, $callProvenance);
        $aiImageGenerationRequest = $this->buildRequest(
            AIImageOperation::GENERATE,
            $requestDto->prompt,
            $requestDto->count,
            $requestDto->size,
            $qualityOfCall,
            (bool)($requestDto->transparentBackground ?? false),
            $requestDto->outputFormat,
            $requestDto->model
        );
        $agentGeneratedImageFiles = $agentImageGenerationService->runImageCallIntoFolder(
            $aiImageGenerationRequest,
            $this->findNonEmptyArguments($requestDto->references),
            null,
            $requestDto->fileName,
            $requestDto->folder,
            $callProvenance,
            $requestDto->subject
        );
        return $this->addTurnPictureTotalsLine($this->addQualityLoweredLine(
            $this->buildResponse($agentGeneratedImageFiles, $aIConversationMessagesService, $callProvenance),
            $requestDto->quality,
            static::findLoweredQualityOfCall($requestDto->quality, $qualityOfCall)
        ), $agentGeneratedImageFiles, $callProvenance);
    }

    /**
     * Generates a SET of different pictures that belong together (flashcards, one picture per slide or page, icons of a
     * menu) in ONE call: the shared description (style, colours, light, background) ONCE, then one short item per
     * picture (`label` and only what THAT picture shows). The pictures are made side by side (a few at a time), a
     * failed one is tried once more, and the owner sees all of them in ONE gallery once the last one ended; you are woken
     * ONCE, when the whole set ended, with a contact sheet. With `folder` (a folder of your own drive) each picture lands
     * there as exactly `<label>.png` and the result names every path. Your turn goes on while the set is painted: do the
     * work that does not need the pictures (write the document source or build script completely), view nothing of the
     * set before it ended, then end the step with wait_for_sub_agents. A sub-agent may call it too. Costs one image per
     * item.
     *
     * @example {"sharedDescription": "Children's flashcard, flat watercolour, soft pastel background, the animal centred, no text", "items": [{"label": "lion", "prompt": "a lion cub sitting"}, {"label": "zebra", "prompt": "a zebra foal grazing"}], "size": "portrait", "folder": "work/flashcards/img"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, resultIsReusedWithinTurn: false)]
    #[MCPToolCompactedAfterTurn(self::COMPACTED_AFTER_TURN_REASON)]
    #[MCPToolOwnerFacingSubject('AI images')]
    #[MCPToolStartsToolRunsOfItsOwn('one picture set: one shared description, one wake at its end')]
    #[MCPToolSummary('Generate a set of 2–36 different pictures that share one look (flashcards, slides, icons) in ONE call: the shared description once, one short item per picture; they run side by side and show in one gallery.')]
    public function generateImageSet(AgentImageSetGenerateRequestDto $requestDto, AgentToolCallProvenance $callProvenance): MCPToolResponse
    {
        if ($callProvenance->conversation?->isToolRunDelegationChild() === true) {
            // a tool run starts no tool runs: the set would be lost
            throw new BadRequestException(DelegationSubAgentRefusal::forToolThatStartsToolRunsOfItsOwn('generateImageSet')->corrective);
        }
        // a sub-agent may start a set too: its items run in ONE worker message without a model, the sub-agent is woken
        // at the set's end as a root is, the gallery shows in the owner's chat (the spawn's gate,
        // AIConversationDelegationSpawnService::allowsDelegationChildToStartToolRunSet())
        $requestedQuality = $requestDto->quality;
        $qualityLoweredByCostGoal = $this->findPictureQualityLoweredByCostGoal($requestedQuality, $callProvenance);
        if ($qualityLoweredByCostGoal !== null) {
            // every picture of the set runs at the goal's quality, and the budget check below prices that
            $requestDto->quality = $qualityLoweredByCostGoal;
        }
        $delegationTasks = static::buildToolRunTasksOfImageSet($requestDto);
        $pictureCount = count($delegationTasks);
        // the whole set against the turn's budget left, before any picture runs
        try {
            $costPerPictureInUSD = static::estimateToolCallCostInUSD('generateImages', $delegationTasks[0]['toolArguments']);
        } catch (Throwable) {
            $costPerPictureInUSD = null; // no price known: the wave's own reservations and the cost brake still hold
        }
        $costRefusal = static::findRefusalOfImageSetCost($pictureCount, $costPerPictureInUSD, $this->findTurnCostLeftInUSD($callProvenance));
        if ($costRefusal !== null) {
            throw new BadRequestException($costRefusal);
        }
        // the start result names every picture's path: a name the folder already holds would get ` (2)` from the
        // drive and no longer be that path, so it is refused before anything is painted
        $takenPictureNames = $this->findTakenPictureNamesOfSet($delegationTasks, $callProvenance);
        if ($takenPictureNames !== []) {
            throw new BadRequestException(static::buildTakenPictureNamesRefusal($delegationTasks, $takenPictureNames));
        }
        $wakesModelPerPicture = AgentImageGenerationSettings::fromConfig()->wakesModelPerPictureOfSet;
        $mcpToolResponse = MCPToolResponse::success(
            static::buildImageSetStartText($pictureCount, $wakesModelPerPicture, static::buildPicturePathsOfSet($delegationTasks)),
            static::buildImageSetStructuredContent($delegationTasks, $wakesModelPerPicture)
        );
        return $this->addTurnPictureTotalsLine($this->addQualityLoweredLine($mcpToolResponse, $requestedQuality, $qualityLoweredByCostGoal), null, $callProvenance);
    }

    /** @var string What the model does while a set is painted (the set's start result, the skill and the agent prompt say the same) */
    public const string IMAGE_SET_WAVE_DIRECTION = 'Use that minute: do now every part of the work that does not need the finished pictures (write the document source or build script completely, with one picture file per label), in this same step if you can. Do not run the build, view, copy or check anything of the set before it ended, and never poll for it. When nothing else is left, end the step with wait_for_sub_agents (or your answer).';

    /**
     * @var string The set's own items on the wire: the platform writes one `delegate` row per picture (`itemOf`
     *      generateImageSet); `%1$d` is the set's picture count
     */
    public const string IMAGE_SET_ITEM_ROWS_NOTE = 'The platform writes one delegate row per picture (itemOf generateImageSet): those %1$d rows are this set\'s own items, not further orders. The set makes exactly %1$d pictures.';

    /**
     * The start result of a picture set: how many run, that the item rows are the set's own ({@see IMAGE_SET_ITEM_ROWS_NOTE}), what the model does meanwhile ({@see IMAGE_SET_WAVE_DIRECTION}),
     * how the end arrives and, with a named folder, every picture's path
     *
     * @param string[] $picturePaths
     */
    public static function buildImageSetStartText(int $pictureCount, bool $wakesModelPerPicture, array $picturePaths): string
    {
        $startText = sprintf(
            '%d pictures started side by side (about a minute); the owner sees them in one gallery once the last one ended. %s %s %s',
            $pictureCount,
            sprintf(static::IMAGE_SET_ITEM_ROWS_NOTE, $pictureCount),
            static::IMAGE_SET_WAVE_DIRECTION,
            $wakesModelPerPicture ? 'Each end arrives as a notification.' : 'The set\'s end arrives once, with its summary.'
        );
        if ($picturePaths !== []) {
            $startText .= "\nThe pictures land at (your own drive; no copy needed): " . implode(', ', $picturePaths);
        }
        return $startText;
    }

    /**
     * The structured content of a started picture set: its tool runs (`delegationTasks`), one line per end with a summary
     * at the set's end (`delegationReportsRunEndsInOneLine`) and, unless every picture's end
     * is to wake the model ({@see AgentImageGenerationSettings::$wakesModelPerPictureOfSet}), one wake when the whole set
     * ended (`delegationResumesParentOnlyWhenAllEnded`).
     *
     * @param array<int, array<string, mixed>> $delegationTasks
     * @return array<string, mixed>
     */
    public static function buildImageSetStructuredContent(array $delegationTasks, bool $wakesModelPerPicture): array
    {
        // one line per picture's end and one summary of the set, never the picture tool's whole result per picture
        $structuredContent = ['delegationTasks' => $delegationTasks, 'delegationReportsRunEndsInOneLine' => true];
        if (!$wakesModelPerPicture) {
            $structuredContent['delegationResumesParentOnlyWhenAllEnded'] = true;
        }
        return $structuredContent;
    }

    /**
     * The refusal of a picture set whose estimated cost (pictures × the price of one) exceeds what the turn has left;
     * null when it fits or when either value is unknown (no price in the catalog, no turn).
     */
    public static function findRefusalOfImageSetCost(int $pictureCount, ?float $costPerPictureInUSD, ?float $turnCostLeftInUSD): ?string
    {
        if ($costPerPictureInUSD === null || $costPerPictureInUSD <= 0.0 || $turnCostLeftInUSD === null) {
            return null;
        }
        $setCostInUSD = $pictureCount * $costPerPictureInUSD;
        if ($setCostInUSD <= $turnCostLeftInUSD + 1e-9) {
            return null;
        }
        $picturesThatFit = (int)floor(($turnCostLeftInUSD + 1e-9) / $costPerPictureInUSD);
        return sprintf(
            'The %d pictures cost about $%s; this reply has $%s left, enough for %d. Nothing was generated. %s',
            $pictureCount,
            number_format($setCostInUSD, 2, '.', ''),
            number_format(max(0.0, $turnCostLeftInUSD), 2, '.', ''),
            $picturesThatFit,
            $picturesThatFit >= self::IMAGE_SET_MIN_ITEMS
                ? 'Send the most important ' . $picturesThatFit . ' now (or a lower quality) and tell the owner the rest follows in the next reply.'
                : 'Tell the owner the set needs a new reply (or a lower quality) and ask whether to go on.'
        );
    }

    /** The line naming the turn's picture total ({@see TURN_PICTURE_COST_LINE}); the results name {@see buildTurnPictureTotalsLine()}. */
    public static function buildTurnPictureCostLine(float $turnPictureCostInUSD): string
    {
        return sprintf(static::TURN_PICTURE_COST_LINE, number_format($turnPictureCostInUSD, 3, '.', ''));
    }

    /** The line naming the turn's picture count and cost so far ({@see TURN_PICTURE_TOTALS_LINE}). */
    public static function buildTurnPictureTotalsLine(AIConversationTurnPictureTotals $turnPictureTotals): string
    {
        return sprintf(static::TURN_PICTURE_TOTALS_LINE, $turnPictureTotals->pictureCount, number_format($turnPictureTotals->costInUSD, 3, '.', ''));
    }

    /**
     * The result text with the turn's picture totals as its last line: a totals line the text carries already is
     * dropped (a forked call's result gets the totals once its siblings joined,
     * {@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService::adoptForkedToolCallOutcome()}).
     */
    public static function replaceTurnPictureTotalsLine(string $resultText, AIConversationTurnPictureTotals $turnPictureTotals): string
    {
        $keptLines = [];
        foreach (preg_split('/\R/', $resultText) ?: [] as $resultLine) {
            if (!str_starts_with($resultLine, static::TURN_PICTURE_TOTALS_LINE_PREFIX)) {
                $keptLines[] = $resultLine;
            }
        }
        while ($keptLines !== [] && trim((string)end($keptLines)) === '') {
            array_pop($keptLines);
        }
        $keptLines[] = static::buildTurnPictureTotalsLine($turnPictureTotals);
        return implode("\n", $keptLines);
    }

    /**
     * The turn's picture totals with this call's pictures (not on its row yet): the turn's picture calls and the runs
     * that made pictures ({@see AIConversationTurnMessages::buildPictureTotalsOfToolNames()}) plus this call's files
     * and cost. Null without a loaded conversation, in a tool run of a set or of `delegate` (the run's end names the
     * totals) and in a call forked beside others (the join names them, with its siblings').
     */
    protected function findTurnPictureTotalsWithCall(?AgentGeneratedImageFiles $agentGeneratedImageFiles, AgentToolCallProvenance $callProvenance): ?AIConversationTurnPictureTotals
    {
        $conversation = $callProvenance->conversation;
        if ($conversation === null || !isset($conversation->messages) || $conversation->isToolRunDelegationChild()
            || ($callProvenance->isInParallelToolCallChild && !$callProvenance->isInDelegationChild())
        ) {
            return null;
        }
        try {
            $earlierTurnPictureTotals = $conversation->messages->buildCurrentTurn()->buildPictureTotalsOfToolNames(static::PICTURE_TOOL_NAMES);
        } catch (Throwable) {
            return null;
        }
        if ($agentGeneratedImageFiles === null) {
            return $earlierTurnPictureTotals;
        }
        $savedPictureCount = 0;
        foreach ($agentGeneratedImageFiles->storedFiles->getElements() as $agentStoredFile) {
            $savedPictureCount += $agentStoredFile->isWritten() ? 1 : 0;
        }
        return $earlierTurnPictureTotals->withCall($savedPictureCount, (float)($agentGeneratedImageFiles->costInUSD ?? 0.0));
    }

    /** The response with the turn's picture totals as its last line ({@see findTurnPictureTotalsWithCall()}); unchanged without them. */
    protected function addTurnPictureTotalsLine(MCPToolResponse $mcpToolResponse, ?AgentGeneratedImageFiles $agentGeneratedImageFiles, AgentToolCallProvenance $callProvenance): MCPToolResponse
    {
        $turnPictureTotals = $this->findTurnPictureTotalsWithCall($agentGeneratedImageFiles, $callProvenance);
        if ($turnPictureTotals === null) {
            return $mcpToolResponse;
        }
        return $mcpToolResponse->addTextContent(static::buildTurnPictureTotalsLine($turnPictureTotals));
    }

    /**
     * What the turn's pictures cost so far with this call's (not on its row yet): the turn's picture calls and the runs of
     * its picture sets ({@see AIConversationTurnMessages::getCostInUSDOfToolNames()}). Null without a loaded conversation
     * and in a tool run of a set: there the set's end names the total. The results name count and cost now
     * ({@see findTurnPictureTotalsWithCall()}); this read stays for hosts that call it.
     */
    protected function findTurnPictureCostInUSDWithCall(AgentGeneratedImageFiles $agentGeneratedImageFiles, AgentToolCallProvenance $callProvenance): ?float
    {
        $conversation = $callProvenance->conversation;
        if ($conversation === null || !isset($conversation->messages) || $conversation->isToolRunDelegationChild()) {
            return null;
        }
        try {
            $earlierPicturesCostInUSD = $conversation->messages->buildCurrentTurn()->getCostInUSDOfToolNames(static::PICTURE_TOOL_NAMES);
        } catch (Throwable) {
            return null;
        }
        return $earlierPicturesCostInUSD + max(0.0, (float)($agentGeneratedImageFiles->costInUSD ?? 0.0));
    }

    /** What the current turn has left of its cost brake once the set makes it a working turn; null without a conversation */
    protected function findTurnCostLeftInUSD(AgentToolCallProvenance $callProvenance): ?float
    {
        $conversation = $callProvenance->conversation;
        if ($conversation === null || !isset($conversation->messages)) {
            return null;
        }
        try {
            $costCapInUSD = AIConversationTurnBudget::findCostCapOfWorkingTurn($conversation, $conversation->findPurpose());
            return max(0.0, $costCapInUSD - $conversation->messages->buildCurrentTurn()->getCostInUSD());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The tool-run tasks of a picture set: one `generateImages` run per item, its prompt the shared description and the
     * item's own text. Refuses a set outside {@see IMAGE_SET_MIN_ITEMS}–{@see IMAGE_SET_MAX_ITEMS} or an item without
     * a prompt.
     *
     * @return array<int, array<string, mixed>> the `delegationTasks` items (`{toolName, toolArguments, label}`)
     * @throws BadRequestException
     */
    public static function buildToolRunTasksOfImageSet(AgentImageSetGenerateRequestDto $requestDto): array
    {
        $sharedDescription = trim($requestDto->sharedDescription);
        if ($sharedDescription === '') {
            throw new BadRequestException('generateImageSet needs `sharedDescription`: the look every picture shares. Nothing was generated.');
        }
        if (mb_strlen($sharedDescription) > self::IMAGE_SET_SHARED_DESCRIPTION_MAX_LENGTH) {
            throw new BadRequestException(sprintf('`sharedDescription` is longer than %d characters. Nothing was generated.', self::IMAGE_SET_SHARED_DESCRIPTION_MAX_LENGTH));
        }
        $items = array_values($requestDto->items);
        if (count($items) < self::IMAGE_SET_MIN_ITEMS || count($items) > self::IMAGE_SET_MAX_ITEMS) {
            throw new BadRequestException(sprintf(
                'generateImageSet takes %d to %d items (got %d): one picture is a generateImages call, more pictures are several sets. Nothing was generated.',
                self::IMAGE_SET_MIN_ITEMS,
                self::IMAGE_SET_MAX_ITEMS,
                count($items)
            ));
        }
        $folder = AgentImageGenerationService::normalizeFolderOfPictures($requestDto->folder);
        /** @var string[] $takenFileNames the exact names of the set's pictures so far */
        $takenFileNames = [];
        $delegationTasks = [];
        foreach ($items as $itemPosition => $item) {
            $itemLabel = $item instanceof AgentImageSetItem ? $item->label : (is_array($item) ? ($item['label'] ?? null) : null);
            $itemPrompt = $item instanceof AgentImageSetItem ? $item->prompt : (is_array($item) ? ($item['prompt'] ?? null) : null);
            $itemPrompt = is_string($itemPrompt) ? trim($itemPrompt) : '';
            if ($itemPrompt === '' || mb_strlen($itemPrompt) > self::IMAGE_SET_ITEM_PROMPT_MAX_LENGTH) {
                throw new BadRequestException(sprintf(
                    'Item %d of generateImageSet needs a `prompt` of 1 to %d characters. Nothing was generated.',
                    $itemPosition + 1,
                    self::IMAGE_SET_ITEM_PROMPT_MAX_LENGTH
                ));
            }
            $itemLabel = is_string($itemLabel) && trim($itemLabel) !== '' ? mb_substr(trim($itemLabel), 0, AgentImageSetItem::LABEL_MAX_LENGTH) : 'picture ' . ($itemPosition + 1);
            $fileNameOfItem = $itemLabel;
            if ($folder !== null) {
                $fileNameOfItem = static::buildFreeFileNameOfSet($itemLabel, $takenFileNames);
                $takenFileNames[] = $fileNameOfItem;
            }
            $toolArguments = array_filter([
                'prompt' => $sharedDescription . "\n\n" . $itemPrompt,
                'size' => $requestDto->size,
                'quality' => $requestDto->quality,
                'transparentBackground' => $requestDto->transparentBackground,
                'model' => $requestDto->model,
                'fileName' => $fileNameOfItem,
                'folder' => $folder,
                // the item's own text is what its picture shows; the shared description is style (kept in the provenance)
                'subject' => $itemPrompt,
            ], static fn(mixed $argumentValue): bool => $argumentValue !== null);
            $delegationTasks[] = ['toolName' => 'generateImages', 'toolArguments' => $toolArguments, 'label' => $itemLabel];
        }
        return $delegationTasks;
    }

    /**
     * The exact file name (without extension) of a set's picture in a named folder: the label as a name
     * ({@see AgentImageGenerationService::buildExactFileBaseName()}), ` (2)`, ` (3)` … when one of `$takenFileNames`
     * (the names given before in the set) has it already, case ignored
     *
     * @param string[] $takenFileNames
     */
    public static function buildFreeFileNameOfSet(string $itemLabel, array $takenFileNames): string
    {
        $takenLowerCased = array_flip(array_map('mb_strtolower', $takenFileNames));
        $baseName = AgentImageGenerationService::buildExactFileBaseName($itemLabel);
        $freeName = $baseName;
        for ($copyNumber = 2; isset($takenLowerCased[mb_strtolower($freeName)]); $copyNumber++) {
            $freeName = $baseName . ' (' . $copyNumber . ')';
        }
        return $freeName;
    }

    /** @var int Pages of the folder read to find taken names (a page holds at most {@see AgentFilesMCPPackage::MAX_LIST_LIMIT} entries) */
    public const int TAKEN_NAMES_MAX_PAGES = 10;

    /**
     * The file names of a set's pictures (`<name>.png`, lower case) that its folder in the own drive already holds;
     * empty without a folder, for a folder that does not exist yet, and when the folder cannot be read (then the drive's
     * ` (2)` may still rename a picture, the set's summary names the real paths)
     *
     * @param array<int, array<string, mixed>> $delegationTasks
     * @return string[]
     */
    public function findTakenPictureNamesOfSet(array $delegationTasks, AgentToolCallProvenance $callProvenance): array
    {
        $picturePaths = static::buildPicturePathsOfSet($delegationTasks);
        if ($picturePaths === []) {
            return [];
        }
        $folder = (string)($delegationTasks[0]['toolArguments']['folder'] ?? '');
        try {
            /** @var AgentDriveStoresService $agentDriveStoresService */
            $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
            $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveStoresService->findMountsOfCall($callProvenance), $folder, $callProvenance);
            $agentDriveStore = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath);
            $takenNames = [];
            $cursor = null;
            for ($page = 0; $page < static::TAKEN_NAMES_MAX_PAGES; $page++) {
                $agentDriveListing = $agentDriveStore->listDriveFiles($callProvenance, $agentDrivePath, $cursor, AgentFilesMCPPackage::MAX_LIST_LIMIT);
                if ($agentDriveListing->agentDriveFiles !== null) {
                    $takenNames = array_merge($takenNames, static::findPlannedPictureNamesAmongFiles($delegationTasks, $agentDriveListing->agentDriveFiles));
                }
                $cursor = $agentDriveListing->nextCursor;
                if ($cursor === null) {
                    break;
                }
            }
            return $takenNames;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The file names of a set's pictures (lower case) among files of its folder, names compared case ignored (as the
     * drive makes a name free)
     *
     * @param array<int, array<string, mixed>> $delegationTasks
     * @return string[]
     */
    public static function findPlannedPictureNamesAmongFiles(array $delegationTasks, AgentDriveFiles $folderFiles): array
    {
        $plannedNames = [];
        foreach (static::buildPicturePathsOfSet($delegationTasks) as $picturePath) {
            $plannedNames[mb_strtolower(basename($picturePath))] = true;
        }
        $takenNames = [];
        foreach ($folderFiles->getElements() as $agentDriveFile) {
            $lowerCasedName = mb_strtolower((string)$agentDriveFile->name);
            if (!$agentDriveFile->isFolder && isset($plannedNames[$lowerCasedName])) {
                $takenNames[] = $lowerCasedName;
            }
        }
        return $takenNames;
    }

    /**
     * The refusal of a set whose folder already holds some of its names: which ones, and what to do
     *
     * @param array<int, array<string, mixed>> $delegationTasks
     * @param string[] $takenPictureNames lower case, as {@see findTakenPictureNamesOfSet()} answers them
     */
    public static function buildTakenPictureNamesRefusal(array $delegationTasks, array $takenPictureNames): string
    {
        $folder = (string)($delegationTasks[0]['toolArguments']['folder'] ?? '');
        $takenLookup = array_flip($takenPictureNames);
        $takenWrittenNames = [];
        foreach (static::buildPicturePathsOfSet($delegationTasks) as $picturePath) {
            if (isset($takenLookup[mb_strtolower(basename($picturePath))])) {
                $takenWrittenNames[] = basename($picturePath);
            }
        }
        return sprintf(
            'The folder %s already holds %s: give those items other labels or name another folder (a picture never replaces a file there). Nothing was generated.',
            $folder,
            implode(', ', $takenWrittenNames)
        );
    }

    /**
     * The paths a set's pictures land at when it names a folder (`<folder>/<name>.png`, item order); empty without one
     *
     * @param array<int, array<string, mixed>> $delegationTasks
     * @return string[]
     */
    public static function buildPicturePathsOfSet(array $delegationTasks): array
    {
        $picturePaths = [];
        foreach ($delegationTasks as $delegationTask) {
            $folder = $delegationTask['toolArguments']['folder'] ?? null;
            if (is_string($folder) && $folder !== '') {
                $picturePaths[] = $folder . '/' . (string)($delegationTask['toolArguments']['fileName'] ?? '') . '.' . AgentImageGenerationService::PICTURE_EXTENSION_IN_NAMED_FOLDER;
            }
        }
        return $picturePaths;
    }

    /**
     * Changes existing pictures by instructions and saves the result as a NEW file (the original stays unchanged):
     * replace the background, remove or add objects, change colours or text, combine several pictures (the FIRST
     * picture is the one changed, the others are put into it or guide it). A `mask` (a PNG of the first picture's size,
     * transparent where it may change) limits the change to a region. Say what stays and what changes.
     *
     * @example {"images": ["drive/812"], "instructions": "Replace the grey sky with a clear blue evening sky; keep the cyclist, the bike and the street exactly as they are"}
     * @example {"images": ["drive/812", "media/901"], "instructions": "Put the logo from the second picture on the jersey of the cyclist, small, on the chest"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, resultIsReusedWithinTurn: false)]
    #[MCPToolExecutionTimeout(self::TOOL_TIMEOUT_SECONDS, self::TOOL_TIMEOUT_REASON)]
    #[MCPToolParallelSafe(self::PARALLEL_SAFE_REASON)]
    #[MCPToolCallsWriteOwnRows(self::OWN_ROWS_REASON)]
    #[MCPToolCompactedAfterTurn(self::COMPACTED_AFTER_TURN_REASON)]
    #[MCPToolOwnerFacingSubject('AI image')]
    #[MCPToolSummary('Change existing pictures by instructions (background, objects, colours, text, combine; optional mask); the result is a new drive file, the original stays. About 30 s; several pictures: one call each in ONE response, they run side by side.')]
    public function editImage(
        AgentImageEditRequestDto $requestDto,
        AgentImageGenerationService $agentImageGenerationService,
        AIConversationMessagesService $aIConversationMessagesService,
        AgentToolCallProvenance $callProvenance
    ): MCPToolResponse {
        $imageArguments = $this->findNonEmptyArguments($requestDto->images);
        if ($imageArguments === []) {
            throw new BadRequestException('editImage needs `images`: the picture to change first (drive/<id>, media/<id> or a drive path). Nothing was generated.');
        }
        $qualityOfCall = $this->resolvePictureQualityOfCall($requestDto->quality, $callProvenance);
        $aiImageGenerationRequest = $this->buildRequest(
            AIImageOperation::EDIT,
            $requestDto->instructions,
            $requestDto->count,
            $requestDto->size,
            $qualityOfCall,
            (bool)($requestDto->transparentBackground ?? false),
            $requestDto->outputFormat,
            $requestDto->model
        );
        $agentGeneratedImageFiles = $agentImageGenerationService->runImageCall($aiImageGenerationRequest, $imageArguments, $requestDto->mask, $requestDto->fileName, $callProvenance);
        return $this->addTurnPictureTotalsLine($this->addQualityLoweredLine(
            $this->buildResponse($agentGeneratedImageFiles, $aIConversationMessagesService, $callProvenance),
            $requestDto->quality,
            static::findLoweredQualityOfCall($requestDto->quality, $qualityOfCall)
        ), $agentGeneratedImageFiles, $callProvenance);
    }

    /**
     * Improves ONE picture and saves a larger, cleaner copy as a new file (the original stays): sharper, better light,
     * less noise, more detail, larger (default 2048 pixels on the long edge). Where the model has no real upscaler it
     * REDRAWS the picture at the larger size, keeping the content: faces, text and logos may change slightly, so look at
     * the result before calling it faithful.
     *
     * @example {"image": "drive/812"}
     * @example {"image": "media/901", "instructions": "brighter and warmer light", "longEdgePixels": 3072}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, resultIsReusedWithinTurn: false)]
    #[MCPToolExecutionTimeout(self::TOOL_TIMEOUT_SECONDS, self::TOOL_TIMEOUT_REASON)]
    #[MCPToolParallelSafe(self::PARALLEL_SAFE_REASON)]
    #[MCPToolCallsWriteOwnRows(self::OWN_ROWS_REASON)]
    #[MCPToolCompactedAfterTurn(self::COMPACTED_AFTER_TURN_REASON)]
    #[MCPToolOwnerFacingSubject('AI image')]
    #[MCPToolSummary('Improve one picture (sharper, better light, cleaner, larger); a redraw where no upscaler exists; the result is a new drive file, the original stays. About 30 s; several pictures: one call each in ONE response, they run side by side.')]
    public function enhanceImage(
        AgentImageEnhanceRequestDto $requestDto,
        AgentImageGenerationService $agentImageGenerationService,
        AIConversationMessagesService $aIConversationMessagesService,
        AgentToolCallProvenance $callProvenance
    ): MCPToolResponse {
        $aiImageGenerationRequest = $this->buildRequest(
            AIImageOperation::ENHANCE,
            (string)($requestDto->instructions ?? ''),
            1,
            null,
            $requestDto->quality ?? self::DEFAULT_QUALITY_OF_FAITHFUL_OPERATIONS,
            false,
            $requestDto->outputFormat,
            $requestDto->model
        );
        $aiImageGenerationRequest->targetLongEdgePixels = $requestDto->longEdgePixels !== null && $requestDto->longEdgePixels > 0 ? $requestDto->longEdgePixels : null;
        $agentGeneratedImageFiles = $agentImageGenerationService->runImageCall($aiImageGenerationRequest, [trim($requestDto->image)], null, $requestDto->fileName, $callProvenance);
        return $this->addTurnPictureTotalsLine($this->buildResponse($agentGeneratedImageFiles, $aIConversationMessagesService, $callProvenance), $agentGeneratedImageFiles, $callProvenance);
    }

    /**
     * Cuts out the subject of ONE picture onto a transparent background and saves it as a new PNG (the original
     * stays), e.g. a product, a person or a logo for a slide or a sticker. With an exact cut-out model the subject's
     * pixels stay unchanged; with a generative model (OpenAI today) the subject is REDRAWN and details, text or logos
     * may change slightly: look at the result before calling it faithful. `listImageModels` says which kind each model is.
     *
     * @example {"image": "drive/812"}
     * @example {"image": "media/901", "subject": "the red bike in front, without the rider"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, resultIsReusedWithinTurn: false)]
    #[MCPToolExecutionTimeout(self::TOOL_TIMEOUT_SECONDS, self::TOOL_TIMEOUT_REASON)]
    #[MCPToolParallelSafe(self::PARALLEL_SAFE_REASON)]
    #[MCPToolCallsWriteOwnRows(self::OWN_ROWS_REASON)]
    #[MCPToolCompactedAfterTurn(self::COMPACTED_AFTER_TURN_REASON)]
    #[MCPToolOwnerFacingSubject('AI image')]
    #[MCPToolSummary('Cut out the subject of one picture onto a transparent background (new PNG in the drive; redrawn by a generative model, exact with a cut-out model). About 30 s; several pictures: one call each in ONE response, they run side by side.')]
    public function removeBackground(
        AgentImageBackgroundRemovalRequestDto $requestDto,
        AgentImageGenerationService $agentImageGenerationService,
        AIConversationMessagesService $aIConversationMessagesService,
        AgentToolCallProvenance $callProvenance
    ): MCPToolResponse {
        $aiImageGenerationRequest = $this->buildRequest(
            AIImageOperation::REMOVE_BACKGROUND,
            (string)($requestDto->subject ?? ''),
            1,
            null,
            $requestDto->quality ?? self::DEFAULT_QUALITY_OF_FAITHFUL_OPERATIONS,
            true,
            $requestDto->outputFormat,
            $requestDto->model
        );
        $agentGeneratedImageFiles = $agentImageGenerationService->runImageCall($aiImageGenerationRequest, [trim($requestDto->image)], null, $requestDto->fileName, $callProvenance);
        return $this->addTurnPictureTotalsLine($this->buildResponse($agentGeneratedImageFiles, $aIConversationMessagesService, $callProvenance), $agentGeneratedImageFiles, $callProvenance);
    }

    /**
     * The image models offered here, the default first: what each is best at, what it can do (text-to-image, edit,
     * references, mask, transparent background, background removal exact or redrawn, enhancement by upscale or redraw),
     * its sizes, qualities and an estimated price per image. The only source of model names.
     *
     * @example {}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolParallelSafe('reads the configuration and the model catalog only')]
    #[MCPToolReturnsTrustedContent('the platform\'s model catalog and configuration; no foreign text')]
    #[MCPToolSummary('The image models offered here with what each can do and costs; the only source of model names.')]
    public function listImageModels(AgentImageModelsListRequestDto $requestDto, AIImageGenerationService $aiImageGenerationService): MCPToolResponse
    {
        $aiImageModelOffers = $aiImageGenerationService->findModelOffers();
        if ($aiImageModelOffers->count() === 0) {
            return MCPToolResponse::success('No image model is offered here (no image provider is configured).');
        }
        $lines = ['Image models offered here (the first is the default; leave `model` out to use it):'];
        foreach ($aiImageModelOffers->getElements() as $aiImageModelOffer) {
            $capabilities = $aiImageModelOffer->getCapabilities();
            $pricesText = $this->describePricesPerQuality($aiImageModelOffer);
            $lines[] = sprintf(
                '- %s (%s, provider %s)%s: %s. Can: %s. Sizes: %s%s. Qualities: %s (default %s). Up to %d images per call.%s',
                $aiImageModelOffer->aiModel->name,
                $aiImageModelOffer->aiModel->externalId,
                $aiImageModelOffer->providerName,
                $aiImageModelOffer->isDefault ? ' [default]' : '',
                $capabilities->advice ?? ($aiImageModelOffer->aiModel->description ?? 'no advice'),
                implode(', ', $capabilities->describeCapabilities()),
                implode(', ', $capabilities->presetSizes->describe()),
                $capabilities->takesFreeSizes() ? sprintf(', or WIDTHxHEIGHT (multiples of %d, up to %d px per edge, aspect up to %s:1)', $capabilities->sizeMultipleOf, $capabilities->maxEdgePixels, rtrim(rtrim(number_format($capabilities->maxAspectRatio, 1, '.', ''), '0'), '.')) : '',
                $capabilities->qualities !== [] ? implode(', ', $capabilities->qualities) : 'one',
                $capabilities->defaultQuality ?? 'the provider\'s',
                $capabilities->maxImagesPerCall,
                $pricesText
            );
        }
        $lines[] = 'Leave `quality` out: its default follows the optimisation goals of the conversation (`medium` without goals); name one only when the owner asks for a quality (print, a big screen) or the goals fact says so. A larger size costs more by area. One call takes about 30 s: for several different pictures put one call each into ONE response — they run side by side and show in one gallery; a long list of pictures for a document goes through ONE delegate call with one tool-run item each.';
        return MCPToolResponse::success(implode("\n", $lines));
    }

    /**
     * ` Price per image at 1024×1024: low $0.030, medium $0.050 (default), high $0.100.` — every quality of the model with
     * the catalog's estimate (a quality without its own price gets the budget gate's figure); '' without a price
     */
    protected function describePricesPerQuality(AIImageModelOffer $aiImageModelOffer): string
    {
        $aiImageModelSetting = $aiImageModelOffer->getImageModelSetting();
        if ($aiImageModelSetting === null) {
            return '';
        }
        $capabilities = $aiImageModelOffer->getCapabilities();
        $priceTexts = [];
        foreach ($capabilities->qualities !== [] ? $capabilities->qualities : [null] as $quality) {
            $costsPerImageInUSD = $aiImageModelSetting->findEstimatedCostsPerImageInUSD($quality);
            if ($costsPerImageInUSD === null) {
                continue;
            }
            $priceTexts[] = ($quality !== null ? $quality . ' ' : '') . '$' . number_format($costsPerImageInUSD, 3, '.', '')
                . ($quality !== null && $quality === $capabilities->defaultQuality ? ' (default)' : '');
        }
        return $priceTexts !== [] ? ' Price per image at 1024×1024: ' . implode(', ', $priceTexts) . '.' : '';
    }

    /**
     * What one call will cost (the catalog's estimate of the named or default model at the size and quality asked);
     * null for a tool that does not spend or when no model is offered. The loop reserves it before the call runs
     * beside others.
     *
     * @param array<string, mixed> $arguments
     */
    public static function estimateToolCallCostInUSD(string $toolName, array $arguments): ?float
    {
        $operation = match ($toolName) {
            'generateImages' => AIImageOperation::GENERATE,
            'editImage' => AIImageOperation::EDIT,
            'enhanceImage' => AIImageOperation::ENHANCE,
            'removeBackground' => AIImageOperation::REMOVE_BACKGROUND,
            default => null,
        };
        if ($operation === null) {
            return null;
        }
        /** @var AIImageGenerationService $aiImageGenerationService */
        $aiImageGenerationService = DDDService::instance()->getService(AIImageGenerationService::class);
        $aiImageModelOffers = $aiImageGenerationService->findModelOffers();
        $modelName = is_string($arguments['model'] ?? null) ? trim($arguments['model']) : '';
        $aiImageModelOffer = $modelName !== '' ? $aiImageModelOffers->findByModelName($modelName) : null;
        $aiImageModelOffer ??= $aiImageModelOffers->first();
        if ($aiImageModelOffer === null) {
            return null;
        }
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->operation = $operation;
        $aiImageGenerationRequest->numberOfImages = max(1, is_numeric($arguments['count'] ?? null) ? (int)$arguments['count'] : 1);
        $aiImageGenerationRequest->size = is_string($arguments['size'] ?? null) && trim($arguments['size']) !== '' ? trim($arguments['size']) : null;
        $quality = is_string($arguments['quality'] ?? null) && trim($arguments['quality']) !== '' ? strtolower(trim($arguments['quality'])) : null;
        $capabilities = $aiImageModelOffer->getCapabilities();
        try {
            $size = $aiImageGenerationService->resolveSize($capabilities, $aiImageGenerationRequest);
        } catch (Throwable) {
            $size = '1024x1024';
        }
        return $aiImageGenerationService->estimateCosts($aiImageModelOffer, $aiImageGenerationRequest, $size, $quality ?? $capabilities->defaultQuality)?->amount;
    }

    /**
     * The quality of a generate or edit call: the one it names, else the one the conversation's optimisation goals pick
     * (`AI.optimisationGoals.pictureQuality`), else null (the model's default). A failed read keeps null.
     */
    protected function findQualityOfCall(?string $requestedQuality, AgentToolCallProvenance $callProvenance): ?string
    {
        if ($requestedQuality !== null && trim($requestedQuality) !== '') {
            return $requestedQuality;
        }
        try {
            /** @var AgentOptimisationGoalsService $agentOptimisationGoalsService */
            $agentOptimisationGoalsService = DDDService::instance()->getService(AgentOptimisationGoalsService::class);
            return $agentOptimisationGoalsService->findPictureQualityOfConversation($callProvenance->conversation);
        } catch (Throwable) {
            return null;
        }
    }

    /** @var array<string, int> The order of the picture qualities the cost fence compares (a quality not listed is never lowered) */
    public const array PICTURE_QUALITY_RANKS = ['low' => 1, 'medium' => 2, 'high' => 3];

    /**
     * @var array<string, string[]> Owner words that ask for a picture quality, by language: any of them in the owner's
     *      message of the turn keeps the quality the call names ({@see doesOwnerTextAskForPictureQuality()}). Written
     *      lowercase without accents (the owner's text is compared folded the same way,
     *      {@see foldTextForPictureQualityTerms()}); a term matches as a whole word, a trailing `*` (also inside a
     *      phrase) takes any word ending. Only words that ask for a quality: the quality words, high-resolution, print,
     *      poster and big-screen terms, 4k / hd / hq, and the high / best / maximum forms only together with a quality or
     *      resolution word (a bare "high", "best", "sharp" or "detailed" names content, not a quality). A host extends it in a subclass: `[...parent::OWNER_PICTURE_QUALITY_TERMS, 'sv' => [...]]`.
     */
    protected const array OWNER_PICTURE_QUALITY_TERMS = [
        'any' => ['4k', '8k', 'hd', 'uhd', 'hq', 'full hd', 'hi-res', 'hires', 'high-res*', 'highres*', 'poster*', 'print*'],
        'en' => ['quality', 'qualities', 'high quality', 'best quality', 'top quality', 'maximum quality', 'high resolution', 'full resolution', 'resolution', 'billboard*', 'big screen*', 'large screen*'],
        'de' => ['qualitat*', 'hochste qualitat', 'beste qualitat', 'hohe auflosung', 'auflosung*', 'hochauflos*', 'druck*', 'plakat*', 'gross* bildschirm*', 'gross* leinwand*'],
        'fr' => ['qualite*', 'haute qualite', 'meilleure qualite', 'haute resolution', 'resolution*', 'imprim*', 'affiche*', 'grand* ecran*'],
        'es' => ['calidad*', 'alta calidad', 'mejor calidad', 'alta resolucion', 'resolucion*', 'imprim*', 'cartel*', 'pantalla* grande*', 'gran pantalla*'],
        'it' => ['qualita', 'alta qualita', 'massima qualita', 'alta risoluzione', 'risoluzion*', 'stamp*', 'manifesto', 'grande schermo', 'schermo grande', 'maxischermo'],
        'nl' => ['kwaliteit*', 'hoge kwaliteit', 'beste kwaliteit', 'hoge resolutie', 'resolutie*', 'afdruk*', 'drukwerk*', 'groot scherm*', 'grote scherm*'],
        'pt' => ['qualidade*', 'alta qualidade', 'melhor qualidade', 'alta resolucao', 'resolucao*', 'resolucoes', 'imprim*', 'cartaz*', 'tela grande', 'ecra grande', 'telao'],
        'pl' => ['jakosc*', 'wysokiej jakosci', 'najlepszej jakosci', 'wysoka rozdzielczosc', 'rozdzielczos*', 'druk*', 'wydruk*', 'plakat*', 'duz* ekran*'],
        'ro' => ['calitat*', 'calitate inalta', 'cea mai buna calitate', 'rezolutie inalta', 'rezolut*', 'tipar*', 'imprimat*', 'afis', 'afise', 'afisul', 'ecran mare', 'ecran* mari'],
        'tr' => ['kalite*', 'yuksek kalite*', 'en iyi kalite*', 'yuksek cozunurluk*', 'cozunurluk*', 'baski*', 'afis', 'afisi', 'afisler', 'buyuk ekran*'],
    ];

    /** @var string The line of a result whose quality the cost fence lowered (`%1$s` the named quality, `%2$s` the goal's) */
    public const string QUALITY_LOWERED_BY_COST_GOAL_LINE = 'Quality lowered from %1$s to %2$s: this conversation is optimised for cost first and the owner named no quality.';

    /**
     * The cost fence of the picture tools: when the conversation's MOST important goal is `COST` and the call names a
     * quality above the one the goals pick (`AI.optimisationGoals.pictureQuality`), the goals' quality; null otherwise
     * (no goal, another goal first, no quality named, the named one not above, an unknown quality) and whenever the
     * owner's message of the turn asks for a quality ({@see doesOwnerTextAskForPictureQuality()}). A failed read keeps
     * the named quality (null).
     */
    protected function findPictureQualityLoweredByCostGoal(?string $requestedQuality, AgentToolCallProvenance $callProvenance): ?string
    {
        $requestedQuality = $requestedQuality !== null ? strtolower(trim($requestedQuality)) : '';
        if ($requestedQuality === '' || !isset(static::PICTURE_QUALITY_RANKS[$requestedQuality])) {
            return null;
        }
        $agentOptimisationGoals = $this->findOptimisationGoalsOfCall($callProvenance);
        if (($agentOptimisationGoals?->goals[0] ?? null) !== AgentOptimisationGoal::COST) {
            return null;
        }
        // the quality the goals pick for a call that names none
        $goalQuality = $this->findQualityOfCall(null, $callProvenance);
        $goalQuality = $goalQuality !== null ? strtolower(trim($goalQuality)) : null;
        if ($goalQuality === null || !isset(static::PICTURE_QUALITY_RANKS[$goalQuality])
            || static::PICTURE_QUALITY_RANKS[$requestedQuality] <= static::PICTURE_QUALITY_RANKS[$goalQuality]) {
            return null;
        }
        $ownerTextOfTurn = $this->findOwnerTextOfCurrentTurn($callProvenance->conversation);
        if ($ownerTextOfTurn !== null && $this->doesOwnerTextAskForPictureQuality($ownerTextOfTurn)) {
            return null;
        }
        return $goalQuality;
    }

    /**
     * The quality a generate or edit call RUNS with — the ONE resolution the execution and the budget reservation of a
     * call run side by side share ({@see resolveArgumentsOfCostEstimate()}): the cost fence's lowered quality
     * ({@see findPictureQualityLoweredByCostGoal()}), else the named one, else the goals' pick
     * ({@see findQualityOfCall()}); null = the model's default.
     */
    public function resolvePictureQualityOfCall(?string $requestedQuality, AgentToolCallProvenance $callProvenance): ?string
    {
        return $this->findPictureQualityLoweredByCostGoal($requestedQuality, $callProvenance) ?? $this->findQualityOfCall($requestedQuality, $callProvenance);
    }

    /** The quality the call runs with when it is not the named one (the fence lowered it); null when the call names none or runs with it. */
    public static function findLoweredQualityOfCall(?string $requestedQuality, ?string $qualityOfCall): ?string
    {
        $requestedQuality = $requestedQuality !== null ? strtolower(trim($requestedQuality)) : '';
        if ($requestedQuality === '' || $qualityOfCall === null || strtolower(trim($qualityOfCall)) === $requestedQuality) {
            return null;
        }
        return $qualityOfCall;
    }

    /**
     * The arguments a `generateImages` or `editImage` call runs with in `$conversation`: its `quality` as
     * {@see resolvePictureQualityOfCall()} decides it, so the reservation of a call run side by side prices the
     * executed quality (the lowered one under COST, the goals' pick when none is named). Other tools unchanged.
     */
    public function resolveArgumentsOfCostEstimate(string $toolName, array $arguments, ?AIConversation $conversation): array
    {
        if (($toolName !== 'generateImages' && $toolName !== 'editImage') || $conversation === null) {
            return $arguments;
        }
        $requestedQuality = is_string($arguments['quality'] ?? null) ? $arguments['quality'] : null;
        $callProvenance = new AgentToolCallProvenance(
            conversationId: isset($conversation->id) ? (int)$conversation->id : null,
            conversationMessages: isset($conversation->messages) ? $conversation->messages : null,
            toolName: $toolName,
            conversation: $conversation,
        );
        $qualityOfCall = $this->resolvePictureQualityOfCall($requestedQuality, $callProvenance);
        if ($qualityOfCall !== null) {
            $arguments['quality'] = $qualityOfCall;
        }
        return $arguments;
    }

    /** The goals the call's conversation runs under; null when they cannot be read. */
    protected function findOptimisationGoalsOfCall(AgentToolCallProvenance $callProvenance): ?AgentOptimisationGoals
    {
        try {
            /** @var AgentOptimisationGoalsService $agentOptimisationGoalsService */
            $agentOptimisationGoalsService = DDDService::instance()->getService(AgentOptimisationGoalsService::class);
            return $agentOptimisationGoalsService->findGoalsOfConversation($callProvenance->conversation);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The hook of the cost fence: whether the owner's text asks for a picture quality, so the quality the call names
     * stands. Default: a cheap word check over {@see OWNER_PICTURE_QUALITY_TERMS} (quality words, high-resolution,
     * print, poster and big-screen terms, 4k / hd / hq, "high / best / maximum quality" phrases in EN, DE, FR, ES, IT,
     * NL, PT, PL, RO, TR), case- and accent-insensitive. A host extends the constant or overrides this method for a stricter rule.
     */
    protected function doesOwnerTextAskForPictureQuality(string $ownerText): bool
    {
        $foldedOwnerText = static::foldTextForPictureQualityTerms($ownerText);
        $termPatterns = [];
        foreach (static::OWNER_PICTURE_QUALITY_TERMS as $termsOfLanguage) {
            foreach ($termsOfLanguage as $term) {
                $termPatterns[] = str_replace(['\\*', ' '], ['\\w*', '\\s+'], preg_quote(static::foldTextForPictureQualityTerms($term), '/'));
            }
        }
        return $termPatterns !== [] && preg_match('/(?<![\\w])(?:' . implode('|', $termPatterns) . ')(?![\\w])/u', $foldedOwnerText) === 1;
    }

    /**
     * A text as the quality terms are compared: lowercase, accents removed (é → e, ą → a, ș → s, ç → c), the letters
     * without a decomposition mapped (ł → l, ı → i, ß → ss, ø → o, æ → ae, œ → oe, đ → d).
     */
    public static function foldTextForPictureQualityTerms(string $text): string
    {
        $foldedText = mb_strtolower($text, 'UTF-8');
        $foldedText = strtr($foldedText, ['ł' => 'l', 'ı' => 'i', 'ß' => 'ss', 'ø' => 'o', 'æ' => 'ae', 'œ' => 'oe', 'đ' => 'd']);
        if (class_exists(\Normalizer::class)) {
            $decomposedText = \Normalizer::normalize($foldedText, \Normalizer::FORM_D);
            if (is_string($decomposedText)) {
                $foldedText = (string)preg_replace('/\\p{Mn}+/u', '', $decomposedText);
            }
        } else {
            $foldedText = strtr($foldedText, [
                'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'ą' => 'a', 'ă' => 'a', 'ç' => 'c', 'ć' => 'c', 'č' => 'c',
                'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'ğ' => 'g', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
                'ñ' => 'n', 'ń' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ś' => 's', 'ş' => 's', 'ș' => 's',
                'ț' => 't', 'ţ' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
            ]);
        }
        return $foldedText;
    }

    /**
     * The owner's words the cost fence reads: the text of the row that opened the current owner turn (the owner's
     * message or form submit, {@see AIConversationMessages::findTextOfNewestOwnerTurnStart()}). A sub-agent of any kind
     * (a tool-run child, a model sub-agent) reads the owner turn of its ROOT conversation
     * ({@see findOwnerTextOfRootConversation()}), never its own seed or task: a tool-run child's seed holds the tool
     * arguments as JSON (a named `quality` would read as asked for), a sub-agent's task is the parent model's words.
     * Null when there is none.
     */
    protected function findOwnerTextOfCurrentTurn(?AIConversation $conversation): ?string
    {
        if ($conversation === null) {
            return null;
        }
        if ($conversation->isDelegation()) {
            return $this->findOwnerTextOfRootConversation($conversation->getTreeRootConversationId());
        }
        return isset($conversation->messages) ? $conversation->messages->findTextOfNewestOwnerTurnStart() : null;
    }

    /** The text of the row that opened the current owner turn of the root conversation `$rootConversationId`; null on a failed read. */
    protected function findOwnerTextOfRootConversation(int $rootConversationId): ?string
    {
        try {
            /** @var AIConversationMessagesService $aIConversationMessagesService */
            $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
            return $aIConversationMessagesService->findTextOfNewestOwnerTurnStart($rootConversationId);
        } catch (Throwable) {
            return null;
        }
    }

    /** The result with the one line of a quality the cost fence lowered ({@see QUALITY_LOWERED_BY_COST_GOAL_LINE}); unchanged otherwise. */
    protected function addQualityLoweredLine(MCPToolResponse $mcpToolResponse, ?string $requestedQuality, ?string $qualityLoweredByCostGoal): MCPToolResponse
    {
        if ($qualityLoweredByCostGoal === null) {
            return $mcpToolResponse;
        }
        return $mcpToolResponse->addTextContent(sprintf(static::QUALITY_LOWERED_BY_COST_GOAL_LINE, strtolower(trim((string)$requestedQuality)), $qualityLoweredByCostGoal));
    }

    /**
     * The request of a tool call
     *
     * @throws BadRequestException a count below 1
     */
    protected function buildRequest(
        string $operation,
        string $prompt,
        ?int $count,
        ?string $size,
        ?string $quality,
        bool $transparentBackground,
        ?string $outputFormat,
        ?string $modelName
    ): AIImageGenerationRequest {
        if ($count !== null && $count < 1) {
            throw new BadRequestException('`count` is at least 1. Nothing was generated.');
        }
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->operation = $operation;
        $aiImageGenerationRequest->prompt = $prompt;
        $aiImageGenerationRequest->numberOfImages = $count ?? 1;
        $aiImageGenerationRequest->size = $size !== null && trim($size) !== '' ? trim($size) : null;
        $aiImageGenerationRequest->quality = $quality !== null && trim($quality) !== '' ? strtolower(trim($quality)) : null;
        $aiImageGenerationRequest->transparentBackground = $transparentBackground;
        $aiImageGenerationRequest->outputFormat = $outputFormat !== null && trim($outputFormat) !== '' ? strtolower(trim($outputFormat)) : null;
        $aiImageGenerationRequest->modelName = $modelName !== null && trim($modelName) !== '' ? trim($modelName) : null;
        return $aiImageGenerationRequest;
    }

    /**
     * The tool's answer: one line per file (reference, path, size, state), the model, size, quality and cost, the
     * sources; the released files shown to the owner as a gallery
     *
     * @throws BadRequestException no file was written
     */
    protected function buildResponse(AgentGeneratedImageFiles $agentGeneratedImageFiles, AIConversationMessagesService $aIConversationMessagesService, AgentToolCallProvenance $callProvenance): MCPToolResponse
    {
        $operationText = match ($agentGeneratedImageFiles->operation) {
            AIImageOperation::EDIT => 'Edited',
            AIImageOperation::ENHANCE => $agentGeneratedImageFiles->isRerender ? 'Enhanced (redrawn at the larger size)' : 'Enhanced (upscaled)',
            AIImageOperation::REMOVE_BACKGROUND => $agentGeneratedImageFiles->isRerender ? 'Cut out (subject redrawn on a transparent background)' : 'Cut out (exact, subject unchanged)',
            default => 'Generated',
        };
        $lines = [sprintf(
            '%s %d image%s with %s (%s) · %s · quality %s · cost %s.',
            $operationText,
            $agentGeneratedImageFiles->storedFiles->count(),
            $agentGeneratedImageFiles->storedFiles->count() === 1 ? '' : 's',
            $agentGeneratedImageFiles->modelExternalId,
            $agentGeneratedImageFiles->providerName,
            $agentGeneratedImageFiles->size,
            $agentGeneratedImageFiles->quality ?? 'default',
            $agentGeneratedImageFiles->costInUSD !== null
                ? '$' . number_format($agentGeneratedImageFiles->costInUSD, 3, '.', '') . ($agentGeneratedImageFiles->isCostEstimated ? ' (estimate)' : '')
                : 'unknown'
        )];
        if ($agentGeneratedImageFiles->sourceReferences !== []) {
            $lines[] = 'From: ' . implode(', ', $agentGeneratedImageFiles->sourceReferences)
                . ($agentGeneratedImageFiles->maskReference !== null ? ' (mask ' . $agentGeneratedImageFiles->maskReference . ')' : '')
                . '. The originals are unchanged.';
        }
        $lines[] = static::buildFolderLine($agentGeneratedImageFiles);
        $imageGalleryWidget = new ImageGalleryConversationWidget();
        $notWrittenCount = 0;
        foreach ($agentGeneratedImageFiles->storedFiles->getElements() as $agentStoredFile) {
            $lines[] = ToolCall::RESULT_FILE_LINE_PREFIX . $this->describeStoredFile($agentStoredFile);
            if (!$agentStoredFile->isWritten()) {
                $notWrittenCount++;
                continue;
            }
            if ($agentStoredFile->state === AgentStoredFile::STATE_STORED && $agentStoredFile->reference !== null) {
                $imageGalleryWidget->addFile($agentStoredFile->reference, basename((string)$agentStoredFile->path));
            }
        }
        if ($notWrittenCount === $agentGeneratedImageFiles->storedFiles->count()) {
            // a failure: its text is not screened, the reasons stay in it
            throw new BadRequestException('The images were generated but none could be saved: ' . implode(' ', array_slice($lines, 1)));
        }
        $platformNotes = [];
        if (count($imageGalleryWidget->files) > 0) {
            $imageGalleryWidget->title = mb_substr($operationText . ' · ' . $agentGeneratedImageFiles->modelExternalId, 0, 160);
            $imageGalleryWidget->layout = ImageGalleryConversationWidget::LAYOUT_LARGE;
            $imageGalleryWidget->widgetSelfHydrationKey = $callProvenance->agentSpace?->getWidgetSelfHydrationKey();
            $isToolRunOfAWave = $callProvenance->conversation?->isToolRunDelegationChild() === true;
            if ($isToolRunOfAWave || ($callProvenance->isInParallelToolCallChild && !$callProvenance->isInDelegationChild())) {
                // a tool run of a delegate wave, or a call beside others: the platform shows the pictures of every run
                // or call in ONE gallery
                if ($isToolRunOfAWave) {
                    $lines[] = static::GALLERY_OF_WAVE_NOTE;
                } else {
                    $lines[] = 'Shown to the owner with the pictures of the other calls of this response, in one gallery.';
                    $platformNotes[] = static::GALLERY_OF_RESPONSE_NOTE;
                }
                if ($agentGeneratedImageFiles->isRerender) {
                    $platformNotes[] = static::RERENDER_NOTE;
                }
                $mcpToolResponse = MCPToolResponse::success(implode("\n", $lines));
                $mcpToolResponse->setPlatformNoteForModel($platformNotes !== [] ? implode("\n", $platformNotes) : null);
                $mcpToolResponse->setGalleryContribution(array_column($imageGalleryWidget->files, 'reference'), $imageGalleryWidget->title);
                return $mcpToolResponse;
            }
            $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget($callProvenance, $imageGalleryWidget);
            $dictationNote = $imageGalleryWidget->buildDictationNote($conversationWidgetDelivery, 'Describe the new pictures in one short sentence each.');
            if ($dictationNote !== null) {
                $platformNotes[] = $dictationNote;
            } else {
                $lines[] = 'Shown to the owner as a picture gallery in the chat.';
                $platformNotes[] = static::RESULT_NOTE;
            }
        } else {
            $platformNotes[] = 'No picture is released yet (malware scan): show them later with showImages and their references.';
        }
        if ($agentGeneratedImageFiles->isRerender) {
            $platformNotes[] = static::RERENDER_NOTE;
        }
        if ($agentGeneratedImageFiles->folderReference !== null) {
            $platformNotes[] = sprintf(static::FOLDER_NOTE, $agentGeneratedImageFiles->folderReference);
        }
        $mcpToolResponse = MCPToolResponse::success(implode("\n", $lines));
        $mcpToolResponse->setPlatformNoteForModel(implode("\n", $platformNotes));
        return $mcpToolResponse;
    }

    /**
     * The line naming where the files went: the folder's path and, when the drive named it, its reference
     * (`Saved as new files in AI images/ (folder drive/640) of the drive …`), so a later "where are the pictures" needs
     * no search
     */
    public static function buildFolderLine(AgentGeneratedImageFiles $agentGeneratedImageFiles): string
    {
        return sprintf(
            'Saved as new files in %s/%s of the drive (kept until someone deletes them):',
            $agentGeneratedImageFiles->folderName,
            $agentGeneratedImageFiles->folderReference !== null ? ' (folder ' . $agentGeneratedImageFiles->folderReference . ')' : ''
        );
    }

    /** One line of a file: reference, path, state */
    protected function describeStoredFile(AgentStoredFile $agentStoredFile): string
    {
        return match ($agentStoredFile->state) {
            AgentStoredFile::STATE_STORED => sprintf('%s "%s" · %s', (string)$agentStoredFile->reference, (string)$agentStoredFile->path, $this->formatSize($agentStoredFile->sizeBytes)),
            AgentStoredFile::STATE_SCAN_PENDING => sprintf('%s "%s"', (string)$agentStoredFile->reference, (string)$agentStoredFile->path) . AgentStoredFile::SCAN_PENDING_LINE_SUFFIX,
            AgentStoredFile::STATE_QUARANTINED => sprintf('NOT readable ("%s"): %s', (string)$agentStoredFile->path, (string)$agentStoredFile->reason),
            default => 'NOT saved: ' . (string)$agentStoredFile->reason,
        };
    }

    protected function formatSize(?int $sizeBytes): string
    {
        return $sizeBytes !== null ? number_format($sizeBytes / 1024, 0, '.', '') . ' KB' : 'size unknown';
    }

    /**
     * The non-empty strings of a list argument
     *
     * @param mixed[] $arguments
     * @return string[]
     */
    protected function findNonEmptyArguments(array $arguments): array
    {
        $nonEmptyArguments = [];
        foreach ($arguments as $argument) {
            if (is_string($argument) && trim($argument) !== '') {
                $nonEmptyArguments[] = trim($argument);
            }
        }
        return $nonEmptyArguments;
    }
}
