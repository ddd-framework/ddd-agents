<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The owner-consent reservations a tool holds for the steps of one call ({@see OwnerConsentReservation}), in the order
 * they were reserved; each is marked used or released after the write.
 *
 * @property OwnerConsentReservation[] $elements
 * @method OwnerConsentReservation[] getElements()
 * @method OwnerConsentReservation|null first()
 * @phpstan-consistent-constructor
 */
class OwnerConsentReservations extends ObjectSet
{
}
