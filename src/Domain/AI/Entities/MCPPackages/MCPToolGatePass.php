<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Mandates\AgentMandateFirstUseBinding;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Traits\Serializer\Attributes\HidePropertyOnSystemSerialization;

/**
 * What the gates of one tool call left for its body ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::passGatesOfToolCall()}):
 * the one package the tool resolved to, the arguments as the gates filled them (hidden parameters removed, the space's
 * defaults filled, a renamed space argument resolved), the mandate action class a standing mandate covers the tool's
 * consent step with, and the first use of a one-instruction mandate the call bound. The body runs with exactly these
 * ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::executeWithGatePass()}), in the turn right after the
 * gates or in the worker of a background job (`tool.call`), where the pass is read back from its row.
 *
 * Stored with the row of the background job: the mandate binding by id and key. The owner's consent the gate after an
 * untrusted read reserved lives only in the process that reserved it ({@see $untrustedReadConsentReservation}, not
 * stored): such a call is concluded in the turn, never in a worker ({@see holdsUntrustedReadConsentReservation()}).
 *
 * @phpstan-consistent-constructor
 */
class MCPToolGatePass extends ValueObject
{
    /** @var string The package the tool resolved to */
    public string $toolPackageClass = '';

    /** @var array<array-key, mixed> The arguments as the gates filled them: the body hydrates its request from these */
    public array $gatedArguments = [];

    /** @var string|null {@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation::$coveredByMandateActionClass} as the gate handed it on; null when not handed on */
    public ?string $coveredByMandateActionClass = null;

    /** @var int|null The one-instruction mandate the call bound on its first use; null when it bound none */
    public ?int $firstUseMandateId = null;

    /** @var string|null The key {@see $firstUseMandateId} was bound under */
    public ?string $firstUseMandateBindingKey = null;

    /** @var DateTime|null When the gates passed */
    public ?DateTime $passedAt = null;

    /**
     * @var bool The pass of a call's REST that its body handed to a background job from the turn
     *     ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService::continueCallAsBackgroundJob()}):
     *     the gates and what the body decided in the turn (the owner's consent, the plan) stand; the worker's body reads
     *     it as {@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::$isBackgroundContinuationOfTurnCall}.
     *     Never set from a model's arguments.
     */
    public bool $isContinuationOfTurnCall = false;

    /** @var int|null The limit of a continued call in its worker, in seconds (the turn chose it); null for every other pass */
    public ?int $continuationLimitSeconds = null;

    /** The binding object of {@see $firstUseMandateId} in the process that bound it (the mandate loaded); null after a read back */
    #[HidePropertyOnSystemSerialization]
    protected ?AgentMandateFirstUseBinding $firstUseMandateBinding = null;

    /** The owner's consent the gate after an untrusted read reserved for this call, in the reserving process only */
    #[HidePropertyOnSystemSerialization]
    protected ?OwnerConsentReservation $untrustedReadConsentReservation = null;

    /** The provenance {@see $untrustedReadConsentReservation} was reserved under */
    #[HidePropertyOnSystemSerialization]
    protected ?AgentToolCallProvenance $untrustedReadConsentCallProvenance = null;

    /**
     * @param array<array-key, mixed> $gatedArguments
     */
    public static function create(
        string $toolPackageClass,
        array $gatedArguments,
        ?string $coveredByMandateActionClass,
        ?AgentMandateFirstUseBinding $firstUseMandateBinding,
        ?OwnerConsentReservation $untrustedReadConsentReservation,
        ?AgentToolCallProvenance $untrustedReadConsentCallProvenance
    ): static {
        $mCPToolGatePass = new static();
        $mCPToolGatePass->toolPackageClass = $toolPackageClass;
        $mCPToolGatePass->gatedArguments = $gatedArguments;
        $mCPToolGatePass->coveredByMandateActionClass = $coveredByMandateActionClass;
        $mCPToolGatePass->firstUseMandateBinding = $firstUseMandateBinding;
        $boundMandateId = $firstUseMandateBinding?->agentMandate?->id ?? null;
        $mCPToolGatePass->firstUseMandateId = $boundMandateId !== null ? (int)$boundMandateId : null;
        $mCPToolGatePass->firstUseMandateBindingKey = $firstUseMandateBinding !== null ? $firstUseMandateBinding->bindingKey : null;
        $mCPToolGatePass->untrustedReadConsentReservation = $untrustedReadConsentReservation;
        $mCPToolGatePass->untrustedReadConsentCallProvenance = $untrustedReadConsentCallProvenance;
        $mCPToolGatePass->passedAt = DateTime::fromTimestamp(time());
        return $mCPToolGatePass;
    }

    /**
     * The pass of a call's rest that its body hands to a background job: `$continuationArguments` are what the worker's
     * body reads (the tool's own argument shape), no mandate binding, no consent reservation (the turn concluded both).
     *
     * @param array<array-key, mixed> $continuationArguments
     */
    public static function forContinuationOfTurnCall(string $toolPackageClass, array $continuationArguments, int $limitSeconds): static
    {
        $mCPToolGatePass = static::create($toolPackageClass, $continuationArguments, null, null, null, null);
        $mCPToolGatePass->isContinuationOfTurnCall = true;
        $mCPToolGatePass->continuationLimitSeconds = max(1, $limitSeconds);
        return $mCPToolGatePass;
    }

    /** The binding object in the process that bound it; null after a read back (the body loads it by {@see $firstUseMandateId}). */
    public function getFirstUseMandateBinding(): ?AgentMandateFirstUseBinding
    {
        return $this->firstUseMandateBinding;
    }

    public function getUntrustedReadConsentReservation(): ?OwnerConsentReservation
    {
        return $this->untrustedReadConsentReservation;
    }

    public function getUntrustedReadConsentCallProvenance(): ?AgentToolCallProvenance
    {
        return $this->untrustedReadConsentCallProvenance;
    }

    /** Whether the gate after an untrusted read reserved the owner's consent: the body then runs in this process, never in a worker. */
    public function holdsUntrustedReadConsentReservation(): bool
    {
        return $this->untrustedReadConsentReservation !== null;
    }

    /** Whether the call bound a one-instruction mandate on its first use (released when the body fails). */
    public function bindsFirstUseMandate(): bool
    {
        return $this->firstUseMandateId !== null && $this->firstUseMandateBindingKey !== null;
    }
}
