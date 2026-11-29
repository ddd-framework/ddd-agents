<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One budget meter of the control panel: what was spent in the current period, and the cap it is measured against
 * where one is configured. Element of {@see AgentBudgetMeters}.
 */
class AgentBudgetMeter extends ValueObject
{
    /** @var string The spend of the agent as a whole */
    public const string KIND_TOTAL = 'TOTAL';

    /** @var string The spend of one account */
    public const string KIND_ACCOUNT = 'ACCOUNT';

    /** @var string The spend of the runs of schedules */
    public const string KIND_SCHEDULED_RUNS = 'SCHEDULED_RUNS';

    /** @var string[] */
    public const array KINDS = [self::KIND_TOTAL, self::KIND_ACCOUNT, self::KIND_SCHEDULED_RUNS];

    /** @var string What the meter measures */
    #[Choice(choices: self::KINDS)]
    public string $kind = self::KIND_TOTAL;

    /** @var int|null The account of an account meter; null for the other kinds */
    public ?int $accountId = null;

    /** @var string|null A label the application supplies (an account's name); null = the client names the meter by its kind and account id */
    public ?string $label = null;

    /** @var float|null The spend of the current period in USD; null on a meter of the application that names a cap only */
    public ?float $spentInUSD = null;

    /** @var float|null The configured cap of the period in USD; null = no cap is known */
    public ?float $capInUSD = null;

    /** @var DateTime|null The start of the period this meter's spend is summed over; null = not named */
    public ?DateTime $periodFrom = null;

    /** @var DateTime|null The end of that period; null = open (the period is still running) */
    public ?DateTime $periodTo = null;

    /**
     * A meter of one kind.
     *
     * @param string $kind one of {@see self::KINDS}
     * @param float|null $spentInUSD
     * @param float|null $capInUSD
     * @param int|null $accountId
     * @param string|null $label
     * @return static
     */
    public static function forKind(string $kind, ?float $spentInUSD, ?float $capInUSD = null, ?int $accountId = null, ?string $label = null): static
    {
        $agentBudgetMeter = new static();
        $agentBudgetMeter->kind = $kind;
        $agentBudgetMeter->spentInUSD = $spentInUSD;
        $agentBudgetMeter->capInUSD = $capInUSD;
        $agentBudgetMeter->accountId = $accountId;
        $agentBudgetMeter->label = $label;
        return $agentBudgetMeter;
    }

    /** The key two meters of the same thing share: the kind, and the account of an account meter. */
    public function uniqueKey(): string
    {
        return $this->kind . '_' . ($this->accountId ?? '');
    }
}
