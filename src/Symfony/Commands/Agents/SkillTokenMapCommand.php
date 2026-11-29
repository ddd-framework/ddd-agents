<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillLoadCost;
use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillLoadCostRow;
use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillLoadCostRows;
use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillPurposeLoadCost;
use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillPurposeLoadCosts;
use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillSharedPackage;
use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillSignatureCost;
use DDD\Domain\AI\Entities\Skills\Catalog\Costs\AISkillToolSignatureCost;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentCallToolDelivery;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalog;
use DDD\Domain\AI\Services\AIPromptsService;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogEntry;
use DDD\Domain\AI\Services\Skills\AISkillsService;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSharedBlocks;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogToolComponents;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillToolDocumentation;
use DDD\Domain\AI\Services\Skills\AISkillCatalogDocService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Token-size CARTOGRAPHY of the agent's skill surface: the per-turn context cost the model ingests when a skill is
 * loaded, decomposed Skill → Package → Function (tool), plus the skill's instruction (`.md`) block. The
 * tool-definition tokens are measured from the EXACT wire schema the loop sends — `ToolDefinitions::forPackages()
 * ->toOpenAiToolSchema()` (the same call as {@see \DDD\Domain\AI\Services\Conversations\AIConversationAgentService} buildToolSchemas)
 * — not the /documentation shape, so the numbers are the real per-turn cost.
 *
 * It aggregates every skill of the catalog ({@see AISkillCatalogDocService::buildSkillCatalog()}) and ranks the
 * heaviest tools and instruction blocks. Read-only (reflection and the skill `.md` files, no database) — no account
 * needed.
 *
 *   php bin/console app:agent:skill-token-map                         # full tree, heaviest-first, + rankings
 *   php bin/console app:agent:skill-token-map --json                  # machine-readable (feed the register / a diff)
 *   php bin/console app:agent:skill-token-map --tool=getOrders        # one tool + component breakdown
 *   php bin/console app:agent:skill-token-map --tool=getOrders --doc        # + the EXACT wire schema the model receives
 *   php bin/console app:agent:skill-token-map --shared-blocks         # the two once-per-turn shared system blocks
 *   php bin/console app:agent:skill-token-map --purposes              # the skill part at the start of every purpose's conversation
 *   php bin/console app:agent:skill-token-map --top=15                # how many entries in the ranking sections
 *   php bin/console app:agent:skill-token-map --base-load             # what every call carries: base skills + catalog lines
 *   php bin/console app:agent:skill-token-map --combination=A,B,C     # union cost of these skills (+ the base), each schema once
 */
