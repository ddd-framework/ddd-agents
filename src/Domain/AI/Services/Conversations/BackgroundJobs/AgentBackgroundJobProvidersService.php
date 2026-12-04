<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs;

use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The register of the background job providers: every class implementing {@see AgentBackgroundJobProviderInterface} (by the
 * tag), keyed by its kind. A kind no provider claims answers null (the module is not installed); two providers with the
 * same kind throw at the first access.
 */
class AgentBackgroundJobProvidersService extends Service
{
    /** @var iterable<AgentBackgroundJobProviderInterface> */
    protected iterable $agentBackgroundJobProviders = [];

    /** @var array<string, AgentBackgroundJobProviderInterface>|null The providers by kind, built at the first access */
    protected ?array $agentBackgroundJobProvidersByKind = null;

    /** @param iterable<AgentBackgroundJobProviderInterface> $agentBackgroundJobProviders */
    #[Required]
    public function setAgentBackgroundJobProviders(
        #[AutowireIterator(AgentBackgroundJobProviderInterface::TAG)]
        iterable $agentBackgroundJobProviders
    ): void {
        $this->agentBackgroundJobProviders = $agentBackgroundJobProviders;
        $this->agentBackgroundJobProvidersByKind = null;
    }

    /**
     * The provider of `$kind`; null when no installed module provides it.
     *
     * @throws InternalErrorException Two providers declare the same kind
     */
    public function findProviderOfKind(string $kind): ?AgentBackgroundJobProviderInterface
    {
        return $this->getProvidersByKind()[$kind] ?? null;
    }

    /**
     * @return string[] The kinds of the installed providers
     * @throws InternalErrorException Two providers declare the same kind
     */
    public function getKinds(): array
    {
        return array_keys($this->getProvidersByKind());
    }

    /**
     * @return array<string, AgentBackgroundJobProviderInterface>
     * @throws InternalErrorException Two providers declare the same kind
     */
    protected function getProvidersByKind(): array
    {
        if ($this->agentBackgroundJobProvidersByKind !== null) {
            return $this->agentBackgroundJobProvidersByKind;
        }
        $agentBackgroundJobProvidersByKind = [];
        foreach ($this->agentBackgroundJobProviders as $agentBackgroundJobProvider) {
            $kind = $agentBackgroundJobProvider->getKind();
            if (isset($agentBackgroundJobProvidersByKind[$kind])) {
                throw new InternalErrorException(sprintf(
                    'Two background job providers declare the kind "%s": %s and %s.',
                    $kind,
                    $agentBackgroundJobProvidersByKind[$kind]::class,
                    $agentBackgroundJobProvider::class
                ));
            }
            $agentBackgroundJobProvidersByKind[$kind] = $agentBackgroundJobProvider;
        }
        return $this->agentBackgroundJobProvidersByKind = $agentBackgroundJobProvidersByKind;
    }
}
