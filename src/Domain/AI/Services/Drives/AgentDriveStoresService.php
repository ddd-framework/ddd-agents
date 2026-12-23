<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Services\Connections\AgentConnectionChatFileSourceService;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailAttachmentFileSourceService;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentConnectionItemReference;
use DDD\Domain\AI\Entities\Drives\AgentConnectionItemReferences;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\Drives\AgentDriveSaveRefusals;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * The registry of the drive stores ({@see AgentDriveStore}, every service carrying the tag) and the resolution of a
 * file argument against the mounts of a call: `drivespaces/<name>/…` is that mount, `drive/<id>` a reference of the
 * own drive's store, `<source>/<id>` a file of a registered file source of the application (`media/901`; read
 * through {@see FileSourcesAgentDriveStoreService}), `<prefix><id>` an item of a reference resolver
 * ({@see AgentDriveReferenceResolver}, e.g. `external/<id>`), any other path a path in the own drive.
 */
class AgentDriveStoresService extends Service
{
    /** @var string An absolute workspace path (`/workspace/reports/Plan.md`) is read without this root */
    public const string WORKSPACE_ROOT_FOLDER = 'workspace';

    /**
     * @var string The setting whether a write into a READ_WRITE mount of an outward-visible space asks the owner first
     *     (`config/app/AI/drives.php`; default true)
     */
    public const string OUTWARD_WRITES_NEED_CONSENT_SETTING = 'AI.drives.outwardWritesNeedConsent';

    /** @var iterable<AgentDriveStore> */
    protected iterable $agentDriveStores = [];

    /** @param iterable<AgentDriveStore> $agentDriveStores */
    #[Required]
    public function setAgentDriveStores(
        #[AutowireIterator(AgentDriveStore::TAG)]
        iterable $agentDriveStores
    ): void {
        $this->agentDriveStores = $agentDriveStores;
    }

    /** @var iterable<AgentDriveReferenceResolver> */
    protected iterable $agentDriveReferenceResolvers = [];

    /** @param iterable<AgentDriveReferenceResolver> $agentDriveReferenceResolvers */
    #[Required]
    public function setAgentDriveReferenceResolvers(
        #[AutowireIterator(AgentDriveReferenceResolver::TAG)]
        iterable $agentDriveReferenceResolvers
    ): void {
        $this->agentDriveReferenceResolvers = $agentDriveReferenceResolvers;
    }

    /** @var iterable<AgentDriveFileFinder> */
    protected iterable $agentDriveFileFinders = [];

    /** @param iterable<AgentDriveFileFinder> $agentDriveFileFinders */
    #[Required]
    public function setAgentDriveFileFinders(
        #[AutowireIterator(AgentDriveFileFinder::TAG)]
        iterable $agentDriveFileFinders
    ): void {
        $this->agentDriveFileFinders = $agentDriveFileFinders;
    }

    /** @var iterable<AgentDriveMountSearchLoader> */
    protected iterable $agentDriveMountSearchLoaders = [];

    /** @param iterable<AgentDriveMountSearchLoader> $agentDriveMountSearchLoaders */
    #[Required]
    public function setAgentDriveMountSearchLoaders(
        #[AutowireIterator(AgentDriveMountSearchLoader::TAG)]
        iterable $agentDriveMountSearchLoaders
    ): void {
        $this->agentDriveMountSearchLoaders = $agentDriveMountSearchLoaders;
    }

    /** The loader that prepares the mount's search as one request ({@see AgentDriveMountSearchLoader}); null when its store has none */
    public function findMountSearchLoaderOfMount(AgentDriveMount $agentDriveMount): ?AgentDriveMountSearchLoader
    {
        foreach ($this->agentDriveMountSearchLoaders as $agentDriveMountSearchLoader) {
            if ($agentDriveMountSearchLoader->getStoreName() === $agentDriveMount->storeName) {
                return $agentDriveMountSearchLoader;
            }
        }
        return null;
    }

