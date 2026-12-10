<?php

declare(strict_types=1);

/**
 * How the agent's skills reach the chat model — read per key as settings (`Config::getSetting('AI.agentSkills.<key>')`):
 * an application's own `config/app/AI/agentSkills.php` (or its stage file) wins per key, a key it leaves out keeps
 * this default.
 *
 * `subSkillToolDiscovery`: how the model learns what lies below a skill
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\SubSkillToolDiscovery}): `hierarchy` (the default: the catalog
 * lists the top level, a loaded skill lists its direct sub-skills), or one of the measured arms `catalogIndex`,
 * `loadTool`, `both`, `loadToolByName`, `off`. An evaluation run compares them with `--sub-skill-tool-discovery`.
 */
return [
    'subSkillToolDiscovery' => 'hierarchy',
];
