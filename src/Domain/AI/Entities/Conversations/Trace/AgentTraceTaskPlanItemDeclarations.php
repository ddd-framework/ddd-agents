<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItemDeclaration;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The seeded declarations of a task plan item that are set, in the order of the item class's declaration list
 * ({@see TaskPlanItem::getSeededDeclarationKinds()}, an application's own declarations included). The fields the trace
 * item carries on its own (`ownerFacingTitle`, `doneCriterion`, `customerProgressStepKey`, `skillNames`) are left out.
 *
 * @property AgentTraceTaskPlanItemDeclaration[] $elements
 * @method AgentTraceTaskPlanItemDeclaration[] getElements()
 * @method AgentTraceTaskPlanItemDeclaration|null first()
 * @method AgentTraceTaskPlanItemDeclaration|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceTaskPlanItemDeclarations extends ObjectSet
{
    /** @var string[] Declarations the trace item shows in fields of its own */
    public const array FIELDS_SHOWN_ELSEWHERE = ['ownerFacingTitle', 'doneCriterion', 'customerProgressStepKey', 'skillNames'];

    /**
     * @param TaskPlanItem $taskPlanItem
     * @return static|null null when the item declares nothing beyond the fields shown elsewhere
     */
    public static function fromTaskPlanItem(TaskPlanItem $taskPlanItem): ?static
    {
        $agentTraceTaskPlanItemDeclarations = new static();
        foreach ($taskPlanItem->getSeededDeclarationKinds() as $fieldName => $kind) {
            if (in_array($fieldName, self::FIELDS_SHOWN_ELSEWHERE, true) || !property_exists($taskPlanItem, $fieldName)) {
                continue;
            }
            $valueText = self::describeValue($taskPlanItem->{$fieldName} ?? null);
            if ($valueText === null) {
                continue;
            }
            $agentTraceTaskPlanItemDeclaration = AgentTraceTaskPlanItemDeclaration::of($fieldName, $kind, RequestSnapshot::shortenSecretsInText($valueText));
            $agentTraceTaskPlanItemDeclarations->add($agentTraceTaskPlanItemDeclaration);
        }
        return !$agentTraceTaskPlanItemDeclarations->isEmpty() ? $agentTraceTaskPlanItemDeclarations : null;
    }

    /**
     * A declaration value as text; null for a value that is not set (null, false, an empty string or list).
     *
     * @param mixed $value
     * @return string|null
     */
    public static function describeValue(mixed $value): ?string
    {
        if ($value === null || $value === false || $value === '' || $value === []) {
            return null;
        }
        if ($value === true) {
            return 'true';
        }
        if (is_array($value)) {
            $isListOfScalars = array_is_list($value);
            foreach ($value as $entry) {
                if (!is_scalar($entry)) {
                    $isListOfScalars = false;
                    break;
                }
            }
            return $isListOfScalars
                ? implode(', ', array_map('strval', $value))
                : (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return is_scalar($value) ? (string)$value : null;
    }
}