    /** The finder that searches the mount ({@see AgentDriveFileFinder}); null when its store has none */
    public function findFileFinderOfMount(AgentDriveMount $agentDriveMount): ?AgentDriveFileFinder
    {
        foreach ($this->agentDriveFileFinders as $agentDriveFileFinder) {
            if ($agentDriveFileFinder->getStoreName() === $agentDriveMount->storeName && $agentDriveFileFinder->searchesMount($agentDriveMount)) {
                return $agentDriveFileFinder;
            }
        }
        return null;
    }

    /** @var iterable<AgentDriveSavePrecheck> */
    protected iterable $agentDriveSavePrechecks = [];

    /** @param iterable<AgentDriveSavePrecheck> $agentDriveSavePrechecks */
    #[Required]
    public function setAgentDriveSavePrechecks(
        #[AutowireIterator(AgentDriveSavePrecheck::TAG)]
        iterable $agentDriveSavePrechecks
    ): void {
        $this->agentDriveSavePrechecks = $agentDriveSavePrechecks;
    }

    /**
     * The sources a save into the target would refuse anyway, from the target store's precheck
     * ({@see AgentDriveSavePrecheck}); empty when the store has none.
     *
     * @param AgentDrivePath[] $sourcePaths
     */
    public function findSaveRefusals(
        AgentToolCallProvenance $callProvenance,
        array $sourcePaths,
        AgentDriveMount $targetMount,
        string $targetFolderPath
    ): AgentDriveSaveRefusals {
        foreach ($this->agentDriveSavePrechecks as $agentDriveSavePrecheck) {
            if ($agentDriveSavePrecheck->getStoreName() === $targetMount->storeName) {
                return $agentDriveSavePrecheck->findSaveRefusals($callProvenance, $sourcePaths, $targetMount, $targetFolderPath);
            }
        }
        return new AgentDriveSaveRefusals();
    }

    /** True when at least one drive store with spaces is installed (the adapter of the file sources mounts nothing) */
    public function hasDriveStores(): bool
    {
        foreach ($this->agentDriveStores as $agentDriveStore) {
            if ($agentDriveStore->getStoreName() !== FileSourcesAgentDriveStoreService::STORE_NAME) {
                return true;
            }
        }
        return false;
    }

    /**
     * True when the application registered a file source besides the drive's own (`drive/<id>` is a drive store's);
     * the package's mail attachments (`mail/<id>`) count only while a mailbox can be connected
     * ({@see AgentConnectionMailAttachmentFileSourceService::isAvailable()}), the chat files (`chatfile/<id>`) only while
     * AgentConnections is on
     */
    public function hasFileSources(): bool
    {
        foreach ($this->getFileSourcesService()->getSourceNames() as $sourceName) {
            if ($sourceName . '/' === AgentDrivePath::REFERENCE_PREFIX) {
                continue;
            }
            if ($sourceName === AgentConnectionMailAttachmentFileSourceService::SOURCE_NAME && !AgentConnectionMailAttachmentFileSourceService::isAvailable()) {
                continue;
            }
            if ($sourceName === AgentConnectionChatFileSourceService::SOURCE_NAME && !AgentConnectionChatFileSourceService::isAvailable()) {
                continue;
            }
            return true;
        }
        return false;
    }

    /**
     * The file reference an argument names when it is `<source>/<id>` of a registered file source other than the
     * drive: exactly that form, so `media/901` is the media item and `/workspace/media/901` or `./media/901` the
     * file of the own drive at that path.
     */
    public function findFileSourceReference(string $argument): ?FileReference
    {
        $fileReference = $this->getFileSourcesService()->findFileReference(trim(str_replace('\\', '/', $argument)));
        if ($fileReference === null || $fileReference->sourceName . '/' === AgentDrivePath::REFERENCE_PREFIX) {
            return null;
        }
        return $fileReference;
    }

    /**
     * The names of every drive store, the package's adapter of the file sources included (it answers even where no tag
     * registered it), each once
     *
     * @return string[]
     */
    public function findDriveStoreNames(): array
    {
        $storeNames = [];
        foreach ($this->agentDriveStores as $agentDriveStore) {
            $storeNames[$agentDriveStore->getStoreName()] = $agentDriveStore->getStoreName();
        }
        $storeNames[FileSourcesAgentDriveStoreService::STORE_NAME] = FileSourcesAgentDriveStoreService::STORE_NAME;
        return array_values($storeNames);
    }

