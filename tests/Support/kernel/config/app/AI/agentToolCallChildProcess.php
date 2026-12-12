<?php

declare(strict_types=1);

/**
 * The suite's kernel has no console script: its tool calls run inline, as a host that switched the child processes off
 * (the package default forks with the project's bin/console).
 */
return [
    'consoleScript' => null,
];
