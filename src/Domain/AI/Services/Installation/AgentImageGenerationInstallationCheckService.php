<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Installation;

use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Services\Files\AgentFileSinksService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;

/**
 * Installation check `imageGeneration`: the image tools ({@see AgentImageGenerationMCPPackage}) are bound and switched
 * on (`AI.agentImageGeneration.enabled`), but they cannot be offered: ddd-ai's image generation is off, no image
 * provider is configured (each registered provider whose key variable is unset or unresolved is named), or no file
 * store keeps the results (no `AgentFileSink`). WARNING per gap. Which providers ARE configured and which models they
 * offer: `app:ai:image-generation:providers`.
 */
class AgentImageGenerationInstallationCheckService extends Service implements AgentInstallationCheckInterface
{
    public const string CHECK_NAME = 'imageGeneration';

    public function getInstallationCheckName(): string
    {
        return static::CHECK_NAME;
    }

    public function findInstallationFindings(): AgentInstallationFindings
    {
        $agentInstallationFindings = AgentInstallationFindings::newInstance();
        if (!$this->areImageToolsBound() || !AgentImageGenerationSettings::fromConfig()->enabled) {
            return $agentInstallationFindings;
        }
        /** @var AIImageGenerationService $aiImageGenerationService */
        $aiImageGenerationService = DDDService::instance()->getService(AIImageGenerationService::class);
        if (!$aiImageGenerationService->isEnabled()) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_WARNING,
                'AI.imageGeneration.enabled',
                'The image tools are bound, but ddd-ai\'s image generation is switched off: Agent.ImageGeneration is not offered.',
                'Set enabled to true in config/app/AI/imageGeneration.php, or unbind Agent.ImageGeneration.'
            );
            return $agentInstallationFindings;
        }
        if ($aiImageGenerationService->findModelOffers()->count() === 0) {
            foreach ($aiImageGenerationService->findProviderAdapters(false) as $providerName => $providerAdapter) {
                $agentInstallationFindings->addFinding(
                    static::CHECK_NAME,
                    AgentInstallationFinding::SEVERITY_WARNING,
                    'provider:' . $providerName,
                    sprintf(
                        'The image tools are bound, but the image provider %s is %s: no image model is offered.',
                        $providerName,
                        $providerAdapter->isConfigured() ? 'configured without a model that has image capabilities in the catalog' : 'not configured (' . ($providerAdapter->getApiKeyEnvironmentVariableName() ?? 'no key variable') . ' unset or an unresolved op:// reference)'
                    ),
                    'Set the provider\'s key variable in the environment of the app and the workers, or list catalog image models under its `models`; check with app:ai:image-generation:providers.'
                );
            }
        }
        if (!$this->hasFileSink()) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_WARNING,
                'fileSink',
                'The image tools are bound, but no file store keeps their results (no AgentFileSink, e.g. mgamadeus/ddd-clouddrive): Agent.ImageGeneration is not offered.',
                'Install a file store module that implements DDD\Domain\AI\Services\Files\AgentFileSink, or unbind Agent.ImageGeneration.'
            );
        }
        return $agentInstallationFindings;
    }

    /** Whether a skill binds the image tools (overridable for a test) */
    protected function areImageToolsBound(): bool
    {
        foreach (AISkill::getInstallationPackageClassesBySkillName() as $packageClasses) {
            foreach ($packageClasses as $packageClass) {
                if (is_a($packageClass, AgentImageGenerationMCPPackage::class, true)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Whether a file sink is installed (overridable for a test) */
    protected function hasFileSink(): bool
    {
        /** @var AgentFileSinksService $agentFileSinksService */
        $agentFileSinksService = DDDService::instance()->getService(AgentFileSinksService::class);
        return $agentFileSinksService->hasFileSink();
    }
}