    public function findDriveStoreByName(string $storeName): ?AgentDriveStore
    {
        foreach ($this->agentDriveStores as $agentDriveStore) {
            if ($agentDriveStore->getStoreName() === $storeName) {
                return $agentDriveStore;
            }
        }
        // the adapter of the file sources is the package's own store: it answers even where no tag registered it
        return $storeName === FileSourcesAgentDriveStoreService::STORE_NAME ? $this->getFileSourcesAgentDriveStoreService() : null;
    }

    /** The mounts of every store for the call, the own drive first; a store that fails is left out (and logged) */
    public function findMountsOfCall(AgentToolCallProvenance $callProvenance): AgentDriveMounts
    {
        $ownDriveMounts = [];
        $furtherMounts = [];
        $omissionNotes = [];
        foreach ($this->agentDriveStores as $agentDriveStore) {
            try {
                $storeMounts = $agentDriveStore->findMountsOfCall($callProvenance);
                array_push($omissionNotes, ...$storeMounts->omissionNotes);
                foreach ($storeMounts->getElements() as $agentDriveMount) {
                    $this->applyOutwardWriteConsentDecision($agentDriveMount, $callProvenance);
                    if ($agentDriveMount->isOwnDrive) {
                        $ownDriveMounts[] = $agentDriveMount;
                    } else {
                        $furtherMounts[] = $agentDriveMount;
                    }
                }
            } catch (Throwable $throwable) {
                DDDService::instance()->getLogger()->warning('[AgentDrive] mounts of a store failed', ['store' => $agentDriveStore->getStoreName(), 'reason' => $throwable->getMessage()]);
            }
        }
        $agentDriveMounts = new AgentDriveMounts();
        foreach ([...$ownDriveMounts, ...$furtherMounts] as $agentDriveMount) {
            $agentDriveMounts->add($agentDriveMount);
        }
        foreach ($omissionNotes as $omissionNote) {
            $agentDriveMounts->addOmissionNote($omissionNote);
        }
        return $agentDriveMounts;
    }

    /**
     * The reason for a chat conversation (Slack) without a drive: its channel has no space set, so nothing is saved,
     * linked or posted from a drive there; empty for any other conversation
     */
    protected function buildChatChannelWithoutSpaceLine(?AgentToolCallProvenance $callProvenance): string
    {
        $conversationId = $callProvenance?->rootConversationId ?? $callProvenance?->conversationId;
        if ($conversationId === null || ($callProvenance->agentSpaceId ?? null) !== null) {
            return '';
        }
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        if (!$agentConnectionsService->isSharedChatThread((int)$conversationId)) {
            return '';
        }
        return ' This chat channel has no space set, so it has no drive: no file can be saved, linked or posted from a'
            . ' drive here. Tell the person that an admin sets the space of the channel in the connection settings.';
    }