#[AsCommand(
    name: 'app:agent:skill-token-map',
    aliases: ['app:ai-agent:skill-token-map'],
    description: 'Map the per-turn token size of every agent skill, decomposed by package then by function (tool).'
)]
class SkillTokenMapCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('json', null, InputOption::VALUE_NONE, 'Emit the map as JSON instead of the human tree')
            ->addOption('top', null, InputOption::VALUE_REQUIRED, 'How many rows in the ranking sections (default 12)', '12')
            ->addOption('detail', null, InputOption::VALUE_NONE, 'Decompose EACH function into its token components: description, each input parameter, and each shared $def (where the nested-DTO bloat lives)')
            ->addOption('skill', null, InputOption::VALUE_REQUIRED, 'Only this skill (dotted name, e.g. Orders.Overview) — scopes the tree (rankings still global)')
            ->addOption('tool', null, InputOption::VALUE_REQUIRED, 'Only this tool/function name — implies --detail, scopes the tree to it')
            ->addOption('doc', null, InputOption::VALUE_NONE, 'With --tool=<name>: dump that tool\'s FULL wire schema (the exact JSON-Schema the model receives) + its component breakdown — for inspecting where a tool\'s tokens actually sit')
            ->addOption('shared-blocks', null, InputOption::VALUE_NONE, 'Dump the two once-per-turn shared system blocks (QueryOptions syntax + shared request parameters) with their token cost + rendered markdown')
            ->addOption('base-load', null, InputOption::VALUE_NONE, 'The skill part every call carries: the base skills (config AI.baseSkills, tools counted once) and the catalog lines of the offered roots without them')
            ->addOption('combination', null, InputOption::VALUE_REQUIRED, 'Comma-separated skill names: the union cost of loading them together with the base skills (instructions + every tool schema counted once), and which packages several of them bind')
            ->addOption('purposes', null, InputOption::VALUE_NONE, 'The skill part at the start of each registered purpose\'s conversation: the base skills plus the purpose\'s preloadSkillNames loaded, the catalog lines of the roots it still offers (its rail when it has one); the purpose text is not counted')
            ->addOption('signature-form', null, InputOption::VALUE_NONE, 'With --skill=<name>: each tool of the skill as the wire schema (toolDelivery native) and as the compact signature the callTool delivery sends, with both token counts');
    }

    /**
     * Prints the token map, one tool's wire schema or the shared blocks.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $aISkillCatalogDocService = $this->getAISkillCatalogDocService();
        $top = max(1, (int)$input->getOption('top'));
        $skillFilter = $input->getOption('skill') !== null ? (string)$input->getOption('skill') : null;
        $toolFilter = $input->getOption('tool') !== null ? (string)$input->getOption('tool') : null;
        $detail = (bool)$input->getOption('detail') || $toolFilter !== null;
        $json = (bool)$input->getOption('json');

        // Headless dump of the two once-per-turn shared system blocks (QueryOptions syntax + shared request params).
        if ($input->getOption('shared-blocks')) {
            $sharedBlocks = $aISkillCatalogDocService->buildSharedBlocks();
            if ($json) {
                $output->writeln((string)json_encode($sharedBlocks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                return Command::SUCCESS;
            }
            $this->renderSharedBlocks($sharedBlocks, $output);
            return Command::SUCCESS;
        }

        // Headless dump of ONE tool's full wire schema + component breakdown (the exact thing the model receives).
        if ($input->getOption('doc')) {
            if ($toolFilter === null) {
                $output->writeln('<error>--doc requires --tool=<toolName> (e.g. --tool=getOrders --doc)</error>');
                return Command::FAILURE;
            }
            $toolDocumentation = $aISkillCatalogDocService->buildToolDocumentation($toolFilter);
            if ($toolDocumentation === null) {
                $output->writeln(sprintf('<error>Tool not found in the catalog: %s</error>', $toolFilter));
                return Command::FAILURE;
            }
            if ($json) {
                $output->writeln((string)json_encode($toolDocumentation, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                return Command::SUCCESS;
            }
            $this->renderToolDocumentation($toolDocumentation, $output);
            return Command::SUCCESS;
        }

        $catalog = $aISkillCatalogDocService->buildSkillCatalog();

        if ($input->getOption('signature-form')) {
            if ($skillFilter === null) {
                $output->writeln('<error>--signature-form requires --skill=<name> (e.g. --skill=Agent.Tasks --signature-form)</error>');
                return Command::FAILURE;
            }
            $signatureCost = $this->buildSignatureCost($catalog, $skillFilter);
            if ($json) {
                $output->writeln((string)json_encode($signatureCost, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                return Command::SUCCESS;
            }
            $this->renderSignatureCost($signatureCost, $output);
            return $signatureCost->tools->count() > 0 ? Command::SUCCESS : Command::FAILURE;
        }

        if ($input->getOption('purposes')) {
            $purposeLoadCosts = $this->buildPurposeLoadCosts($catalog);
            if ($json) {
                $output->writeln((string)json_encode($purposeLoadCosts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                return Command::SUCCESS;
            }
            $this->renderPurposeLoadCosts($purposeLoadCosts, $output);
            return Command::SUCCESS;
        }

        $combinationOption = $input->getOption('combination');
        if ($input->getOption('base-load') || $combinationOption !== null) {
            $combinationSkillNames = $combinationOption !== null
                ? array_values(array_filter(array_map('trim', explode(',', (string)$combinationOption))))
                : [];
            $loadCost = $this->buildLoadCost($catalog, $combinationSkillNames);
            if ($json) {
                $output->writeln((string)json_encode($loadCost, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                return Command::SUCCESS;
            }
            $this->renderLoadCost($loadCost, $output);
            return $loadCost->unknownSkillNames === [] ? Command::SUCCESS : Command::FAILURE;
        }

        if ($json) {
            $output->writeln((string)json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return Command::SUCCESS;
        }

        $this->renderTree($catalog, $output, $detail, $skillFilter, $toolFilter);
        if ($skillFilter === null && $toolFilter === null) {
            $this->renderRankings($catalog, $top, $output);
        }
        return Command::SUCCESS;
    }

    protected function renderTree(AISkillCatalog $catalog, OutputInterface $output, bool $detail = false, ?string $skillFilter = null, ?string $toolFilter = null): void
    {
        $output->writeln('<info>Agent skill token map</info> — per-turn cost when a skill is loaded (wire schema, GPT-3 BPE tokenizer), heaviest first');
        $output->writeln('');
        foreach ($catalog->skills as $skill) {
            if ($skillFilter !== null && strcasecmp($skill->name, $skillFilter) !== 0) {
                continue;
            }
            $output->writeln(sprintf(
                '<info>%-34s</info> %6s tok   <fg=gray>(instruction %s + tools %s · %d tools)</>',
                $skill->name,
                number_format($skill->total),
                number_format($skill->instructionTokens),
                number_format($skill->toolDefTokens),
                $skill->toolCount,
            ));
            foreach ($skill->packages as $package) {
                $output->writeln(sprintf(
                    '  %-32s %6s tok  <fg=gray>(%d tools)</>',
                    $package->name,
                    number_format($package->total),
                    $package->toolCount,
                ));
                foreach ($package->tools as $tool) {
                    if ($toolFilter !== null && strcasecmp($tool->name, $toolFilter) !== 0) {
                        continue;
                    }
                    $output->writeln(sprintf('      %-30s %6s tok', $tool->name, number_format($tool->tokens)));
                    if ($detail && $tool->components !== null) {
                        $this->renderComponents($tool->components, $output);
                    }
                }
            }
            $output->writeln('');
        }
    }

    /**
     * The 4th level: where a single function's tokens live (description · each input parameter · each shared $def).
     */
    protected function renderComponents(AISkillCatalogToolComponents $components, OutputInterface $output): void
    {
        $output->writeln(sprintf('          <fg=gray>· description</>          %6s tok', number_format($components->description)));
        foreach ($components->parameters as $name => $tokens) {
            $output->writeln(sprintf('          <fg=gray>· param</>  %-18s %6s tok', $this->truncate((string)$name, 18), number_format((int)$tokens)));
        }
        foreach ($components->defs as $name => $tokens) {
            $output->writeln(sprintf('          <fg=gray>· $def</>   %-18s %6s tok', $this->truncate((string)$name, 18), number_format((int)$tokens)));
        }
        $output->writeln(sprintf('          <fg=gray>· envelope (structural)</>  %6s tok', number_format($components->envelope)));
    }

    protected function truncate(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }

    /** `--shared-blocks`: the two once-per-turn system blocks (factored OUT of the per-tool schemas) with cost + markdown. */
    protected function renderSharedBlocks(AISkillCatalogSharedBlocks $sharedBlocks, OutputInterface $output): void
    {
        $output->writeln('<info>Shared system blocks</info> — emitted ONCE in the agent system context (not per tool), GPT-3 BPE');
        $output->writeln('');
        foreach ($sharedBlocks->blocks as $block) {
            $output->writeln(sprintf('<info>%s</info>  %s tok   <fg=gray>(%s)</>', $block->title, number_format($block->tokens), $block->key));
            $output->writeln($block->markdown);
            $output->writeln('');
        }
    }

    /** `--tool=X --doc`: ONE tool's component breakdown + the exact wire JSON-Schema the model receives. */
    protected function renderToolDocumentation(AISkillToolDocumentation $toolDocumentation, OutputInterface $output): void
    {
        $output->writeln(sprintf(
            '<info>%s</info>  %s tok/turn   <fg=gray>(skill %s · package %s)</>',
            $toolDocumentation->name,
            number_format($toolDocumentation->tokens),
            $toolDocumentation->skill,
            $toolDocumentation->package,
        ));
        $output->writeln('');
        $output->writeln('<info>── component breakdown ──</info>');
        $this->renderComponents($toolDocumentation->components, $output);
        $output->writeln('');
        $output->writeln('<info>── wire schema (the exact JSON-Schema the model receives) ──</info>');
        $output->writeln((string)json_encode($toolDocumentation->openAiToolSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * The skill part of the prompt for the base skills plus `$combinationSkillNames`: each skill's instruction, every
     * tool schema once (a tool two skills bring is paid once), the catalog lines of the offered roots that are no base
     * skill, and the packages bound by more than one skill of the set.
     *
     * @param string[] $combinationSkillNames
     * @return AISkillLoadCost
     */
    /**
     * @param AISkillCatalog $catalog
     * @param string[] $combinationSkillNames the skills loaded beside the base skills
     * @param string[]|null $offeredRootSkillNames the roots whose catalog line counts; null = every offered root
     * @return AISkillLoadCost
     */
    public function buildLoadCost(AISkillCatalog $catalog, array $combinationSkillNames, ?array $offeredRootSkillNames = null): AISkillLoadCost
    {
        /** @var AISkillsService $aISkillsService */
        $aISkillsService = DDDService::instance()->getService(AISkillsService::class);
        $baseSkillNames = $aISkillsService->getBaseSkillNames();
        /** @var AISkillCatalogEntry[] $entriesByName */
        $entriesByName = [];
        foreach ($catalog->skills as $skillEntry) {
            $entriesByName[$skillEntry->name] = $skillEntry;
        }
        $catalogLineTokens = 0;
        $catalogLineCount = 0;
        foreach ($catalog->skills as $skillEntry) {
            if ($skillEntry->isSubSkill || in_array($skillEntry->name, $baseSkillNames, true)) {
                continue;
            }
            if ($offeredRootSkillNames === null ? $skillEntry->isPurposeBound : !in_array($skillEntry->name, $offeredRootSkillNames, true)) {
                continue;
            }
            $catalogLineTokens += $skillEntry->catalogLineTokens;
            $catalogLineCount++;
        }
        $unknownSkillNames = [];
        $loadedSkillNames = [];
        foreach (array_merge($baseSkillNames, $combinationSkillNames) as $skillName) {
            if (!isset($entriesByName[$skillName])) {
                $unknownSkillNames[] = $skillName;
                continue;
            }
            $loadedSkillNames[$skillName] = true;
        }
        $instructionTokens = 0;
        $toolTokensByName = [];
        $skillNamesByPackageName = [];
        $skillRows = new AISkillLoadCostRows();
        foreach (array_keys($loadedSkillNames) as $skillName) {
            $skillEntry = $entriesByName[$skillName];
            $instructionTokens += $skillEntry->instructionTokens;
            $newToolTokens = 0;
            foreach ($skillEntry->getToolTokensByName() as $toolName => $toolTokens) {
                if (!isset($toolTokensByName[$toolName])) {
                    $newToolTokens += (int)$toolTokens;
                }
                $toolTokensByName[$toolName] = (int)$toolTokens;
            }
            foreach ($skillEntry->packages as $packageEntry) {
                $skillNamesByPackageName[$packageEntry->name][] = $skillName;
            }
            $skillRow = new AISkillLoadCostRow();
            $skillRow->skill = (string)$skillName;
            $skillRow->isBaseSkill = in_array($skillName, $baseSkillNames, true);
            $skillRow->instructionTokens = $skillEntry->instructionTokens;
            $skillRow->toolDefTokens = $skillEntry->toolDefTokens;
            $skillRow->newToolDefTokens = $newToolTokens;
            $skillRows->add($skillRow);
        }
        $loadCost = new AISkillLoadCost();
        foreach ($skillNamesByPackageName as $packageName => $skillNames) {
            if (count($skillNames) > 1) {
                $sharedPackage = new AISkillSharedPackage();
                $sharedPackage->packageName = (string)$packageName;
                $sharedPackage->skillNames = $skillNames;
                $loadCost->packagesBoundBySeveralSkills->add($sharedPackage);
            }
        }
        $loadCost->baseSkillNames = $baseSkillNames;
        $loadCost->combinationSkillNames = $combinationSkillNames;
        $loadCost->unknownSkillNames = $unknownSkillNames;
        $loadCost->catalogLineCount = $catalogLineCount;
        $loadCost->catalogLineTokens = $catalogLineTokens;
        $loadCost->skills = $skillRows;
        $loadCost->instructionTokens = $instructionTokens;
        $loadCost->toolCount = count($toolTokensByName);
        $loadCost->toolDefTokens = array_sum($toolTokensByName);
        $loadCost->total = $catalogLineTokens + $instructionTokens + $loadCost->toolDefTokens;
        return $loadCost;
    }

    /**
     * The skill part at the start of each registered purpose's conversation: the base skills plus the purpose's
     * `preloadSkillNames` loaded; the catalog lines of the roots the purpose still offers, which are the roots offered
     * under the purpose, bounded by its rail (`allowedLoadSkillNames`) when it has one, without the preloaded ones.
     * A purpose that does not load is left out.
     *
     * @param AISkillCatalog $catalog
     * @return AISkillPurposeLoadCosts
     */
    public function buildPurposeLoadCosts(AISkillCatalog $catalog): AISkillPurposeLoadCosts
    {
        /** @var AISkillsService $aISkillsService */
        $aISkillsService = DDDService::instance()->getService(AISkillsService::class);
        /** @var AIConversationPurposesService $aIConversationPurposesService */
        $aIConversationPurposesService = DDDService::instance()->getService(AIConversationPurposesService::class);
        $purposeLoadCosts = new AISkillPurposeLoadCosts();
        $throwErrorsBefore = $aIConversationPurposesService->disableThrowErrors();
        try {
            foreach (AIConversationPurpose::getAllPurposeNames() as $purposeName) {
                $purpose = $aIConversationPurposesService->getPurposeByName($purposeName);
                if (!$purpose instanceof AIConversationPurpose) {
                    continue;
                }
                $offeredRootSkillNames = [];
                foreach ($aISkillsService->getCatalog()->filterByPurposeName($purposeName)->filterByInitiatorType(null)->getElements() as $offeredSkill) {
                    $offeredRootSkillNames[] = $offeredSkill->name;
                }
                if ($purpose->allowedLoadSkillNames !== []) {
                    $offeredRootSkillNames = array_values(array_intersect($offeredRootSkillNames, $purpose->getLoadableSkillNames()));
                }
                $offeredRootSkillNames = array_values(array_diff($offeredRootSkillNames, $purpose->preloadSkillNames));
                $purposeLoadCost = new AISkillPurposeLoadCost();
                $purposeLoadCost->purposeName = $purposeName;
                $purposeLoadCost->preloadSkillNames = $purpose->preloadSkillNames;
                $purposeLoadCost->hasRail = $purpose->allowedLoadSkillNames !== [];
                $purposeLoadCost->loadCost = $this->buildLoadCost($catalog, $purpose->preloadSkillNames, $offeredRootSkillNames);
                $purposeLoadCosts->add($purposeLoadCost);
            }
        } finally {
            $aIConversationPurposesService->restoreThrowErrors($throwErrorsBefore);
        }
        return $purposeLoadCosts;
    }

    protected function renderPurposeLoadCosts(AISkillPurposeLoadCosts $purposeLoadCosts, OutputInterface $output): void
    {
        $output->writeln('<info>Skill part at the start of each purpose</info> — base skills + preloaded skills + catalog lines of the roots still offered (wire schema, GPT-3 BPE; purpose text, system text and meta tools not counted)');
        foreach ($purposeLoadCosts->getElements() as $purposeLoadCost) {
            $loadCost = $purposeLoadCost->loadCost;
            $output->writeln(sprintf(
                '  %-34s %7s tok = catalog %6s (%2d lines%s) + instructions %6s + %3d tools %6s  preload: %s',
                $purposeLoadCost->purposeName,
                number_format($loadCost->total),
                number_format($loadCost->catalogLineTokens),
                $loadCost->catalogLineCount,
                $purposeLoadCost->hasRail ? ', rail' : '',
                number_format($loadCost->instructionTokens),
                $loadCost->toolCount,
                number_format($loadCost->toolDefTokens),
                $purposeLoadCost->preloadSkillNames === [] ? '—' : implode(', ', $purposeLoadCost->preloadSkillNames)
            ));
            foreach ($loadCost->unknownSkillNames as $unknownSkillName) {
                $output->writeln(sprintf('    <error>unknown preloaded skill: %s</error>', $unknownSkillName));
            }
        }
    }

    /**
     * The tools of one skill in the two forms a model call can carry them: the wire schema of the native tool delivery
     * and the compact signature of the callTool delivery ({@see AgentCallToolDelivery::renderToolAsSignature()}).
     *
     * @param AISkillCatalog $catalog
     * @param string $skillName
     * @return AISkillSignatureCost
     */
    public function buildSignatureCost(AISkillCatalog $catalog, string $skillName): AISkillSignatureCost
    {
        $aISkillCatalogDocService = $this->getAISkillCatalogDocService();
        $signatureCost = new AISkillSignatureCost();
        $signatureCost->skill = $skillName;
        foreach ($catalog->skills as $skill) {
            if (strcasecmp($skill->name, $skillName) !== 0) {
                continue;
            }
            foreach ($skill->packages as $package) {
                foreach ($package->tools as $tool) {
                    $toolDocumentation = $aISkillCatalogDocService->buildToolDocumentation($tool->name);
                    $signature = $toolDocumentation !== null ? AgentCallToolDelivery::renderToolAsSignature($toolDocumentation->openAiToolSchema) : '';
                    $signatureTokens = $signature !== '' ? AIPromptsService::getTokenCountForString($signature) : 0;
                    $toolSignatureCost = new AISkillToolSignatureCost();
                    $toolSignatureCost->name = $tool->name;
                    $toolSignatureCost->nativeTokens = $tool->tokens;
                    $toolSignatureCost->signatureTokens = $signatureTokens;
                    $signatureCost->tools->add($toolSignatureCost);
                    $signatureCost->nativeTokens += $tool->tokens;
                    $signatureCost->signatureTokens += $signatureTokens;
                }
            }
        }
        return $signatureCost;
    }

    protected function renderSignatureCost(AISkillSignatureCost $signatureCost, OutputInterface $output): void
    {
        $output->writeln(sprintf('<info>%s</info> — tool cost per form (GPT-3 BPE): native wire schema vs. callTool signature', $signatureCost->skill));
        if ($signatureCost->tools->count() === 0) {
            $output->writeln('  no tools (unknown skill or a skill without tools)');
            return;
        }
        foreach ($signatureCost->tools->getElements() as $toolCost) {
            $output->writeln(sprintf('  %-32s native %6s tok · signature %6s tok', $toolCost->name, number_format($toolCost->nativeTokens), number_format($toolCost->signatureTokens)));
        }
        $output->writeln(sprintf('  Σ %d tools: native %s tok · signature %s tok', $signatureCost->tools->count(), number_format($signatureCost->nativeTokens), number_format($signatureCost->signatureTokens)));
    }

    protected function renderLoadCost(AISkillLoadCost $loadCost, OutputInterface $output): void
    {
        $output->writeln('<info>Skill part of the prompt</info> — catalog lines, base skills' . ($loadCost->combinationSkillNames !== [] ? ' and the named combination' : '') . ' (wire schema, GPT-3 BPE; system text and meta tools not counted)');
        $output->writeln(sprintf('  catalog: %d root lines, %s tok (base skills carry no line)', $loadCost->catalogLineCount, number_format($loadCost->catalogLineTokens)));
        foreach ($loadCost->skills->getElements() as $skillRow) {
            $output->writeln(sprintf(
                '  %-34s %s  instruction %6s · tools %6s (new in the set %6s)',
                $skillRow->skill,
                $skillRow->isBaseSkill ? 'base' : '    ',
                number_format($skillRow->instructionTokens),
                number_format($skillRow->toolDefTokens),
                number_format($skillRow->newToolDefTokens)
            ));
        }
        $output->writeln(sprintf(
            '  Σ %s tok = catalog %s + instructions %s + %d tools %s (each schema once)',
            number_format($loadCost->total),
            number_format($loadCost->catalogLineTokens),
            number_format($loadCost->instructionTokens),
            $loadCost->toolCount,
            number_format($loadCost->toolDefTokens)
        ));
        foreach ($loadCost->packagesBoundBySeveralSkills->getElements() as $sharedPackage) {
            $output->writeln(sprintf('  <fg=yellow>package %s bound by %s</>', $sharedPackage->packageName, implode(', ', $sharedPackage->skillNames)));
        }
        foreach ($loadCost->unknownSkillNames as $unknownSkillName) {
            $output->writeln(sprintf('<error>unknown skill: %s</error>', $unknownSkillName));
        }
    }

    /** @return AISkillCatalogDocService */
    protected function getAISkillCatalogDocService(): AISkillCatalogDocService
    {
        /** @var AISkillCatalogDocService $aISkillCatalogDocService */
        $aISkillCatalogDocService = DDDService::instance()->getService(AISkillCatalogDocService::class);
        return $aISkillCatalogDocService;
    }

    protected function renderRankings(AISkillCatalog $catalog, int $top, OutputInterface $output): void
    {
        $totals = $catalog->totals;
        $output->writeln('<info>── totals ──</info>');
        $output->writeln(sprintf(
            '  %d skills · %d unique packages (%d skill-package links) · %d unique tools (%d skill-tool links)',
            $totals->skillCount,
            $totals->uniquePackageCount,
            $totals->packageCount,
            $totals->uniqueToolCount,
            $totals->toolCount,
        ));
        $output->writeln(sprintf(
            '  Σ if every skill loaded at once: %s tok   (skill instructions %s + unique tool-defs %s)',
            number_format($totals->sumOfSkillTotals),
            number_format($totals->instructionTokens),
            number_format($totals->uniqueToolDefTokens),
        ));

        // Flat heaviest tools (dedup by name — its wire schema is identical wherever it appears).
        $toolRows = [];
        foreach ($catalog->skills as $skill) {
            foreach ($skill->packages as $package) {
                foreach ($package->tools as $tool) {
                    $toolRows[$tool->name] = $tool->tokens;
                }
            }
        }
        arsort($toolRows);
        $output->writeln('');
        $output->writeln(sprintf('<info>── TOP %d heaviest tools (unique) ──</info>', $top));
        $shown = 0;
        foreach ($toolRows as $name => $tokens) {
            $output->writeln(sprintf('  %6s tok  %s', number_format($tokens), $name));
            if (++$shown >= $top) {
                break;
            }
        }

        $output->writeln('');
        $output->writeln('<info>── heaviest skill-instruction blocks ──</info>');
        $instrRows = [];
        foreach ($catalog->skills as $skill) {
            $instrRows[$skill->name] = $skill->instructionTokens;
        }
        arsort($instrRows);
        $shown = 0;
        foreach ($instrRows as $name => $tokens) {
            $output->writeln(sprintf('  %6s tok  %s', number_format($tokens), $name));
            if (++$shown >= $top) {
                break;
            }
        }
    }
}
