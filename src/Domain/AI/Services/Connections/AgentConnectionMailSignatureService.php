<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailSendAsAddresses;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureDesign;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureEvidence;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatures;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVariant;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVariants;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersion;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersions;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailSignaturesAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionHtmlTextExtractor;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Datafilter;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\SafeXml;
use DDD\Infrastructure\Untrusted\UntrustedContentException;
use DOMElement;
use DOMXPath;

/**
 * Mail signatures of the agent connections ({@see AgentConnectionMailSignature}, versions
 * {@see AgentConnectionMailSignatureVersion}). Since 0.43.0.
 *
 * - Append ({@see applyToDraft()}): the current version of the draft's send-as address, once, after the body and above
 *   a forwarded mail; skipped when the address has none, auto-append is off, the call says `withoutSignature`, or the
 *   body already ends with it (compared normalised).
 * - Derive ({@see deriveVariants()}): the closing blocks of the sent mails the owner wrote (mails the package composed
 *   are left out), found and grouped in code; every line of a variant is a line of a sent mail. What no mail carries
 *   (a phone number, a web address) is named as not found, never filled in.
 * - Design ({@see buildDesign()}): fixed mail-safe layouts filled with given lines, an accent colour and an optional
 *   logo; every value escaped; no HTML from the model.
 * - Set ({@see executeChange()}): a MAIL UPDATE step after the owner's yes (or a person's own step in the admin) writes a
 *   new version; source GMAIL also sets it in Gmail (`sendAs.patch`). A revert is the same step with an older version.
 * - Sync ({@see syncFromProvider()}): reads Gmail's signature; a state changed there becomes a version
 *   CHANGED_AT_PROVIDER.
 *
 * Reads and writes run with the entity rights switched off: the callers (the mail tools behind the connection gate,
 * the admin routes behind the connection's manage check) decide who may.
 *
 * Before the DDL of the two tables ({@see AgentConnectionMailSignatureSchemaService}) nothing is read (no signature is
 * appended, no version listed) and every write is refused with the missing tables named; mails are drafted and sent as
 * before.
 */
class AgentConnectionMailSignatureService extends Service
{
    /** @var string The Content-ID of the logo in a signature's HTML (`cid:signature-logo`) */
    public const string LOGO_CONTENT_ID = 'signature-logo';

    /** @var string The background a dark mail program shows */
    public const string DARK_BACKGROUND = '#1f1f1f';

    /** @var float The least contrast of the accent colour used as text (WCAG large text) */
    public const float MINIMUM_ACCENT_CONTRAST = 3.0;

    /** @var int The most bytes of a signature's HTML a person or the provider gives (Gmail keeps far less) */
    public const int MAXIMUM_SIGNATURE_HTML_BYTES = 65536;

    /** @var int A picture this small in width or height (pixels) is a tracking pixel ({@see removeTrackingPixels()}) */
    public const int TRACKING_PIXEL_MAXIMUM_EDGE = 2;

    /** @var string The id of the element a fragment is parsed in */
    public const string HTML_ROOT_ID = 'mail-signature-root';

    /** @var int The most lines of a signature */
    public const int MAXIMUM_LINES = 12;

    /** @var string The closing lines a closing block follows (German and English), matched on a trimmed line */
    public const string CLOSING_LINE_PATTERN = '/^((viele|beste|liebe|herzliche|freundliche|sonnige|schöne|mit (den )?(besten|freundlichen|herzlichen|sonnigen) )?\s*(grüße|grüsse|gruß|gruss)( aus .{1,40})?|(best|kind|warm|many thanks and best)? ?regards|best|cheers|thanks|thank you|danke( dir| euch| ihnen)?|lg|vg|bg|mfg|liebe grüße|cu|ciao)[,.!]?$/iu';

    /** @var string A line that starts the quoted or forwarded part of a mail */
    public const string QUOTE_START_PATTERN = '/^(>|on .{4,200} wrote:$|am .{4,200} schrieb .{1,200}:$|-{2,}\s*(original message|ursprüngliche nachricht|forwarded message|weitergeleitete nachricht)|_{5,}$|von: .+|from: .+ <.+@.+>)/iu';

    /**
     * Appends the current signature of the draft's send-as address (the connection's address when the draft names
     * none). Returns the version appended, null when none was (see the class text for when).
     */
    public function applyToDraft(AgentConnection $agentConnection, AgentConnectionMailDraft $mailDraft, bool $withoutSignature = false): ?AgentConnectionMailSignatureVersion
    {
        if ($withoutSignature) {
            return null;
        }
        $address = (string)($mailDraft->fromAddress ?? $agentConnection->externalAddress ?? '');
        $agentConnectionMailSignature = $address !== '' ? $this->findSignature($agentConnection, $address) : null;
        if ($agentConnectionMailSignature === null || !$agentConnectionMailSignature->isAutoAppendEnabled || $agentConnectionMailSignature->currentVersionId === null) {
            return null;
        }
        $currentVersion = $this->findVersion((int)$agentConnectionMailSignature->currentVersionId);
        if ($currentVersion === null || trim((string)$currentVersion->text) === '') {
            return null;
        }
        if (static::endsWithSignature($mailDraft->bodyText, (string)$currentVersion->text)) {
            return null;
        }
        $mailDraft->signatureVersionId = (int)$currentVersion->id;
        $mailDraft->signatureText = trim((string)$currentVersion->text);
        $mailDraft->signatureHtml = $currentVersion->html !== null && trim($currentVersion->html) !== '' ? $currentVersion->html : null;
        return $currentVersion;
    }