    /**
     * The mount of a space the call names by `drivespaces/<mountName>/` but did not mount: the first store that answers
     * {@see AgentDriveNamedMountFinder::findNamedMountOfCall()} (a store is asked when it has the method, with or
     * without declaring the interface). The mount joins `$agentDriveMounts`, so every later path of the same call
     * resolves against it; in an evaluation case's workspace it stays read-only unless the case's `writableMounts`
     * name it. Null when no store answers; a store that fails is left out (and logged).
     */
    public function findNamedMountOfCall(AgentDriveMounts $agentDriveMounts, AgentToolCallProvenance $callProvenance, string $mountName): ?AgentDriveMount
    {
        $mountName = trim($mountName);
        if ($mountName === '') {
            return null;
        }
        foreach ($this->agentDriveStores as $agentDriveStore) {
            if (!$agentDriveStore instanceof AgentDriveNamedMountFinder && !method_exists($agentDriveStore, 'findNamedMountOfCall')) {
                continue;
            }
            try {
                $agentDriveMount = $agentDriveStore->findNamedMountOfCall($callProvenance, $mountName);
            } catch (Throwable $throwable) {
                DDDService::instance()->getLogger()->warning('[AgentDrive] named mount of a store failed', ['store' => $agentDriveStore->getStoreName(), 'mountName' => $mountName, 'reason' => $throwable->getMessage()]);
                continue;
            }
            // only a further space below drivespaces/: the own drive is mounted by findMountsOfCall() or not at all
            if (!$agentDriveMount instanceof AgentDriveMount || $agentDriveMount->isOwnDrive || trim($agentDriveMount->mountName) === '') {
                continue;
            }
            if ($agentDriveMount->storeName === '') {
                $agentDriveMount->storeName = $agentDriveStore->getStoreName();
            }
            $this->applyEvalWorkspaceModeToNamedMount($agentDriveMount, $callProvenance);
            $this->applyOutwardWriteConsentDecision($agentDriveMount, $callProvenance);
            $agentDriveMounts->add($agentDriveMount);
            return $agentDriveMount;
        }
        return null;
    }

    /**
     * Decides for a READ_WRITE mount of an outward-visible space whether its writes ask the owner first
     * ({@see AgentDriveMount::$isOutwardWriteConsentRequired}); every other mount stays as the store built it (READ_ONLY,
     * an explicit WRITE_WITH_CONSENT, an internal space). A decision the store already made (true or false, e.g. a
     * connected-drive place at SEND_BY_RULE whose writes go through the connection's own gate) is kept: the setting and
     * the hook only fill a mount nobody decided, so the model's state line matches what a write does.
     */
    protected function applyOutwardWriteConsentDecision(AgentDriveMount $agentDriveMount, AgentToolCallProvenance $callProvenance): void
    {
        if ($agentDriveMount->mode !== AgentDriveMount::MODE_READ_WRITE || !$agentDriveMount->isOutwardVisible
            || $agentDriveMount->isOutwardWriteConsentRequired !== null
        ) {
            return;
        }
        $agentDriveMount->isOutwardWriteConsentRequired = $this->isOutwardWriteConsentRequired($agentDriveMount, $callProvenance);
    }

    /**
     * Whether a write into this READ_WRITE mount of an outward-visible space (people outside the staff see it) asks the
     * owner first. Default: the setting `AI.drives.outwardWritesNeedConsent` (true). An application decides per mount
     * or space by overriding this method (a same-path subclass of the service): e.g. no consent for the spaces of
     * one kind, consent for all others. Asked only for READ_WRITE mounts with `isOutwardVisible` whose store left
     * {@see AgentDriveMount::$isOutwardWriteConsentRequired} null; the state line keeps naming who sees the space either
     * way.
     */
    protected function isOutwardWriteConsentRequired(AgentDriveMount $agentDriveMount, AgentToolCallProvenance $callProvenance): bool
    {
        return $this->isOutwardWriteConsentRequiredBySetting();
    }

