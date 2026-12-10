<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections\Slack;

/**
 * Links into a Slack workspace that open in that workspace: `https://<workspace>.slack.com/archives/<channel>` for a
 * channel and `…/p<message>` for one message (a reply with `?thread_ts=…&cid=…`). The workspace's address comes from
 * Slack (`auth.test` names it as `url`); a link without it would be `app_redirect`, which opens the workspace the
 * browser used last. Without a known address the builders answer null and the caller falls back to the permalink
 * Slack named for the message.
 */
class SlackWorkspaceLinks
{
    /** The address of a workspace as Slack writes it, read back as `https://<host>/`; null when it is no Slack address */
    public static function normalizeWorkspaceUrl(?string $workspaceUrl): ?string
    {
        $workspaceUrl = trim((string)$workspaceUrl);
        if ($workspaceUrl === '') {
            return null;
        }
        $host = parse_url($workspaceUrl, PHP_URL_HOST);
        $scheme = parse_url($workspaceUrl, PHP_URL_SCHEME);
        if (!is_string($host) || $scheme !== 'https' || preg_match('/^[a-z0-9][a-z0-9-]*(\.enterprise)?\.slack\.com$/i', $host) !== 1) {
            return null;
        }
        return 'https://' . mb_strtolower($host) . '/';
    }

    /** The channel in its workspace; null without a known workspace or a channel id */
    public static function buildChannelLink(?string $workspaceUrl, ?string $channelId): ?string
    {
        $workspaceUrl = static::normalizeWorkspaceUrl($workspaceUrl);
        $channelId = trim((string)$channelId);
        if ($workspaceUrl === null || preg_match('/^[A-Za-z0-9]{1,64}$/', $channelId) !== 1) {
            return null;
        }
        return $workspaceUrl . 'archives/' . $channelId;
    }

    /**
     * One message in its workspace (`p` and the message's time stamp without its dot); a reply in a thread carries
     * the thread so Slack opens it there. Null without a known workspace, a channel or a time stamp.
     */
    public static function buildMessageLink(?string $workspaceUrl, ?string $channelId, ?string $messageTs, ?string $threadTs = null): ?string
    {
        $channelLink = static::buildChannelLink($workspaceUrl, $channelId);
        $messageTs = trim((string)$messageTs);
        if ($channelLink === null || preg_match('/^\d{1,12}\.\d{1,8}$/', $messageTs) !== 1) {
            return null;
        }
        $messageLink = $channelLink . '/p' . str_replace('.', '', $messageTs);
        $threadTs = trim((string)$threadTs);
        if ($threadTs !== '' && $threadTs !== $messageTs && preg_match('/^\d{1,12}\.\d{1,8}$/', $threadTs) === 1) {
            $messageLink .= '?thread_ts=' . $threadTs . '&cid=' . trim((string)$channelId);
        }
        return $messageLink;
    }
}