    /** Whether a body already ends with the signature (letters and digits compared, a leading `-- ` ignored). Pure. */
    public static function endsWithSignature(string $bodyText, string $signatureText): bool
    {
        $normalizedSignature = static::normalizeForCompare($signatureText);
        return $normalizedSignature !== '' && str_ends_with(static::normalizeForCompare($bodyText), $normalizedSignature);
    }

    /** Lower case, only letters, digits and `@+.` kept: two texts that differ only in spacing or punctuation compare equal. Pure. */
    public static function normalizeForCompare(string $text): string
    {
        return (string)preg_replace('/[^\p{L}\p{N}@+.]+/u', '', mb_strtolower($text));
    }

    // --- derive --------------------------------------------------------------------------------------------------------

    /**
     * The closing block of one sent mail's text: the quoted part cut off, then the lines after a `-- ` line, else the
     * lines after the last closing line ("Viele Grüße", "Best regards") among the last 15 lines; blank lines at the ends
     * dropped, runs of blank lines kept as one, at most {@see MAXIMUM_LINES} lines. Null when the mail has none. Pure.
     *
     * @return string[]|null
     */
    public static function extractClosingBlock(string $bodyText): ?array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $bodyText));
        $ownLines = [];
        foreach ($lines as $line) {
            if (preg_match(static::QUOTE_START_PATTERN, trim($line)) === 1) {
                break;
            }
            $ownLines[] = rtrim($line);
        }
        $blockStart = null;
        foreach ($ownLines as $lineIndex => $line) {
            if ($line === '--' || $line === '-- ') {
                $blockStart = $lineIndex + 1;
            }
        }
        if ($blockStart === null) {
            $searchFrom = max(0, count($ownLines) - 15);
            for ($lineIndex = count($ownLines) - 1; $lineIndex >= $searchFrom; $lineIndex--) {
                if (preg_match(static::CLOSING_LINE_PATTERN, trim($ownLines[$lineIndex])) === 1) {
                    $blockStart = $lineIndex + 1;
                    break;
                }
            }
        }
        if ($blockStart === null) {
            return null;
        }
        $blockLines = [];
        foreach (array_slice($ownLines, $blockStart) as $line) {
            $line = trim($line);
            if ($line === '' && ($blockLines === [] || end($blockLines) === '')) {
                continue;
            }
            $blockLines[] = $line;
        }
        while ($blockLines !== [] && end($blockLines) === '') {
            array_pop($blockLines);
        }
        if ($blockLines === [] || count($blockLines) > static::MAXIMUM_LINES + 4) {
            return null;
        }
        return array_slice($blockLines, 0, static::MAXIMUM_LINES);
    }

    /**
     * The variants of the closing blocks of the sent mails from `$address` (null = every sent mail), newest variant
     * first. A mail the package composed is left out. The proposed variant is the newest one carried by at least two
     * mails, else the newest one; every variant names its differences to it. Pure apart from the clock.
     *
     */
    public static function deriveVariants(AgentConnectionMailMessages $sentMails, ?string $address = null): AgentConnectionMailSignatureVariants
    {
        $address = $address !== null ? mb_strtolower(trim($address)) : null;
        $mailsRead = 0;
        /** @var array<string, AgentConnectionMailSignatureVariant> $variantsByKey */
        $variantsByKey = [];
        foreach ($sentMails->getElements() as $sentMail) {
            if ($sentMail->isComposedByAgent || ($address !== null && $address !== '' && mb_strtolower($sentMail->getFromAddress()) !== $address)) {
                continue;
            }
            $mailsRead++;
            $closingBlock = static::extractClosingBlock((string)$sentMail->bodyText);
            if ($closingBlock === null) {
                continue;
            }
            $variantKey = static::normalizeForCompare(implode("\n", $closingBlock));
            if ($variantKey === '') {
                continue;
            }
            $agentConnectionMailSignatureVariant = $variantsByKey[$variantKey] ?? null;
            if ($agentConnectionMailSignatureVariant === null) {
                $agentConnectionMailSignatureVariant = new AgentConnectionMailSignatureVariant();
                $agentConnectionMailSignatureVariant->lines = $closingBlock;
                $variantsByKey[$variantKey] = $agentConnectionMailSignatureVariant;
            }
            $evidence = $agentConnectionMailSignatureVariant->evidence;
            $evidence->mailsCarryingIt++;
            $sentAt = $sentMail->sentAt;
            if ($sentAt !== null) {
                if ($evidence->lastUsedAt === null || $sentAt->getTimestamp() > $evidence->lastUsedAt->getTimestamp()) {
                    $evidence->lastUsedAt = $sentAt;
                    // the lines as the newest mail has them
                    $agentConnectionMailSignatureVariant->lines = $closingBlock;
                }
                if ($evidence->firstUsedAt === null || $sentAt->getTimestamp() < $evidence->firstUsedAt->getTimestamp()) {
                    $evidence->firstUsedAt = $sentAt;
                }
            }
            if (count($evidence->exampleMessageIds) < 3) {
                $evidence->exampleMessageIds[] = $sentMail->messageId;
                $evidence->exampleSubjects[] = mb_substr($sentMail->subject, 0, 120);
            }
        }
        $variants = array_values($variantsByKey);
        foreach ($variants as $variant) {
            $variant->evidence->mailsRead = $mailsRead;
        }
        usort($variants, [static::class, 'compareByLastUse']);
        $proposedVariant = null;
        foreach ($variants as $variant) {
            if ($variant->evidence->mailsCarryingIt >= 2) {
                $proposedVariant = $variant;
                break;
            }
        }
        $proposedVariant ??= $variants[0] ?? null;
        if ($proposedVariant !== null) {
            $proposedVariant->isProposed = true;
            foreach ($variants as $variant) {
                $variant->differencesToProposed = $variant === $proposedVariant ? [] : static::describeLineDifferences($proposedVariant->lines, $variant->lines);
            }
        }
        $agentConnectionMailSignatureVariants = new AgentConnectionMailSignatureVariants();
        foreach ($variants as $variant) {
            $agentConnectionMailSignatureVariants->add($variant);
        }
        return $agentConnectionMailSignatureVariants;
    }

    /** Newest last use first; a variant without a date last */
    public static function compareByLastUse(AgentConnectionMailSignatureVariant $firstVariant, AgentConnectionMailSignatureVariant $secondVariant): int
    {
        return ($secondVariant->evidence->lastUsedAt?->getTimestamp() ?? 0) <=> ($firstVariant->evidence->lastUsedAt?->getTimestamp() ?? 0);
    }

    /**
     * The lines `$otherLines` has and `$baseLines` lacks (`+ line`) and the reverse (`- line`), compared normalised. Pure.
     *
     * @param string[] $baseLines
     * @param string[] $otherLines
     * @return string[]
     */
    public static function describeLineDifferences(array $baseLines, array $otherLines): array
    {
        $baseKeys = [];
        foreach ($baseLines as $baseLine) {
            $baseKeys[static::normalizeForCompare($baseLine)] = true;
        }
        $otherKeys = [];
        $differences = [];
        foreach ($otherLines as $otherLine) {
            $otherKey = static::normalizeForCompare($otherLine);
            $otherKeys[$otherKey] = true;
            if ($otherKey !== '' && !isset($baseKeys[$otherKey])) {
                $differences[] = '+ ' . $otherLine;
            }
        }
        foreach ($baseLines as $baseLine) {
            $baseKey = static::normalizeForCompare($baseLine);
            if ($baseKey !== '' && !isset($otherKeys[$baseKey])) {
                $differences[] = '- ' . $baseLine;
            }
        }
        return $differences;
    }

    /**
     * What the lines lack that a business signature usually carries: a phone number, a web address. Named "not found",
     * never filled in. Pure.
     *
     * @param string[] $lines
     * @return string[]
     */
    public static function findMissingParts(array $lines): array
    {
        $text = implode("\n", $lines);
        $missingParts = [];
        if (preg_match('/(\+|\b0)\d[\d \/().-]{5,}\d/', $text) !== 1) {
            $missingParts[] = 'phone number';
        }
        if (preg_match('/(https?:\/\/|www\.)\S+|\b[a-z0-9-]+\.(de|com|net|org|eu|io|at|ch)\b/i', $text) !== 1) {
            $missingParts[] = 'web address';
        }
        return $missingParts;
    }

    // --- design --------------------------------------------------------------------------------------------------------

    /**
     * One designed signature: `$lines` (the first line bold, a line that is an address or a link becomes a link) in the
     * layout, the accent colour checked for contrast on light and dark backgrounds, the logo as `$logoSource` (the
     * Content-ID form `cid:signature-logo` or an https address), its alt text the first line. Every value escaped.
     * Pure.
     *
     * @param string[] $lines
     * @throws AgentConnectionRefusedException an unknown layout, no lines, a colour or logo address of another form
     */
    public static function buildDesign(string $layout, array $lines, ?string $accentColor = null, ?string $logoSource = null): AgentConnectionMailSignatureDesign
    {
        if (!in_array($layout, AgentConnectionMailSignatureDesign::LAYOUTS, true)) {
            throw new AgentConnectionRefusedException('The layout is one of ' . implode(', ', AgentConnectionMailSignatureDesign::LAYOUTS) . '.');
        }
        $lines = array_slice(array_values(array_filter(array_map('trim', array_map('strval', $lines)), 'strlen')), 0, static::MAXIMUM_LINES);
        if ($lines === []) {
            throw new AgentConnectionRefusedException('A signature needs at least one line.');
        }
        foreach ($lines as $line) {
            if (mb_strlen($line) > 200) {
                throw new AgentConnectionRefusedException('A signature line has at most 200 characters.');
            }
        }
        $accentColor = $accentColor !== null && trim($accentColor) !== '' ? mb_strtolower(trim($accentColor)) : null;
        if ($accentColor !== null && preg_match('/^#[0-9a-f]{6}$/', $accentColor) !== 1) {
            throw new AgentConnectionRefusedException('The accent colour is written #rrggbb.');
        }
        if ($logoSource !== null && $logoSource !== 'cid:' . static::LOGO_CONTENT_ID && preg_match('#^https://[^\s"\'<>]{1,480}$#', $logoSource) !== 1) {
            throw new AgentConnectionRefusedException('A logo is a picture file of the drive or an https address of a public picture.');
        }
        if ($layout === AgentConnectionMailSignatureDesign::LAYOUT_LOGO_LEFT && $logoSource === null) {
            throw new AgentConnectionRefusedException('The layout LOGO_LEFT needs a logo (logoFileReference or logoPublicUrl).');
        }
        $design = new AgentConnectionMailSignatureDesign();
        $design->layout = $layout;
        $design->accentColor = $accentColor;
        $design->text = implode("\n", $lines);
        $textColorOfAccent = null;
        if ($accentColor !== null) {
            $design->contrastOnLight = round(static::computeContrastRatio($accentColor, '#ffffff'), 2);
            $design->contrastOnDark = round(static::computeContrastRatio($accentColor, static::DARK_BACKGROUND), 2);
            // the accent colours the name only where it reads on both backgrounds; else it stays on the bar
            if ($design->contrastOnLight >= static::MINIMUM_ACCENT_CONTRAST && $design->contrastOnDark >= static::MINIMUM_ACCENT_CONTRAST) {
                $textColorOfAccent = $accentColor;
            } else {
                $design->notes[] = sprintf('The accent colour reads too weakly as text (light %.1f, dark %.1f; at least %.1f): it colours only the bar, the name stays in the text colour.', $design->contrastOnLight, $design->contrastOnDark, static::MINIMUM_ACCENT_CONTRAST);
            }
        }
        $lineHtml = [];
        foreach ($lines as $lineIndex => $line) {
            $escapedLine = static::buildLineHtml($line);
            $lineHtml[] = $lineIndex === 0
                ? '<strong' . ($textColorOfAccent !== null ? ' style="color:' . $textColorOfAccent . '"' : '') . '>' . $escapedLine . '</strong>'
                : $escapedLine;
        }
        $linesBlock = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45">' . implode('<br>', $lineHtml) . '</div>';
        $logoHtml = $logoSource !== null
            ? '<!--logo--><img src="' . htmlspecialchars($logoSource, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" alt="' . htmlspecialchars($lines[0], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" width="64" style="display:block;border:0;max-width:64px;height:auto"><!--/logo-->'
            : '';
        $design->html = match ($layout) {
            AgentConnectionMailSignatureDesign::LAYOUT_PLAIN => ($logoHtml !== '' ? '<div style="margin-bottom:6px">' . $logoHtml . '</div>' : '') . $linesBlock,
            AgentConnectionMailSignatureDesign::LAYOUT_LOGO_LEFT => '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td style="padding-right:12px;vertical-align:top">' . $logoHtml . '</td><td style="vertical-align:top">' . $linesBlock . '</td></tr></table>',
            default => '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-left:3px solid ' . ($accentColor ?? '#888888') . ';padding-left:10px;vertical-align:top">'
                . ($logoHtml !== '' ? '<div style="margin-bottom:6px">' . $logoHtml . '</div>' : '') . $linesBlock . '</td></tr></table>',
        };
        return $design;
    }

    /** One line as HTML: escaped; a mail address or a web address becomes a link. Pure. */
    public static function buildLineHtml(string $line): string
    {
        $escapedLine = htmlspecialchars($line, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/', $line) === 1) {
            return '<a href="mailto:' . $escapedLine . '" style="color:inherit">' . $escapedLine . '</a>';
        }
        if (preg_match('#^(https?://|www\.)[^\s"<>]+$#i', $line) === 1) {
            $url = str_starts_with(mb_strtolower($line), 'www.') ? 'https://' . $line : $line;
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" style="color:inherit">' . $escapedLine . '</a>';
        }
        return $escapedLine;
    }

    /** The WCAG contrast ratio of two colours (#rrggbb). Pure. */
    public static function computeContrastRatio(string $firstColor, string $secondColor): float
    {
        $firstLuminance = static::computeRelativeLuminance($firstColor);
        $secondLuminance = static::computeRelativeLuminance($secondColor);
        return (max($firstLuminance, $secondLuminance) + 0.05) / (min($firstLuminance, $secondLuminance) + 0.05);
    }

    public static function computeRelativeLuminance(string $color): float
    {
        $channels = [];
        foreach ([1, 3, 5] as $offset) {
            $channel = hexdec(substr($color, $offset, 2)) / 255;
            $channels[] = $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * The HTML a signature stored in Gmail carries: the logo of the Content-ID form replaced by `$logoPublicUrl`, or
     * dropped without one (Gmail cannot carry a picture of the mail itself). Pure.
     */
    public static function buildProviderHtml(string $html, ?string $logoPublicUrl): string
    {
        if ($logoPublicUrl !== null && preg_match('#^https://[^\s"\'<>]{1,480}$#', $logoPublicUrl) === 1) {
            return str_replace('cid:' . static::LOGO_CONTENT_ID, htmlspecialchars($logoPublicUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $html);
        }
        return (string)preg_replace('/<!--logo-->.*?<!--\/logo-->/s', '', $html);
    }

    /** sha256 of the normalised HTML and text forms. Pure. */
    public static function buildContentHash(string $html, string $text): string
    {
        return hash('sha256', trim((string)preg_replace('/\s+/', ' ', $html)) . "\n" . trim((string)preg_replace('/\s+/', ' ', $text)));
    }

    /**
     * The hash a provider comparison uses: of the visible text only, compared normalised (Gmail rewrites the HTML it
     * stores, so the HTML of a state set here never comes back byte for byte). Pure.
     */
    public static function buildProviderTextHash(string $html): string
    {
        return hash('sha256', static::normalizeForCompare(static::buildTextOfHtml($html)));
    }

    /**
     * A person's or the provider's HTML: sanitised with Core's standard ({@see Datafilter::sanitizeHtml()}: no script,
     * no handler, no form, no `javascript:` / `data:` address; links and https pictures kept), without tracking pixels
     * ({@see removeTrackingPixels()}, before and after the sanitiser) and sanitised once more as the last step. Over
     * {@see MAXIMUM_SIGNATURE_HTML_BYTES} refused.
     *
     * @throws AgentConnectionRefusedException too large
     */
    public static function sanitizeForeignHtml(string $html): string
    {
        if (strlen($html) > static::MAXIMUM_SIGNATURE_HTML_BYTES) {
            throw new AgentConnectionRefusedException(sprintf('A signature has at most %d KB of HTML.', intdiv(static::MAXIMUM_SIGNATURE_HTML_BYTES, 1024)));
        }
        // pixels hidden by a style go before the sanitiser drops the style (and the picture would show); tiny ones after
        $sanitizedHtml = trim(Datafilter::sanitizeHtml(static::removeTrackingPixels($html)));
        $htmlWithoutPixels = static::removeTrackingPixels($sanitizedHtml);
        return $htmlWithoutPixels === $sanitizedHtml ? $sanitizedHtml : trim(Datafilter::sanitizeHtml($htmlWithoutPixels));
    }

    /**
     * The HTML without pictures nobody sees: an `img` of at most {@see TRACKING_PIXEL_MAXIMUM_EDGE} pixels in width or
     * height (attribute or style) or hidden by its style. A signature is in every mail: such a picture would tell its
     * sender each time a recipient opens one. Parsed through {@see SafeXml}; unchanged when it holds no such picture.
     */
    public static function removeTrackingPixels(string $html): string
    {
        if (stripos($html, '<img') === false) {
            return $html;
        }
        try {
            $domDocument = SafeXml::loadHtml('<div id="' . static::HTML_ROOT_ID . '">' . $html . '</div>', static::MAXIMUM_SIGNATURE_HTML_BYTES * 2);
        } catch (UntrustedContentException) {
            return '';
        }
        $removedPixel = false;
        foreach (iterator_to_array($domDocument->getElementsByTagName('img')) as $imageElement) {
            if ($imageElement instanceof DOMElement && static::isTrackingPixel($imageElement)) {
                $imageElement->parentNode?->removeChild($imageElement);
                $removedPixel = true;
            }
        }
        $rootElement = (new DOMXPath($domDocument))->query('//div[@id="' . static::HTML_ROOT_ID . '"]')?->item(0);
        if (!$removedPixel || !$rootElement instanceof DOMElement) {
            return $html;
        }
        $remainingHtml = '';
        foreach ($rootElement->childNodes as $childNode) {
            $remainingHtml .= (string)$domDocument->saveHTML($childNode);
        }
        return $remainingHtml;
    }

    /** Whether a picture is one nobody sees (tiny or hidden). Pure. */
    public static function isTrackingPixel(DOMElement $imageElement): bool
    {
        foreach (['width', 'height'] as $edgeName) {
            $edgeValue = trim($imageElement->getAttribute($edgeName));
            if ($edgeValue !== '' && preg_match('/^\d+(\.\d+)?(px)?$/i', $edgeValue) === 1 && (float)$edgeValue <= static::TRACKING_PIXEL_MAXIMUM_EDGE) {
                return true;
            }
        }
        $style = mb_strtolower((string)preg_replace('/\s+/', '', $imageElement->getAttribute('style')));
        if (preg_match('/(^|;)(max-)?(width|height):(\d+(\.\d+)?)px/', $style, $edgeMatch) === 1 && (float)$edgeMatch[4] <= static::TRACKING_PIXEL_MAXIMUM_EDGE) {
            return true;
        }
        return preg_match('/(^|;)(display:none|visibility:hidden|opacity:0(\.0+)?(;|$))/', $style) === 1;
    }

    /** The text form of an HTML signature (its visible text, blank lines collapsed). Pure. */
    public static function buildTextOfHtml(string $html): string
    {
        $html = (string)preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = (string)preg_replace('#</(p|div|tr|li|h[1-6])>#i', "\n", $html);
        $text = AgentConnectionHtmlTextExtractor::extractVisibleText($html);
        return trim((string)preg_replace("/\n{3,}/", "\n\n", $text));
    }

    // --- set, sync, read -----------------------------------------------------------------------------------------------

    /**
     * Runs a MAIL UPDATE step (the owner's yes or a person's own step given): for source GMAIL the provider's signature
     * is set first (the logo as its public address or left out), then a new version is written and made current. A
     * revert copies the older version's forms into a new version REVERTED. Called only by the connection gate
     * ({@see AgentConnectionOperationsService::executeStep()}).
     *
     * @throws AgentConnectionRefusedException
     */
    public function executeChange(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        $this->requireSignatureTables();
        $signatureChange = $agentConnectionOperation->stepArguments->mailSignatureChange;
        if ($signatureChange === null) {
            throw new AgentConnectionRefusedException('The step carries no signature.');
        }
        $agentConnection = $agentConnectionOperation->agentConnection;
        $agentConnectionMailSignature = $this->findSignature($agentConnection, $signatureChange->address) ?? $this->createSignature($agentConnection, $signatureChange->address, $signatureChange->source);
        $html = $signatureChange->html;
        $text = $signatureChange->text;
        $layout = $signatureChange->layout;
        $logoFileReference = $signatureChange->logoFileReference;
        $logoPublicUrl = $signatureChange->logoPublicUrl;
        if ($signatureChange->revertToVersionId !== null) {
            $revertedVersion = $this->findVersion($signatureChange->revertToVersionId);
            if ($revertedVersion === null || (int)$revertedVersion->agentConnectionMailSignatureId !== (int)$agentConnectionMailSignature->id) {
                throw new AgentConnectionRefusedException('That version does not belong to this signature.');
            }
            $html = (string)$revertedVersion->html;
            $text = (string)$revertedVersion->text;
            $layout = $revertedVersion->layout;
            $logoFileReference = $revertedVersion->logoFileReference;
            $logoPublicUrl = $revertedVersion->logoPublicUrl;
        }
        // HTML no layout of the package built (a person's, the provider's) is sanitised again right before it is kept
        if ($layout === null) {
            $html = static::sanitizeForeignHtml($html);
        }
        if ($signatureChange->source === AgentConnectionMailSignature::SOURCE_GMAIL) {
            $this->requireProviderSignatures($agentConnection)->updateSendAsSignature($signatureChange->address, static::buildProviderHtml($html, $logoPublicUrl));
            $agentConnectionMailSignature->providerContentHash = static::buildProviderTextHash(static::buildProviderHtml($html, $logoPublicUrl));
            $agentConnectionMailSignature->providerSyncedAt = new DateTime();
        }
        $agentConnectionMailSignature->source = $signatureChange->source;
        $agentConnectionMailSignatureVersion = $this->writeVersion(
            $agentConnectionMailSignature,
            $html,
            $text,
            $signatureChange->revertToVersionId !== null ? AgentConnectionMailSignatureVersion::ORIGIN_REVERTED : $signatureChange->origin,
            $layout,
            $logoFileReference,
            $logoPublicUrl,
            $signatureChange->evidence,
            $agentConnectionOperation->actingAccountId,
            $agentConnectionOperation->getConversationId(),
            $signatureChange->revertToVersionId
        );
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = 'signature-version-' . $agentConnectionMailSignatureVersion->id;
        return $sendResult;
    }

    /**
     * Compares the provider's signature of `$address` with the last one read: a first read writes a version
     * READ_FROM_PROVIDER, a changed one CHANGED_AT_PROVIDER (made current while the source is GMAIL; a MANAGED signature
     * keeps its own). Nothing for a connection without provider signatures or an address it does not send as.
     */
    public function syncFromProvider(AgentConnection $agentConnection, string $address, ?AgentConnectionMailSendAsAddresses $sendAsAddresses = null): ?AgentConnectionMailSignature
    {
        $address = AgentConnectionMailSignature::normalizeAddress($address);
        if (!$this->hasSignatureTables()) {
            return null;
        }
        $adapter = $this->findProviderSignatures($agentConnection);
        if ($adapter === null) {
            return $this->findSignature($agentConnection, $address);
        }
        $sendAsAddress = ($sendAsAddresses ?? $adapter->listSendAsAddresses())->findByAddress($address);
        if ($sendAsAddress === null || $sendAsAddress->signatureHtml === null) {
            return $this->findSignature($agentConnection, $address);
        }
        $providerHtml = static::sanitizeForeignHtml($sendAsAddress->signatureHtml);
        $providerHash = static::buildProviderTextHash($providerHtml);
        $agentConnectionMailSignature = $this->findSignature($agentConnection, $address);
        $isFirstRead = $agentConnectionMailSignature === null;
        $agentConnectionMailSignature ??= $this->createSignature($agentConnection, $address, AgentConnectionMailSignature::SOURCE_GMAIL);
        if ($agentConnectionMailSignature->providerContentHash === $providerHash) {
            return $agentConnectionMailSignature;
        }
        $agentConnectionMailSignature->providerContentHash = $providerHash;
        $agentConnectionMailSignature->providerSyncedAt = new DateTime();
        $this->writeVersion(
            $agentConnectionMailSignature,
            $providerHtml,
            static::buildTextOfHtml($providerHtml),
            $isFirstRead || $agentConnectionMailSignature->currentVersionId === null ? AgentConnectionMailSignatureVersion::ORIGIN_READ_FROM_PROVIDER : AgentConnectionMailSignatureVersion::ORIGIN_CHANGED_AT_PROVIDER,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            $agentConnectionMailSignature->source === AgentConnectionMailSignature::SOURCE_GMAIL
        );
        return $agentConnectionMailSignature;
    }

    /** Switches auto-append of an address on or off (a row is created when none exists, source MANAGED) */
    public function setAutoAppend(AgentConnection $agentConnection, string $address, bool $isAutoAppendEnabled): AgentConnectionMailSignature
    {
        $this->requireSignatureTables();
        $agentConnectionMailSignature = $this->findSignature($agentConnection, $address) ?? $this->createSignature($agentConnection, $address, AgentConnectionMailSignature::SOURCE_MANAGED);
        $agentConnectionMailSignature->isAutoAppendEnabled = $isAutoAppendEnabled;
        $this->persist($agentConnectionMailSignature);
        return $agentConnectionMailSignature;
    }

    /** Sets where the signature of an address lives (GMAIL follows the provider from now on), without a new version */
    public function switchSource(AgentConnection $agentConnection, string $address, string $source): AgentConnectionMailSignature
    {
        if (!in_array($source, AgentConnectionMailSignature::SOURCES, true)) {
            throw new AgentConnectionRefusedException('The source is GMAIL or MANAGED.');
        }
        $this->requireSignatureTables();
        $agentConnectionMailSignature = $this->findSignature($agentConnection, $address) ?? $this->createSignature($agentConnection, $address, $source);
        $agentConnectionMailSignature->source = $source;
        $this->persist($agentConnectionMailSignature);
        return $agentConnectionMailSignature;
    }

    /** The adapter that keeps signatures at the provider; null for a mailbox without (IMAP) */
    public function findProviderSignatures(AgentConnection $agentConnection): ?MailSignaturesAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $adapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        return $adapter instanceof MailSignaturesAgentConnectionAdapter ? $adapter : null;
    }

    /** @throws AgentConnectionRefusedException a mailbox that keeps no signatures at the provider */
    public function requireProviderSignatures(AgentConnection $agentConnection): MailSignaturesAgentConnectionAdapter
    {
        return $this->findProviderSignatures($agentConnection)
            ?? throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" keeps no signature at its provider: set it as MANAGED.");
    }

    /**
     * Whether the signature can be set IN the provider: a mailbox with provider signatures, and for Google the grant of
     * `gmail.settings.basic`. Without it the signature is MANAGED (or the owner consents once more).
     */
    public function canSetAtProvider(AgentConnection $agentConnection): bool
    {
        if ($this->findProviderSignatures($agentConnection) === null) {
            return false;
        }
        if ($agentConnection->provider === AgentConnection::PROVIDER_GOOGLE) {
            return GoogleAgentConnectionAdapter::isMailSignatureScopeGranted($agentConnection->getGrantedScopeList());
        }
        return true;
    }

    public function findSignature(AgentConnection $agentConnection, string $address): ?AgentConnectionMailSignature
    {
        $address = AgentConnectionMailSignature::normalizeAddress($address);
        foreach ($this->findSignaturesOfConnection($agentConnection)->getElements() as $agentConnectionMailSignature) {
            if ($agentConnectionMailSignature->address === $address) {
                return $agentConnectionMailSignature;
            }
        }
        return null;
    }

    public function findSignaturesOfConnection(AgentConnection $agentConnection): AgentConnectionMailSignatures
    {
        if (!$this->hasSignatureTables()) {
            return AgentConnectionMailSignatures::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionMailSignatures::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->orderBy("$alias.address", 'ASC');
            return $repository->find($queryBuilder, false) ?? AgentConnectionMailSignatures::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The versions of a signature, newest first */
    public function findVersionsOfSignature(AgentConnectionMailSignature $agentConnectionMailSignature): AgentConnectionMailSignatureVersions
    {
        if (!$this->hasSignatureTables()) {
            return AgentConnectionMailSignatureVersions::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionMailSignatureVersions::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionMailSignatureId = :signatureId")->setParameter('signatureId', (int)$agentConnectionMailSignature->id)
                ->orderBy("$alias.versionNumber", 'DESC');
            return $repository->find($queryBuilder, false) ?? AgentConnectionMailSignatureVersions::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    public function findVersion(int $versionId): ?AgentConnectionMailSignatureVersion
    {
        if (!$this->hasSignatureTables()) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionMailSignatureVersion = AgentConnectionMailSignatureVersion::getService()->find($versionId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionMailSignatureVersion instanceof AgentConnectionMailSignatureVersion ? $agentConnectionMailSignatureVersion : null;
    }

    /** The current version of an address; null without one */
    public function findCurrentVersion(AgentConnection $agentConnection, string $address): ?AgentConnectionMailSignatureVersion
    {
        $agentConnectionMailSignature = $this->findSignature($agentConnection, $address);
        return $agentConnectionMailSignature?->currentVersionId !== null ? $this->findVersion((int)$agentConnectionMailSignature->currentVersionId) : null;
    }

    /** Whether the two tables exist ({@see AgentConnectionMailSignatureSchemaService}); false before their DDL */
    public function hasSignatureTables(): bool
    {
        return $this->findMissingSignatureTablesReason() === null;
    }

    /**
     * @throws AgentConnectionRefusedException before the DDL of the two tables
     */
    public function requireSignatureTables(): void
    {
        $missingTablesReason = $this->findMissingSignatureTablesReason();
        if ($missingTablesReason !== null) {
            throw new AgentConnectionRefusedException('Mail signatures cannot be stored yet: ' . $missingTablesReason . ' (the application has not created their tables). Mails are drafted and sent without a signature.');
        }
    }

    /** Null when both tables exist; else what is missing */
    protected function findMissingSignatureTablesReason(): ?string
    {
        /** @var AgentConnectionMailSignatureSchemaService $agentConnectionMailSignatureSchemaService */
        $agentConnectionMailSignatureSchemaService = DDDService::instance()->getService(AgentConnectionMailSignatureSchemaService::class);
        return $agentConnectionMailSignatureSchemaService->findMissingSchemaReason();
    }

    protected function createSignature(AgentConnection $agentConnection, string $address, string $source): AgentConnectionMailSignature
    {
        $agentConnectionMailSignature = AgentConnectionMailSignature::newInstance();
        $agentConnectionMailSignature->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionMailSignature->address = AgentConnectionMailSignature::normalizeAddress($address);
        $agentConnectionMailSignature->source = $source;
        $agentConnectionMailSignature->isAutoAppendEnabled = true;
        $this->persist($agentConnectionMailSignature);
        return $agentConnectionMailSignature;
    }

    /** Writes the next version of a signature and (unless `$makeCurrent` is false) makes it the current one */
    protected function writeVersion(
        AgentConnectionMailSignature $agentConnectionMailSignature,
        string $html,
        string $text,
        string $origin,
        ?string $layout,
        ?string $logoFileReference,
        ?string $logoPublicUrl,
        ?AgentConnectionMailSignatureEvidence $evidence,
        ?int $setByAccountId,
        ?int $aIConversationId,
        ?int $revertedToVersionId,
        bool $makeCurrent = true
    ): AgentConnectionMailSignatureVersion {
        $latestVersion = $this->findVersionsOfSignature($agentConnectionMailSignature)->first();
        $agentConnectionMailSignatureVersion = AgentConnectionMailSignatureVersion::newInstance();
        $agentConnectionMailSignatureVersion->agentConnectionMailSignatureId = (int)$agentConnectionMailSignature->id;
        $agentConnectionMailSignatureVersion->versionNumber = (int)($latestVersion?->versionNumber ?? 0) + 1;
        $agentConnectionMailSignatureVersion->html = $html;
        $agentConnectionMailSignatureVersion->text = $text;
        $agentConnectionMailSignatureVersion->contentHash = static::buildContentHash($html, $text);
        $agentConnectionMailSignatureVersion->origin = $origin;
        $agentConnectionMailSignatureVersion->layout = $layout;
        $agentConnectionMailSignatureVersion->logoFileReference = $logoFileReference;
        $agentConnectionMailSignatureVersion->logoPublicUrl = $logoPublicUrl;
        if ($evidence !== null) {
            $agentConnectionMailSignatureVersion->evidence = $evidence;
        }
        $agentConnectionMailSignatureVersion->setByAccountId = $setByAccountId;
        $agentConnectionMailSignatureVersion->aIConversationId = $aIConversationId;
        $agentConnectionMailSignatureVersion->revertedToVersionId = $revertedToVersionId;
        $this->persist($agentConnectionMailSignatureVersion);
        if ($makeCurrent) {
            $agentConnectionMailSignature->currentVersionId = (int)$agentConnectionMailSignatureVersion->id;
        }
        $this->persist($agentConnectionMailSignature);
        return $agentConnectionMailSignatureVersion;
    }

    protected function persist(AgentConnectionMailSignature|AgentConnectionMailSignatureVersion $entity): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $entity->update();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }
}
