<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailSendAsAddresses;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureOverview;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersion;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionMailSignaturePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionMailSignaturesGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionMailSignaturesGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The section "Signature" of a mail connection: per send-as address where its signature lives, the
 * current one, every version with revert, auto-append, set by hand or from a layout, load from Gmail and a test mail to
 * the own address. Mounted together with {@see AdminAgentConnectionsTrait} in the same controller (it uses that
 * trait's gates). Since 0.43.0.
 *
 * Who may what: reading needs a readable connection; every change a manageable one (the owner; a system connection:
 * the system right). A person's change is the person's own yes (no consent step); each is recorded as an
 * {@see AgentConnectionAction}. Storing in Gmail needs the signature permission (`gmail.settings.basic`, asked by a
 * reconsent with `withMailSignaturePermission`); without it the change is refused and MANAGED is the way.
 */
trait AdminAgentConnectionMailSignaturesTrait
{
    /** The signatures of a mail connection, one per send-as address, with their versions (Gmail's state compared first) */
    #[Get('/connections/{connectionId}/mailSignatures', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Mail Signatures')]
    public function listAgentConnectionMailSignatures(AdminAgentConnectionMailSignaturesGetRequestDto $requestDto): AdminAgentConnectionMailSignaturesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        // the comparison with the provider writes a version: only for an account that may change the connection
        return $this->buildMailSignaturesResponse($agentConnection, $requestDto->syncWithProvider && $this->mayChangeMailSignaturesOf($account, $agentConnection));
    }

    /**
     * Sets the signature of an address: by hand (`html`, optional `text`) or from a layout (`layout`, `lines`,
     * `accentColor`, `logoPublicUrl`); `source` GMAIL stores it in Gmail too
     */
    #[Post('/connections/{connectionId}/mailSignatures/set', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Mail Signature Set')]
    public function setAgentConnectionMailSignature(AdminAgentConnectionMailSignaturePostRequestDto $requestDto): AdminAgentConnectionMailSignaturesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $signatureChange = $this->buildPersonSignatureChange($agentConnection, $requestDto);
        if ($requestDto->layout !== null && trim($requestDto->layout) !== '') {
            $design = AgentConnectionMailSignatureService::buildDesign(strtoupper(trim($requestDto->layout)), $requestDto->lines, $requestDto->accentColor, $requestDto->logoPublicUrl);
            $signatureChange->html = $design->html;
            $signatureChange->text = $design->text;
            $signatureChange->layout = $design->layout;
            $signatureChange->logoPublicUrl = $requestDto->logoPublicUrl;
            $signatureChange->origin = AgentConnectionMailSignatureVersion::ORIGIN_DESIGNED;
        } else {
            $html = AgentConnectionMailSignatureService::sanitizeForeignHtml((string)$requestDto->html);
            $text = $requestDto->text !== null && trim($requestDto->text) !== '' ? trim($requestDto->text) : AgentConnectionMailSignatureService::buildTextOfHtml($html);
            if (trim($text) === '') {
                throw new BadRequestException('A signature needs `html` or `text`, or a `layout` with `lines`.');
            }
            $signatureChange->html = $html !== '' ? $html : nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $signatureChange->text = $text;
            $signatureChange->origin = AgentConnectionMailSignatureVersion::ORIGIN_EDITED_BY_HAND;
        }
        $this->runPersonSignatureChange($agentConnection, $account, $signatureChange, 'set');
        $responseDto = $this->buildMailSignaturesResponse($agentConnection, false);
        $responseDto->note = 'Signature of ' . $signatureChange->address . ' set.';
        return $responseDto;
    }

    /** Restores an earlier version of an address's signature (a new version REVERTED) */
    #[Post('/connections/{connectionId}/mailSignatures/revert', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Mail Signature Revert')]
    public function revertAgentConnectionMailSignature(AdminAgentConnectionMailSignaturePostRequestDto $requestDto): AdminAgentConnectionMailSignaturesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $signatureService = $this->getMailSignatureServiceOfEndpoints();
        $agentConnectionMailSignature = $signatureService->findSignature($agentConnection, $requestDto->address);
        $revertedVersion = null;
        foreach ($agentConnectionMailSignature !== null ? $signatureService->findVersionsOfSignature($agentConnectionMailSignature)->getElements() : [] as $version) {
            if ((int)$version->versionNumber === (int)$requestDto->versionNumber) {
                $revertedVersion = $version;
            }
        }
        if ($revertedVersion === null) {
            throw new BadRequestException('versionNumber: no such version of this signature.');
        }
        $signatureChange = $this->buildPersonSignatureChange($agentConnection, $requestDto, $agentConnectionMailSignature?->source);
        $signatureChange->revertToVersionId = (int)$revertedVersion->id;
        $signatureChange->html = (string)$revertedVersion->html;
        $signatureChange->text = (string)$revertedVersion->text;
        $signatureChange->origin = AgentConnectionMailSignatureVersion::ORIGIN_REVERTED;
        $this->runPersonSignatureChange($agentConnection, $account, $signatureChange, 'reverted to version ' . (int)$revertedVersion->versionNumber);
        $responseDto = $this->buildMailSignaturesResponse($agentConnection, false);
        $responseDto->note = 'Signature of ' . $signatureChange->address . ' reverted to version ' . (int)$revertedVersion->versionNumber . '.';
        return $responseDto;
    }

    /** Switches auto-append of an address on or off */
    #[Post('/connections/{connectionId}/mailSignatures/settings', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Mail Signature Settings')]
    public function updateAgentConnectionMailSignatureSettings(AdminAgentConnectionMailSignaturePostRequestDto $requestDto): AdminAgentConnectionMailSignaturesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        if ($requestDto->isAutoAppendEnabled === null) {
            throw new BadRequestException('isAutoAppendEnabled is required.');
        }
        $this->requireSendAsAddressOfConnection($agentConnection, $requestDto->address);
        $this->getMailSignatureServiceOfEndpoints()->setAutoAppend($agentConnection, $requestDto->address, $requestDto->isAutoAppendEnabled);
        $this->getMailSignatureActionsService()->recordAdministration($agentConnection, AgentConnectionAction::OPERATION_SETTINGS, (int)$account->id, 'mail signature of ' . mb_strtolower(trim($requestDto->address)) . ': auto-append ' . ($requestDto->isAutoAppendEnabled ? 'on' : 'off'));
        $responseDto = $this->buildMailSignaturesResponse($agentConnection, false);
        $responseDto->note = 'Auto-append ' . ($requestDto->isAutoAppendEnabled ? 'on' : 'off') . '.';
        return $responseDto;
    }

    /** Takes Gmail's current signature of the address as the current one (source GMAIL) */
    #[Post('/connections/{connectionId}/mailSignatures/loadFromProvider', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Mail Signature Load From Provider')]
    public function loadAgentConnectionMailSignatureFromProvider(AdminAgentConnectionMailSignaturePostRequestDto $requestDto): AdminAgentConnectionMailSignaturesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $signatureService = $this->getMailSignatureServiceOfEndpoints();
        $sendAsAddress = $signatureService->requireProviderSignatures($agentConnection)->listSendAsAddresses()->findByAddress($requestDto->address);
        if ($sendAsAddress === null || $sendAsAddress->signatureHtml === null) {
            throw new AgentConnectionRefusedException('The provider keeps no signature for ' . mb_strtolower(trim($requestDto->address)) . '.');
        }
        $html = AgentConnectionMailSignatureService::sanitizeForeignHtml($sendAsAddress->signatureHtml);
        $signatureChange = $this->buildPersonSignatureChange($agentConnection, $requestDto, AgentConnectionMailSignature::SOURCE_MANAGED);
        $signatureChange->source = AgentConnectionMailSignature::SOURCE_MANAGED;
        $signatureChange->html = $html;
        $signatureChange->text = AgentConnectionMailSignatureService::buildTextOfHtml($html);
        $signatureChange->origin = AgentConnectionMailSignatureVersion::ORIGIN_READ_FROM_PROVIDER;
        // taken as it is in Gmail: nothing is written back there, the row follows Gmail from now on
        $this->runPersonSignatureChange($agentConnection, $account, $signatureChange, 'loaded from the provider');
        $signatureService->switchSource($agentConnection, $signatureChange->address, AgentConnectionMailSignature::SOURCE_GMAIL);
        $responseDto = $this->buildMailSignaturesResponse($agentConnection, false);
        $responseDto->note = 'Gmail\'s signature of ' . $signatureChange->address . ' is the current one.';
        return $responseDto;
    }

    /**
     * Sends a test mail with the current signature to the address itself (never to anyone else): the person's own step,
     * through the gate's person path (level and limits of the connection)
     */
    #[Post('/connections/{connectionId}/mailSignatures/testMail', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Mail Signature Test Mail')]
    public function sendAgentConnectionMailSignatureTestMail(AdminAgentConnectionMailSignaturePostRequestDto $requestDto): AdminAgentConnectionMailSignaturesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $address = $this->requireSendAsAddressOfConnection($agentConnection, $requestDto->address);
        $mailDraft = AgentConnectionMailDraft::newInstance();
        $mailDraft->to = [$address];
        $mailDraft->fromAddress = $address !== mb_strtolower((string)$agentConnection->externalAddress) ? $address : null;
        $mailDraft->subject = 'Signature test';
        $mailDraft->bodyText = 'This mail shows the signature as recipients see it.';
        if ($this->getMailSignatureServiceOfEndpoints()->applyToDraft($agentConnection, $mailDraft) === null) {
            throw new AgentConnectionRefusedException('The address has no signature that is appended (none set, or auto-append is off).');
        }
        // the logo of a picture in the text cannot be read on a person's path without a file of the call: the test shows the rest
        $mailDraft->signatureHtml = $mailDraft->signatureHtml !== null ? AgentConnectionMailSignatureService::buildProviderHtml($mailDraft->signatureHtml, null) : null;
        $agentConnectionOperation = AgentConnectionOperation::createForPerson($agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'mailSignatureTestMail', (int)$account->id, AgentConnectionReach::ofPerson());
        $agentConnectionOperation->recipients = [$address];
        $agentConnectionOperation->approvalSummary = 'Signature test mail to ' . $address;
        $agentConnectionOperation->stepArguments->mailDraft = $mailDraft;
        $this->getMailSignatureOperationsService()->runPersonStep($agentConnectionOperation);
        $responseDto = $this->buildMailSignaturesResponse($agentConnection, false);
        $responseDto->note = 'Test mail sent to ' . $address . '.';
        return $responseDto;
    }

    /** Whether the account may change the connection's signatures (the manage check of the connection routes) */
    protected function mayChangeMailSignaturesOf(Account $account, AgentConnection $agentConnection): bool
    {
        try {
            $this->requireManageableConnection($account, (int)$agentConnection->id);
            return true;
        } catch (ForbiddenException|NotFoundException) {
            return false;
        }
    }

    /** The section's state: per send-as address its signature row, versions and the provider's signature */
    protected function buildMailSignaturesResponse(AgentConnection $agentConnection, bool $syncWithProvider): AdminAgentConnectionMailSignaturesGetResponseDto
    {
        $signatureService = $this->getMailSignatureServiceOfEndpoints();
        $providerSignatures = $signatureService->findProviderSignatures($agentConnection);
        $sendAsAddresses = $providerSignatures?->listSendAsAddresses() ?? new AgentConnectionMailSendAsAddresses();
        $responseDto = new AdminAgentConnectionMailSignaturesGetResponseDto();
        $responseDto->connectionId = (int)$agentConnection->id;
        $responseDto->provider = $agentConnection->provider;
        $addresses = [];
        foreach ($sendAsAddresses->getElements() as $sendAsAddress) {
            $addresses[$sendAsAddress->address] = $sendAsAddress;
        }
        $ownAddress = mb_strtolower(trim((string)$agentConnection->externalAddress));
        if ($ownAddress !== '' && !isset($addresses[$ownAddress])) {
            $addresses[$ownAddress] = null;
        }
        foreach ($signatureService->findSignaturesOfConnection($agentConnection)->getElements() as $storedSignature) {
            $addresses[(string)$storedSignature->address] ??= null;
        }
        $canSetAtProvider = $signatureService->canSetAtProvider($agentConnection);
        foreach ($addresses as $address => $sendAsAddress) {
            if ($syncWithProvider && $providerSignatures !== null) {
                $signatureService->syncFromProvider($agentConnection, (string)$address, $sendAsAddresses);
            }
            $overview = new AgentConnectionMailSignatureOverview();
            $overview->address = (string)$address;
            $overview->displayName = $sendAsAddress?->displayName;
            $overview->isPrimary = $sendAsAddress?->isPrimary ?? ((string)$address === $ownAddress);
            $overview->hasProviderSignatures = $providerSignatures !== null;
            $overview->canSetAtProvider = $canSetAtProvider;
            $overview->needsProviderSignaturePermission = $providerSignatures !== null && !$canSetAtProvider && $agentConnection->provider === AgentConnection::PROVIDER_GOOGLE;
            $overview->providerSignatureHtml = $sendAsAddress?->signatureHtml !== null ? AgentConnectionMailSignatureService::sanitizeForeignHtml((string)$sendAsAddress->signatureHtml) : null;
            $agentConnectionMailSignature = $signatureService->findSignature($agentConnection, (string)$address);
            if ($agentConnectionMailSignature !== null) {
                $overview->source = $agentConnectionMailSignature->source;
                $overview->isAutoAppendEnabled = $agentConnectionMailSignature->isAutoAppendEnabled && $agentConnectionMailSignature->currentVersionId !== null;
                $overview->currentVersionId = $agentConnectionMailSignature->currentVersionId;
                $overview->versions = $signatureService->findVersionsOfSignature($agentConnectionMailSignature);
            }
            $responseDto->mailSignatures->add($overview);
        }
        return $responseDto;
    }

    /** A person's change: the address checked, the source chosen (GMAIL only where it can be stored there), the text before */
    protected function buildPersonSignatureChange(AgentConnection $agentConnection, AdminAgentConnectionMailSignaturePostRequestDto $requestDto, ?string $defaultSource = null): AgentConnectionMailSignatureChange
    {
        $signatureService = $this->getMailSignatureServiceOfEndpoints();
        $signatureChange = new AgentConnectionMailSignatureChange();
        $signatureChange->address = $this->requireSendAsAddressOfConnection($agentConnection, $requestDto->address);
        $requestedSource = $requestDto->source !== null ? strtoupper(trim($requestDto->source)) : $defaultSource;
        $canSetAtProvider = $signatureService->canSetAtProvider($agentConnection);
        if ($requestedSource === AgentConnectionMailSignature::SOURCE_GMAIL && !$canSetAtProvider) {
            throw new AgentConnectionRefusedException('Storing the signature in Gmail needs the signature permission: consent once more (reconsent with withMailSignaturePermission), or store it as MANAGED.');
        }
        $signatureChange->source = $requestedSource ?? ($canSetAtProvider ? AgentConnectionMailSignature::SOURCE_GMAIL : AgentConnectionMailSignature::SOURCE_MANAGED);
        if (!in_array($signatureChange->source, AgentConnectionMailSignature::SOURCES, true)) {
            throw new BadRequestException('source: GMAIL or MANAGED.');
        }
        $signatureChange->previousText = $signatureService->findCurrentVersion($agentConnection, $signatureChange->address)?->text;
        return $signatureChange;
    }

    /** Runs a person's change through the service and records it */
    protected function runPersonSignatureChange(AgentConnection $agentConnection, Account $account, AgentConnectionMailSignatureChange $signatureChange, string $what): void
    {
        $agentConnectionOperation = AgentConnectionOperation::createForPerson($agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_UPDATE, 'setMailSignature', (int)$account->id, AgentConnectionReach::ofPerson());
        $agentConnectionOperation->stepArguments->mailSignatureChange = $signatureChange;
        $this->getMailSignatureServiceOfEndpoints()->executeChange($agentConnectionOperation);
        $this->getMailSignatureActionsService()->recordAdministration($agentConnection, AgentConnectionAction::OPERATION_UPDATE, (int)$account->id, 'mail signature of ' . $signatureChange->address . ' ' . $what . ' (' . $signatureChange->source . ')');
    }

    /**
     * An address the connection sends as (its own, or a send-as address the provider lists), lower case
     *
     * @throws BadRequestException
     */
    protected function requireSendAsAddressOfConnection(AgentConnection $agentConnection, string $address): string
    {
        $address = mb_strtolower(trim($address));
        if ($address === '') {
            throw new BadRequestException('address is required.');
        }
        if ($address === mb_strtolower(trim((string)$agentConnection->externalAddress))) {
            return $address;
        }
        $providerSignatures = $this->getMailSignatureServiceOfEndpoints()->findProviderSignatures($agentConnection);
        if ($providerSignatures === null || $providerSignatures->listSendAsAddresses()->findByAddress($address) === null) {
            throw new BadRequestException('address: the connection does not send as ' . $address . '.');
        }
        return $address;
    }

    protected function getMailSignatureServiceOfEndpoints(): AgentConnectionMailSignatureService
    {
        /** @var AgentConnectionMailSignatureService $agentConnectionMailSignatureService */
        $agentConnectionMailSignatureService = DDDService::instance()->getService(AgentConnectionMailSignatureService::class);
        return $agentConnectionMailSignatureService;
    }

    protected function getMailSignatureActionsService(): AgentConnectionActionsService
    {
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        return $agentConnectionActionsService;
    }

    protected function getMailSignatureOperationsService(): AgentConnectionOperationsService
    {
        /** @var AgentConnectionOperationsService $agentConnectionOperationsService */
        $agentConnectionOperationsService = DDDService::instance()->getService(AgentConnectionOperationsService::class);
        return $agentConnectionOperationsService;
    }
}
