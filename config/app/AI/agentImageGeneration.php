<?php

declare(strict_types=1);

/**
 * The agent's image tools (read as `AI.agentImageGeneration`; skill `Agent.ImageGeneration`, package
 * `agent.imageGeneration`). Read per key: an application's file at this path sets only the keys it changes. The
 * providers and models are ddd-ai's (`AI.imageGeneration`): the tools are offered only while a provider is
 * configured, a file store keeps the results (`AgentFileSink`) and the account holds `useImageGeneration`.
 */
return [
    // false: the skill is not offered
    'enabled' => true,
    // the visible folder of the conversation's own drive that takes every result (created when missing; permanent,
    // not below `.agent/`). One name for every language: a host sets its own in its file at this path
    'folderName' => 'AI images',
    // seconds a tool waits for the drive's malware scan to release a result, so it can be shown at once
    'scanWaitSeconds' => 30,
    // the longest edge an input picture (a reference, the image to change, a mask) is sent with (at most 2048)
    'inputMaxEdgePixels' => 2048,
    // false: a `generateImageSet` wave wakes the model ONCE, when its last picture run ended (the runs' progress stays
    // in the chat's sub-agent view); true: every picture run's end wakes it, as a `delegate` wave does
    'wakesModelPerPictureOfSet' => false,
    // true: the turn a set's end opens starts with ONE contact sheet of the set's pictures (a platform `viewImages`
    // row, numbered tiles in item order): the model checks the set without a call of its own
    'showsContactSheetAtSetEnd' => true,
];