    /** The setting `AI.drives.outwardWritesNeedConsent`: the application's config, else the package default (true) */
    protected function isOutwardWriteConsentRequiredBySetting(): bool
    {
        // Config::getSetting() exists since Core 3.60.0 (per-key package default); the package still allows 3.59
        $settingValue = method_exists(Config::class, 'getSetting')
            ? Config::getSetting(self::OUTWARD_WRITES_NEED_CONSENT_SETTING)
            : Config::get(self::OUTWARD_WRITES_NEED_CONSENT_SETTING);
        return $settingValue === null ? true : filter_var($settingValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * An evaluation case's workspace never writes into a space a store opened by name unless the case's
     * `writableMounts` name it ({@see AgentToolCallProvenance::isMountWritableInEvalWorkspace()}): the store's own rule
     * for its mounts, kept here too for a store that leaves it out.
     */
    protected function applyEvalWorkspaceModeToNamedMount(AgentDriveMount $agentDriveMount, AgentToolCallProvenance $callProvenance): void
    {
        if ($callProvenance->workspaceKey === null || $callProvenance->workspaceKey === '') {
            return;
        }
        if (!$callProvenance->isMountWritableInEvalWorkspace($agentDriveMount->mountName, $agentDriveMount->spaceKey)) {
            $agentDriveMount->mode = AgentDriveMount::MODE_READ_ONLY;
        }
    }

    /**
     * The mount and the path inside it for a file argument. With the call's provenance, a `drivespaces/<name>/…` the
     * call did not mount is asked of the stores ({@see findNamedMountOfCall()}) before it is refused.
     *
     * @throws BadRequestException When the argument is empty, leaves its mount (`..`) or names a mount the call lacks
     */
    public function resolveDrivePath(AgentDriveMounts $agentDriveMounts, string $argument, ?AgentToolCallProvenance $callProvenance = null): AgentDrivePath
    {
        $agentDrivePath = new AgentDrivePath();
        $agentDrivePath->argument = $argument;
        $fileSourceReference = $this->findFileSourceReference($argument);
        if ($fileSourceReference !== null) {
            $agentDrivePath->reference = $fileSourceReference->toString();
            $agentDrivePath->agentDriveMount = $this->getFileSourcesAgentDriveStoreService()->buildReferenceMount($fileSourceReference);
            return $agentDrivePath;
        }
        $normalizedArgument = trim(str_replace('\\', '/', trim($argument)), '/');
        if ($normalizedArgument === self::WORKSPACE_ROOT_FOLDER || str_starts_with($normalizedArgument, self::WORKSPACE_ROOT_FOLDER . '/')) {
            $normalizedArgument = trim(substr($normalizedArgument, strlen(self::WORKSPACE_ROOT_FOLDER)), '/');
        }
        $normalizedArgument = preg_replace('#^(\./)+#', '', ltrim($normalizedArgument, '/')) ?? '';
        if (in_array('..', explode('/', $normalizedArgument), true)) {
            throw new BadRequestException(sprintf('"%s" leaves its folder (..): name the file by its path in the workspace or by its reference drive/<id>.', $argument));
        }
        $resolvedReferencePath = $this->resolveReferenceOfResolver($agentDriveMounts, $argument, $normalizedArgument);
        if ($resolvedReferencePath !== null) {
            return $resolvedReferencePath;
        }
        if (preg_match('#^' . preg_quote(AgentDrivePath::REFERENCE_PREFIX, '#') . '[A-Za-z0-9_-]+$#', $normalizedArgument) === 1) {
            $agentDrivePath->reference = $normalizedArgument;
            $agentDrivePath->agentDriveMount = $agentDriveMounts->findOwnDrive() ?? $agentDriveMounts->first();
            if ($agentDrivePath->agentDriveMount === null) {
                throw new BadRequestException('No drive is mounted in this conversation.');
            }
            return $agentDrivePath;
        }
        $mountedSpacesPrefix = AgentDriveMount::MOUNTED_SPACES_FOLDER . '/';
        if ($normalizedArgument === AgentDriveMount::MOUNTED_SPACES_FOLDER || str_starts_with($normalizedArgument, $mountedSpacesPrefix)) {
            $pathParts = explode('/', substr($normalizedArgument, strlen($mountedSpacesPrefix)), 2);
            $mountName = $pathParts[0] ?? '';
            $agentDriveMount = $mountName !== '' ? $agentDriveMounts->findByMountName($mountName) : null;
            if ($agentDriveMount === null && $mountName !== '') {
                // a mount named as the owner says it ("sales" for drivespaces/Sales): one match regardless of case
                $caseInsensitiveMatches = array_values(array_filter(
                    $agentDriveMounts->getElements(),
                    static fn (AgentDriveMount $candidateMount): bool => strcasecmp($candidateMount->mountName, $mountName) === 0
                ));
                $agentDriveMount = count($caseInsensitiveMatches) === 1 ? $caseInsensitiveMatches[0] : null;
            }
            if ($agentDriveMount === null && $mountName !== '') {
                // the own drive named by its title ("drivespaces/Admin-Team"): it has no mount name, its paths have no prefix
                $ownDrive = $agentDriveMounts->findOwnDrive();
                $agentDriveMount = $ownDrive !== null && static::isTitleOfMount($ownDrive, $mountName) ? $ownDrive : null;
            }
            if ($agentDriveMount === null && $mountName === '') {
                throw new BadRequestException(sprintf(
                    '"%s" holds the mounted spaces, it is no file or folder: name one of them. Mounted: %s. listFiles and findFiles take "drivespaces" alone for all of them.',
                    $argument,
                    $this->buildMountNameList($agentDriveMounts)
                ));
            }
            if ($agentDriveMount === null && $callProvenance !== null) {
                // a space the call did not mount (never opened, beyond what the host mounts wholesale): the stores decide
                $agentDriveMount = $this->findNamedMountOfCall($agentDriveMounts, $callProvenance, $mountName);
            }
            if ($agentDriveMount === null) {
                throw new BadRequestException(sprintf(
                    '"%s" names no mounted space. Mounted: %s.',
                    $argument,
                    $this->buildMountNameList($agentDriveMounts)
                ));
            }
            $agentDrivePath->agentDriveMount = $agentDriveMount;
            $agentDrivePath->pathInMount = trim($pathParts[1] ?? '', '/');
            return $agentDrivePath;
        }
        $agentDrivePath->agentDriveMount = $agentDriveMounts->findOwnDrive();
        if ($agentDrivePath->agentDriveMount === null) {
            throw new BadRequestException(sprintf(
                '"%s": this conversation has no own drive. Mounted: %s.%s',
                $argument,
                $this->buildMountNameList($agentDriveMounts),
                $this->buildChatChannelWithoutSpaceLine($callProvenance)
            ));
        }
        $agentDrivePath->pathInMount = $normalizedArgument;
        return $agentDrivePath;
    }

    /**
     * A reference of a registered resolver (`external/<id>`): the call's mount that holds the item and the reference
     * itself; null when the argument starts with no resolver's prefix. The prefix is reserved, so `external/notes.md`
     * is refused instead of falling through to a folder of the own drive.
     *
     * @throws BadRequestException
     */
    /**
     * A reference of a connected drive (`external/<id>`) as its connection and provider item, for the connection
     * tools; null when no resolver knows it.
     */
    public function resolveConnectionItemReference(string $reference, AgentToolCallProvenance $callProvenance): ?AgentConnectionItemReference
    {
        foreach ($this->agentDriveReferenceResolvers as $agentDriveReferenceResolver) {
            if (!$agentDriveReferenceResolver instanceof AgentConnectionItemReferenceResolver) {
                continue;
            }
            $agentConnectionItemReference = $agentDriveReferenceResolver->resolveConnectionItemReference($reference, $callProvenance);
            if ($agentConnectionItemReference !== null) {
                return $agentConnectionItemReference;
            }
        }
        return null;
    }

    /**
     * Whether a registered resolver serves connected drives (an {@see AgentConnectionItemReferenceResolver}): only then
     * does a drive search cover the connections' drives, and only then does `findFiles` name a connected drive it
     * leaves out.
     */
    public function servesConnectedDrives(): bool
    {
        foreach ($this->agentDriveReferenceResolvers as $agentDriveReferenceResolver) {
            if ($agentDriveReferenceResolver instanceof AgentConnectionItemReferenceResolver) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the reference names an item of a connected drive (`external/<id>` of a resolver whose references are
     * connection items): such a file never reaches the sandbox, several are read with one readDocuments call.
     */
    public function isConnectionItemReference(string $reference): bool
    {
        foreach ($this->agentDriveReferenceResolvers as $agentDriveReferenceResolver) {
            if (!$agentDriveReferenceResolver instanceof AgentConnectionItemReferenceResolver) {
                continue;
            }
            $referencePrefix = $agentDriveReferenceResolver->getReferencePrefix();
            if ($referencePrefix !== '' && str_starts_with($reference, $referencePrefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the reference is one of a registered resolver (`<prefix><digits>`, e.g. `external/412` of a connected
     * drive): such an item is read through the mount the resolver names for a call
     * ({@see resolveDrivePath()}, then the store's {@see AgentDriveStore::findDriveFiles()}), not by the file card read.
     */
    public function isReferenceOfResolver(string $reference): bool
    {
        foreach ($this->agentDriveReferenceResolvers as $agentDriveReferenceResolver) {
            $referencePrefix = $agentDriveReferenceResolver->getReferencePrefix();
            if ($referencePrefix === '' || !str_starts_with($reference, $referencePrefix)) {
                continue;
            }
            $itemIdText = substr($reference, strlen($referencePrefix));
            if ($itemIdText !== '' && ctype_digit($itemIdText)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The provider id behind a connected drive's reference prefix that is no reference:`external/1AbC…` (the prefix
     * and a provider id, as an agent writes it after it saw the provider id in a listing of the connection) is the bare
     * provider id `1AbC…`; null for a real reference (`external/412`, digits only), a path or any other argument.
     */
    public function findProviderItemIdBehindReferencePrefix(string $reference): ?string
    {
        foreach ($this->agentDriveReferenceResolvers as $agentDriveReferenceResolver) {
            if (!$agentDriveReferenceResolver instanceof AgentConnectionItemReferenceResolver) {
                continue;
            }
            $referencePrefix = $agentDriveReferenceResolver->getReferencePrefix();
            if ($referencePrefix === '' || !str_starts_with($reference, $referencePrefix)) {
                continue;
            }
            $providerItemId = substr($reference, strlen($referencePrefix));
            if ($providerItemId !== '' && !ctype_digit($providerItemId) && !str_contains($providerItemId, '/')) {
                return $providerItemId;
            }
        }
        return null;
    }

    /** The items of the call's connected drives that carry this bare provider id (every resolver that can tell); empty = none known */
    public function findConnectionItemsOfProviderItem(string $providerItemId, AgentToolCallProvenance $callProvenance): AgentConnectionItemReferences
    {
        $agentConnectionItemReferences = new AgentConnectionItemReferences();
        foreach ($this->agentDriveReferenceResolvers as $agentDriveReferenceResolver) {
            if (!$agentDriveReferenceResolver instanceof AgentConnectionProviderItemResolver) {
                continue;
            }
            foreach ($agentDriveReferenceResolver->findConnectionItemsOfProviderItem($providerItemId, $callProvenance)->getElements() as $agentConnectionItemReference) {
                $agentConnectionItemReferences->add($agentConnectionItemReference);
            }
        }
        return $agentConnectionItemReferences;
    }

    protected function resolveReferenceOfResolver(AgentDriveMounts $agentDriveMounts, string $argument, string $normalizedArgument): ?AgentDrivePath
    {
        foreach ($this->agentDriveReferenceResolvers as $agentDriveReferenceResolver) {
            $referencePrefix = $agentDriveReferenceResolver->getReferencePrefix();
            if ($referencePrefix === '' || !str_starts_with($normalizedArgument . '/', $referencePrefix)) {
                continue;
            }
            $itemIdText = substr($normalizedArgument, strlen($referencePrefix));
            if ($itemIdText === false || !ctype_digit($itemIdText)) {
                throw new BadRequestException(sprintf('"%s": %s<id> is a reference (a number, as listings and searches print it); a path of a mounted drive is drivespaces/<name>/….', $argument, $referencePrefix));
            }
            $agentDriveMount = $agentDriveReferenceResolver->findMountOfReference($agentDriveMounts, (int)$itemIdText);
            if ($agentDriveMount === null) {
                throw new BadRequestException(sprintf('"%s" lies in no drive of this conversation. Mounted: %s.', $argument, $this->buildMountNameList($agentDriveMounts)));
            }
            $agentDrivePath = new AgentDrivePath();
            $agentDrivePath->argument = $argument;
            $agentDrivePath->reference = $referencePrefix . $itemIdText;
            $agentDrivePath->agentDriveMount = $agentDriveMount;
            return $agentDrivePath;
        }
        return null;
    }

    /**
     * The store of a resolved path.
     *
     * @throws NotFoundException
     */
    public function requireDriveStoreOfPath(AgentDrivePath $agentDrivePath): AgentDriveStore
    {
        $storeName = $agentDrivePath->agentDriveMount?->storeName ?? '';
        $agentDriveStore = $this->findDriveStoreByName($storeName);
        if ($agentDriveStore === null) {
            throw new NotFoundException(sprintf('The drive store "%s" is not installed.', $storeName));
        }
        return $agentDriveStore;
    }

    /**
     * The file card rows of one store; empty when the store is not installed or fails.
     *
     * @param string[] $references
     */
    public function findFileCards(string $storeName, array $references, ?int $widgetSelfHydrationKey): AgentDriveFiles
    {
        $agentDriveStore = $this->findDriveStoreByName($storeName);
        if ($agentDriveStore === null || $references === []) {
            return new AgentDriveFiles();
        }
        try {
            return $agentDriveStore->findFileCards($references, $widgetSelfHydrationKey);
        } catch (Throwable $throwable) {
            DDDService::instance()->getLogger()->warning('[AgentDrive] file cards failed', ['store' => $storeName, 'reason' => $throwable->getMessage()]);
            return new AgentDriveFiles();
        }
    }

    /**
     * The file card rows of one store as the owner's chat will read them, for a writer that must know before it claims
     * a card shows its files (`showFiles`): the rows the viewer may read; null when the store is not installed or its
     * read failed (then nothing is known — the caller must not treat the files as unreadable, nor as shown).
     *
     * @param string[] $references
     */
    public function findFileCardsUnlessTheStoreFails(string $storeName, array $references, ?int $widgetSelfHydrationKey): ?AgentDriveFiles
    {
        $agentDriveStore = $this->findDriveStoreByName($storeName);
        if ($agentDriveStore === null) {
            return null;
        }
        if ($references === []) {
            return new AgentDriveFiles();
        }
        try {
            return $agentDriveStore->findFileCards($references, $widgetSelfHydrationKey);
        } catch (Throwable $throwable) {
            DDDService::instance()->getLogger()->warning('[AgentDrive] file cards could not be checked', ['store' => $storeName, 'reason' => $throwable->getMessage()]);
            return null;
        }
    }

    protected function getFileSourcesService(): FileSourcesService
    {
        /** @var FileSourcesService $fileSourcesService */
        $fileSourcesService = DDDService::instance()->getService(FileSourcesService::class);
        return $fileSourcesService;
    }

    protected function getFileSourcesAgentDriveStoreService(): FileSourcesAgentDriveStoreService
    {
        /** @var FileSourcesAgentDriveStoreService $fileSourcesAgentDriveStoreService */
        $fileSourcesAgentDriveStoreService = DDDService::instance()->getService(FileSourcesAgentDriveStoreService::class);
        return $fileSourcesAgentDriveStoreService;
    }

    /**
     * Whether a name is the title of a mount without case: the whole title or its last part (`Acme · Admin-Team`
     * → `Admin-Team`)
     */
    public static function isTitleOfMount(AgentDriveMount $agentDriveMount, string $name): bool
    {
        $name = trim($name);
        if ($name === '' || trim($agentDriveMount->title) === '') {
            return false;
        }
        $titleParts = explode(' · ', $agentDriveMount->title);
        return mb_strtolower($name) === mb_strtolower(trim($agentDriveMount->title))
            || mb_strtolower($name) === mb_strtolower(trim((string)end($titleParts)));
    }

    protected function buildMountNameList(AgentDriveMounts $agentDriveMounts): string
    {
        $mountNames = [];
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            $mountNames[] = $agentDriveMount->isOwnDrive
                ? ($agentDriveMount->title !== '' ? sprintf('the own drive "%s" (paths without prefix; findFiles takes its title alone for the whole own drive)', $agentDriveMount->title) : 'the own drive (paths without prefix)')
                : rtrim($agentDriveMount->getPathPrefix(), '/') . ($agentDriveMount->isConnectedDrive ? ' (' . $agentDriveMount->buildConnectionLabel() . ')' : '');
        }
        return $mountNames === [] ? 'none' : implode(', ', $mountNames);
    }
}
