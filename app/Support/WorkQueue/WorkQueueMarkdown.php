<?php

declare(strict_types=1);

namespace App\Support\WorkQueue;

use DOMDocument;
use DOMElement;
use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Str;

/**
 * GitHub issue gövdelerini (Markdown) yönetim paneli modalında güvenli biçimde çizmek için dönüştürücü.
 *
 * - Ham HTML atılır, güvensiz protokoller (javascript:, data: vb.) engellenir.
 * - Harici görseller panel CSP'sini (img-src 'self' data: blob:; config/security.php) ihlal etmemesi için
 *   güvenli harici bağlantıya dönüştürülür.
 * - Çıktı HTMLPurifier izin listesinden geçirilir; tüm bağlantılar yeni sekmede noopener noreferrer ile açılır.
 */
final class WorkQueueMarkdown
{
    public const string ALLOWED_HTML = 'p,br,strong,b,em,i,del,s,code,pre,blockquote,h1,h2,h3,h4,ul,ol,li,hr,'
        .'a[href|title|target],table,thead,tbody,tr,th,td';

    private ?HTMLPurifier $purifier = null;

    public function __construct(private readonly ?string $cacheDirectory = null) {}

    public function toSafeHtml(?string $markdown): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        $rendered = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $withoutImages = $this->replaceImagesWithLinks($rendered);
        $clean = trim($this->purifier()->purify($withoutImages));

        return $this->enforceExternalLinks($clean);
    }

    private function replaceImagesWithLinks(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $images = [];
        foreach ($dom->getElementsByTagName('img') as $img) {
            $images[] = $img;
        }

        foreach ($images as $img) {
            $src = trim($img->getAttribute('src'));
            $alt = trim($img->getAttribute('alt'));
            $label = $alt !== '' ? sprintf('[Görsel: %s]', $alt) : '[Görsel bağlantısı]';
            $parent = $img->parentNode;

            if (! $parent instanceof \DOMNode) {
                continue;
            }

            if ($this->isSafeHttpUrl($src)) {
                $link = $dom->createElement('a', $label);
                $link->setAttribute('href', $src);
                $link->setAttribute('target', '_blank');
                $parent->replaceChild($link, $img);
            } else {
                $parent->removeChild($img);
            }
        }

        $root = $dom->getElementsByTagName('div')->item(0);

        if (! $root instanceof DOMElement) {
            return '';
        }

        $result = '';
        foreach ($root->childNodes as $child) {
            $saved = $dom->saveHTML($child);
            if (is_string($saved)) {
                $result .= $saved;
            }
        }

        return $result;
    }

    private function enforceExternalLinks(string $html): string
    {
        if ($html === '' || ! str_contains($html, '<a')) {
            return $html;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($dom->getElementsByTagName('a') as $link) {
            $link->setAttribute('target', '_blank');
            $link->setAttribute('rel', 'noopener noreferrer');
        }

        $root = $dom->getElementsByTagName('div')->item(0);

        if (! $root instanceof DOMElement) {
            return $html;
        }

        $result = '';
        foreach ($root->childNodes as $child) {
            $saved = $dom->saveHTML($child);
            if (is_string($saved)) {
                $result .= $saved;
            }
        }

        return trim($result);
    }

    private function isSafeHttpUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return in_array($scheme, ['http', 'https'], true) && isset($parts['host']) && $parts['host'] !== '';
    }

    private function purifier(): HTMLPurifier
    {
        if ($this->purifier instanceof HTMLPurifier) {
            return $this->purifier;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('HTML.Allowed', self::ALLOWED_HTML);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('AutoFormat.RemoveEmpty', true);
        $cacheDir = $this->usableCacheDirectory();
        $config->set('Cache.SerializerPath', $cacheDir);

        if ($cacheDir === null) {
            $config->set('Cache.DefinitionImpl', null);
        }

        return $this->purifier = new HTMLPurifier($config);
    }

    private function usableCacheDirectory(): ?string
    {
        $directory = $this->cacheDirectory;

        if ($directory === null) {
            return null;
        }

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return null;
        }

        return is_writable($directory) ? $directory : null;
    }
}
