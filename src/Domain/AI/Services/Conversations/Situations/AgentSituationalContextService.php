<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Situations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Chronicles\ChronicleSituationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The situational texts an application composes for a conversation — the day context (the application's personal
 * text for the day) and the local situation (what happens around the space today) — and the research that fills the
 * latter on the space's first contact of the day. The core persists the texts on the conversation's working state and
 * renders them; composing them is the application's.
 *
 * The defaults answer "no situation", except the local situation, which carries the agent's chronicle when the host
 * registered its areas. An application puts a same-path subclass under its own root namespace; the core
 * resolves this service only through `DDDService::instance()->getService(AgentSituationalContextService::class)`.
 */
class AgentSituationalContextService extends Service
{
    /**
     * The day context text for a NEW conversation. The default: null (no segment).
     *
     * @param AIConversation $conversation
     * @return string|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function composeDayContextTextForNewConversation(AIConversation $conversation): ?string
    {
        return null;
    }

    /**
     * The local situation text as it stands now. The default: the agent's chronicle
     * ({@see ChronicleSituationService::composeSituationTextForAccount()}) for the conversation's account — null without
     * an area source of the host, for an account that reads no area, and while no entry exists. An application that
     * composes a situation of its own overrides this method (and may append the chronicle block to its text).
     *
     * @param AIConversation $conversation
     * @return string|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function composeLocalSituationText(AIConversation $conversation): ?string
    {
        /** @var ChronicleSituationService $chronicleSituationService */
        $chronicleSituationService = DDDService::instance()->getService(ChronicleSituationService::class);
        if (!$chronicleSituationService->isSituationActive()) {
            return null;
        }
        return $chronicleSituationService->composeSituationTextForAccount($this->findAccountOfConversation($conversation));
    }

    /**
     * The account the conversation acts for: the signed-in account when it is the conversation's, else its account read
     * as the system; null for a conversation without an account.
     *
     * @param AIConversation $conversation
     * @return Account|null
     */
    protected function findAccountOfConversation(AIConversation $conversation): ?Account
    {
        $conversationAccountId = $conversation->accountId ?? null;
        if ($conversationAccountId === null) {
            return null;
        }
        $authAccount = AuthService::instance()->getAccount();
        if ($authAccount instanceof Account && (int)$authAccount->id === (int)$conversationAccountId) {
            return $authAccount;
        }
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            $account = $conversation->account ?? null;
        } catch (Throwable) {
            $account = null;
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $account instanceof Account ? $account : null;
    }

    /**
     * Starts the local-situation research of the space on its first contact of the day (claim-fenced in the
     * application, so a second call of the same day starts nothing). The default does nothing.
     *
     * @param AIConversation $conversation
     * @return void
     */
    public function startLocalSituationResearchOnFirstContact(AIConversation $conversation): void
    {
    }
}
