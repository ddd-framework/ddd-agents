<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The suffixes of tool arguments of one conversation ({@see ToolArgumentDescriptionSuffix}), one per tool and argument.
 *
 * @property ToolArgumentDescriptionSuffix[] $elements
 * @method ToolArgumentDescriptionSuffix[] getElements()
 * @method ToolArgumentDescriptionSuffix|null getByUniqueKey(string $uniqueKey)
 */
class ToolArgumentDescriptionSuffixes extends ObjectSet
{
    /**
     * The suffixes of one tool by argument name, the shape {@see ToolDefinition::toOpenAiToolSchema()} takes (as its
     * prefixes of arguments filled from the space).
     *
     * @param string $toolName
     * @return string[] by argument name
     */
    public function findTextsOfToolByArgumentName(string $toolName): array
    {
        $textsByArgumentName = [];
        foreach ($this->getElements() as $toolArgumentDescriptionSuffix) {
            if ($toolArgumentDescriptionSuffix->toolName === $toolName) {
                $textsByArgumentName[$toolArgumentDescriptionSuffix->argumentName] = $toolArgumentDescriptionSuffix->text;
            }
        }
        return $textsByArgumentName;
    }
}
