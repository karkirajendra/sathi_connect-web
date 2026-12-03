<?php

declare(strict_types=1);

namespace App\Support\Cms;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\File;

/**
 * Allow-list HTML sanitiser for CMS rich text (HTMLPurifier).
 *
 * Runs on every write, so stored HTML is always safe to render with v-html:
 * no scripts, event handlers, styles, iframes or forms; links limited to
 * http(s)/mailto/tel and get rel="noopener noreferrer"; images only from this
 * site (external resources disabled), so content cannot track readers.
 */
final class HtmlSanitizer
{
    private ?HTMLPurifier $purifier = null;

    public function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }
        $clean = trim($this->purifier()->purify($html));

        return $clean === '' || $clean === '<p></p>' ? null : $clean;
    }

    /** Plain-text projection (search snippets, meta descriptions). */
    public static function text(?string $html, int $limit = 300): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES | ENT_HTML5)));

        return mb_strimwidth($text, 0, $limit, '…');
    }

    private function purifier(): HTMLPurifier
    {
        if ($this->purifier !== null) {
            return $this->purifier;
        }

        $cache = storage_path('framework/cache/htmlpurifier');
        File::ensureDirectoryExists($cache, 0755);

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', $cache);
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('HTML.Allowed', implode(',', [
            'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'code', 'pre', 'blockquote',
            'h2', 'h3', 'h4', 'ul', 'ol', 'li',
            'a[href|title|target]', 'img[src|alt|title|width|height]',
            'table', 'thead', 'tbody', 'tr', 'th', 'td',
        ]));
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('URI.DisableExternalResources', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('Core.Encoding', 'UTF-8');

        return $this->purifier = new HTMLPurifier($config);
    }
}
