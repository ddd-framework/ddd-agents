<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * The budget meters of the control panel for the current period (read-only): the agent's total spend, the accounts
 * that spent most, and the runs of schedules, each with its cap where one is known.
 *
 * WHAT THE SPEND SUMS. One of two sources, named by {@see self::$spendSource}:
 * - {@see self::SPEND_SOURCE_MESSAGE_ROWS} (the package's read): what the conversations' message rows booked since
 *   the start of the period — the cost of each model step plus what its tool call booked while it ran — over the
 *   conversations of the environment of the process, evaluation runs left out
 *   ({@see AgentConversationPopulation}). Cost booked outside the message rows (decision calls, summaries, a call's
 *   audio) is missing.
 * - {@see self::SPEND_SOURCE_APPLICATION}: the application's own figures (its usage log). An application whose
 *   statistics take their cost from a usage log supplies its meters with {@see self::$isSpendOfTheApplication}, so
 *   the meters and the statistics sum the same bookings; the package then reads no message row.
 *
 * Without that mark the caps and single figures of the application are merged over the package's meters: a meter the
 * application supplies replaces the package's meter of the same kind and account
 * ({@see self::mergeMetersOfTheApplication()}).
 */
class AgentBudgetMeters extends ValueObject
{
    /** @var string The spend is the sum of the conversations' message rows */
    public const string SPEND_SOURCE_MESSAGE_ROWS = 'MESSAGE_ROWS';

    /** @var string The spend is the application's own figure (its usage log) */
    public const string SPEND_SOURCE_APPLICATION = 'APPLICATION';

    /** @var DateTime|null The start of the period the spend is summed over; null = the application names no period and the package read none */
    public ?DateTime $periodFrom = null;

    /** @var DateTime|null The end of the period; null = open (the period is still running) */
    public ?DateTime $periodTo = null;

    /** @var AgentBudgetMeter[] The meters: the total first, then the runs of schedules, then the accounts by spend */
    public array $meters = [];

    /** @var bool Whether any meter carries a cap */
    public bool $hasCaps = false;

    /**
     * @var bool Set by the application on the meters it supplies: true = its meters are the whole spend (total, runs
     * of schedules, the accounts it wants listed), and the package adds no meter of its own from the message rows.
     */
    public bool $isSpendOfTheApplication = false;

    /** @var string Where the spend of the meters comes from */
    #[Choice(choices: [self::SPEND_SOURCE_MESSAGE_ROWS, self::SPEND_SOURCE_APPLICATION])]
    public string $spendSource = self::SPEND_SOURCE_MESSAGE_ROWS;

    /** @var Date|null The first day the source of the spend holds data for; a period that starts before it is not covered in full. Null when unknown. */
    public ?Date $spendDataAvailableFrom = null;

    /**
     * Adds a meter; a meter of the same kind and account that is already there is replaced.
     *
     * @param AgentBudgetMeter $agentBudgetMeter
     * @return void
     */
    public function addMeter(AgentBudgetMeter $agentBudgetMeter): void
    {
        foreach ($this->meters as $index => $existingMeter) {
            if ($existingMeter->uniqueKey() === $agentBudgetMeter->uniqueKey()) {
                $this->meters[$index] = $agentBudgetMeter;
                $this->hasCaps = $this->hasCaps || $agentBudgetMeter->capInUSD !== null;
                return;
            }
        }
        $this->meters[] = $agentBudgetMeter;
        $this->hasCaps = $this->hasCaps || $agentBudgetMeter->capInUSD !== null;
    }

    /**
     * Takes the application's meters over the package's: a meter of the same kind and account takes the application's
     * cap, label and — where the application names one — spend; a meter the package does not have is added. The
     * application's period replaces the package's when it names one.
     *
     * @param AgentBudgetMeters $metersOfTheApplication
     * @return void
     */
    public function mergeMetersOfTheApplication(AgentBudgetMeters $metersOfTheApplication): void
    {
        $this->periodFrom = $metersOfTheApplication->periodFrom ?? $this->periodFrom;
        $this->periodTo = $metersOfTheApplication->periodTo ?? $this->periodTo;
        $this->spendDataAvailableFrom = $metersOfTheApplication->spendDataAvailableFrom ?? $this->spendDataAvailableFrom;
        foreach ($metersOfTheApplication->meters as $meterOfTheApplication) {
            $mergedMeter = clone $meterOfTheApplication;
            foreach ($this->meters as $packageMeter) {
                if ($packageMeter->uniqueKey() === $meterOfTheApplication->uniqueKey()) {
                    $mergedMeter->spentInUSD ??= $packageMeter->spentInUSD;
                    $mergedMeter->label ??= $packageMeter->label;
                }
            }
            $this->addMeter($mergedMeter);
        }
    }

    /**
     * Sets the period of the meters on every meter that names none of its own, and the given labels on the account
     * meters without a label.
     *
     * @param array<int, string> $labelsByAccountId account id => label
     * @return void
     */
    public function applyPeriodAndAccountLabelsToMeters(array $labelsByAccountId = []): void
    {
        foreach ($this->meters as $agentBudgetMeter) {
            $agentBudgetMeter->periodFrom ??= $this->periodFrom;
            $agentBudgetMeter->periodTo ??= $this->periodTo;
            if ($agentBudgetMeter->kind !== AgentBudgetMeter::KIND_ACCOUNT || $agentBudgetMeter->accountId === null) {
                continue;
            }
            $label = trim((string)($labelsByAccountId[$agentBudgetMeter->accountId] ?? ''));
            if ($label !== '' && trim((string)($agentBudgetMeter->label ?? '')) === '') {
                $agentBudgetMeter->label = $label;
            }
        }
    }

    /**
     * The ids of the accounts that have a meter.
     *
     * @return int[]
     */
    public function getAccountIdsOfMeters(): array
    {
        $accountIds = [];
        foreach ($this->meters as $agentBudgetMeter) {
            if ($agentBudgetMeter->kind === AgentBudgetMeter::KIND_ACCOUNT && $agentBudgetMeter->accountId !== null) {
                $accountIds[] = $agentBudgetMeter->accountId;
            }
        }
        return array_values(array_unique($accountIds));
    }
}
