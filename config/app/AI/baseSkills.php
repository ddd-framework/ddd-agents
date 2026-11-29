<?php

declare(strict_types=1);

/**
 * The base skills (read as `Config::get('AI.baseSkills')`, {@see \DDD\Domain\AI\Services\Skills\AISkillsService::CONFIG_BASE_SKILLS}):
 * skill names the platform loads in every conversation, pinned and without a line in the skill catalog
 * ({@see \DDD\Domain\AI\Entities\Skills\AISkill::$isBaseSkill}). Each must be a bound root skill; no other skill binds
 * its packages (the skill-file lint reports both). The offer gates and a purpose rail hold as for any skill. An
 * application's file at the same path replaces this one whole.
 */
return [];
