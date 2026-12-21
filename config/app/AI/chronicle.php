<?php

declare(strict_types=1);

/**
 * The agent's chronicle (`AI.chronicle`, each key read as a setting with `Config::getSetting()`: a host file without a
 * key keeps its default). The chronicle runs only when the host registers at least one area source
 * ({@see \DDD\Domain\AI\Interfaces\ChronicleAreaInterface}); without one nothing below has an effect.
 *
 * - `timezone`: the zone of the chronicle's calendar (days, ISO weeks, months, years), e.g. `Europe/Berlin`.
 * - `language`: the language the entries are written in, as the model reads it (e.g. `German`).
 * - `platformDescription`: one phrase that says what the platform is, for the writer's prompt ("a cycling app: riders
 *   record rides …"). Empty: a neutral phrase.
 * - `aiModelName`: the model of the prose; null = the writer's default. The console commands take `--model`.
 * - `catchUpDays`: the days back the scheduled run fills missing DAY entries.
 * - `overallEntry`: whether the entry across every area (`OVERALL`) is written after the areas of a period.
 * - `situation`: whether the newest entries are part of the agent's local situation
 *   ({@see \DDD\Domain\AI\Services\Chronicles\ChronicleSituationService}); `situationMaxCharacters` caps that block.
 * - `scheduleTimezone`, `scheduleCron`: the slot `app:agent:chronicle:install-schedule` gives the daily run.
 * - `scheduleTitle`: the title that command gives a new schedule (e.g. in the host's language); an existing schedule
 *   is found by it, by the package title or by its task.
 */
return [
    'timezone' => 'UTC',
    'language' => 'English',
    'platformDescription' => '',
    'aiModelName' => null,
    'catchUpDays' => 7,
    'overallEntry' => true,
    'situation' => true,
    'situationMaxCharacters' => 1200,
    'scheduleTimezone' => 'UTC',
    'scheduleCron' => '30 5 * * *',
    'scheduleTitle' => 'Write the chronicle',
];
