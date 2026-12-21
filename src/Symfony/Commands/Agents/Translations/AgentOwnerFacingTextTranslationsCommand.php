<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Translations;

use DDD\Domain\AI\Entities\Conversations\OwnerFacingTexts\AgentOwnerFacingTextCatalog;
use DDD\Domain\Base\Entities\Translatable\Translatable;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\AppTranslations\AppTranslationKey;
use DDD\Domain\Common\Entities\AppTranslations\AppTranslationValue;
use DDD\Domain\Common\Services\AppTranslations\AppTranslationKeysService;
use DDD\Domain\Common\Services\AppTranslations\AppTranslationValuesService;
use DDD\Domain\Common\Services\Languages\LanguagesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\AgentConsoleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates the app translations of the texts the package writes into a conversation in the agent's name
 * ({@see AgentOwnerFacingTextCatalog}) BY KEY STRING, never by id (ids differ between databases): creates a missing key
 * with its translation hint, creates or overwrites the INFORMAL values that differ, skips a language that is not active.
 * Idempotent; `--dryRun` lists only; `--expectDatabase` refuses to run on another database than the one named. Needs
 * `mgamadeus/ddd-common-translations` (the app translations); without it the command is not registered.
 *
 * Running PHP processes keep their translation cache: reset the caches (or restart the workers) afterwards, or wait
 * for the cache to expire.
 *
 *   php bin/console app:agent:owner-facing-text-translations --dryRun
 *   php bin/console app:agent:owner-facing-text-translations --expectDatabase=app_dev
 */
#[AsCommand(
    name: 'app:agent:owner-facing-text-translations',
    description: 'Create or fix the app translations of the texts the agent package writes in the agent\'s name (by key string; idempotent, --dryRun)'
)]
class AgentOwnerFacingTextTranslationsCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this->addOption('dryRun', null, InputOption::VALUE_NONE, 'List what would be written, write nothing');
        $this->addOption('expectDatabase', null, InputOption::VALUE_REQUIRED, 'Run only when connected to the database of this name');
    }

    protected function usesDefaultAccountForConsoleWork(): bool
    {
        return true;
    }

    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    /**
     * @return string[][] key string => language code => INFORMAL value (override point of a host with more texts)
     */
    protected function getCatalogValues(): array
    {
        return AgentOwnerFacingTextCatalog::VALUES;
    }

    /**
     * @return string[] key string => translation hint, written only when the key is created
     */
    protected function getCatalogHints(): array
    {
        return AgentOwnerFacingTextCatalog::HINTS;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $symfonyStyle = new SymfonyStyle($input, $output);
        $expectedDatabase = trim((string)($input->getOption('expectDatabase') ?? ''));
        if ($expectedDatabase !== '') {
            $connectedDatabase = (string)EntityManagerFactory::getInstance()->getConnection()->getDatabase();
            if ($connectedDatabase !== $expectedDatabase) {
                $symfonyStyle->error('Connected to the database "' . $connectedDatabase . '", not "' . $expectedDatabase . '": nothing was written.');
                return Command::INVALID;
            }
        }
        $dryRun = (bool)$input->getOption('dryRun');
        /** @var AppTranslationKeysService $appTranslationKeysService */
        $appTranslationKeysService = AppTranslationKey::getService();
        /** @var AppTranslationValuesService $appTranslationValuesService */
        $appTranslationValuesService = AppTranslationValue::getService();
        /** @var LanguagesService $languagesService */
        $languagesService = DDDService::instance()->getService(LanguagesService::class);
        $languageIdsByCode = [];
        foreach ($languagesService->findActiveLanguages()->getElements() as $language) {
            $languageIdsByCode[strtolower((string)$language->languageCode)] = (int)$language->id;
        }
        $hints = $this->getCatalogHints();
        $rows = [];
        foreach ($this->getCatalogValues() as $keyString => $translations) {
            $appTranslationKey = $appTranslationKeysService->findByKeyString($keyString);
            if (!$appTranslationKey instanceof AppTranslationKey) {
                $rows[] = ['key', mb_substr($keyString, 0, 60), '', 'create'];
                if ($dryRun) {
                    continue;
                }
                $appTranslationKey = AppTranslationKey::newInstance();
                $appTranslationKey->key = $keyString;
                if (isset($hints[$keyString])) {
                    $appTranslationKey->translationHint = $hints[$keyString];
                }
                $appTranslationKey = $appTranslationKey->update();
            }
            foreach ($translations as $languageCode => $translation) {
                $languageId = $languageIdsByCode[$languageCode] ?? null;
                if ($languageId === null) {
                    $rows[] = ['value', mb_substr($keyString, 0, 60), $languageCode, 'skipped (language not active)'];
                    continue;
                }
                $existingValue = isset($appTranslationKey->id)
                    ? $appTranslationValuesService->findByKeyLanguageAndWritingStyle((int)$appTranslationKey->id, $languageId, Translatable::WRITING_STYLE_INFORMAL)
                    : null;
                if ($existingValue instanceof AppTranslationValue && $existingValue->translation === $translation) {
                    continue;
                }
                $rows[] = ['value', mb_substr($keyString, 0, 60), $languageCode, $existingValue instanceof AppTranslationValue ? 'overwrite' : 'create'];
                if ($dryRun) {
                    continue;
                }
                $appTranslationValue = $existingValue instanceof AppTranslationValue ? $existingValue : AppTranslationValue::newInstance();
                $appTranslationValue->appTranslationKeyId = (int)$appTranslationKey->id;
                $appTranslationValue->languageId = $languageId;
                $appTranslationValue->translation = $translation;
                $appTranslationValue->writingStyle = Translatable::WRITING_STYLE_INFORMAL;
                $appTranslationValue->update();
            }
        }
        $symfonyStyle->table(['Row', 'Key', 'Language', 'Action'], $rows);
        $symfonyStyle->writeln(sprintf('%s: %d writes', $dryRun ? 'Dry run' : 'Run', count($rows)));
        return Command::SUCCESS;
    }
}
