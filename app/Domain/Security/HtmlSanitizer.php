<?php

declare(strict_types=1);

namespace App\Domain\Security;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * İzin listesiyle zengin metin temizleyici (TG-SEC-08). Zengin metin bu sınıftan geçmeden kaydedilmez.
 *
 * İzinli: p, br, strong/b, em/i, u, s, sup, sub, blockquote, cite, h2–h4, ul/ol/li, a[href|title|target],
 * span[dir|lang], p[dir|lang]. Bağlantılarda yalnızca http, https, mailto, tel; target="_blank" bağlantılara
 * rel="noopener noreferrer" eklenir. Betik, stil, olay öznitelikleri, iframe ve görseller atılır.
 */
final class HtmlSanitizer
{
    public const string ALLOWED_HTML = 'p[dir|lang],br,strong,b,em,i,u,s,sup,sub,blockquote,cite,h2,h3,h4,ul,ol,li,'
        .'a[href|title|target],span[dir|lang]';

    private ?HTMLPurifier $purifier = null;

    /**
     * @param  string|null  $cacheDirectory  HTMLPurifier tanım önbelleği; null ise önbellek kapalıdır
     */
    public function __construct(private readonly ?string $cacheDirectory = null) {}

    public function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return trim($this->purifier()->purify($html));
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
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('Cache.SerializerPath', $this->usableCacheDirectory());

        if ($this->usableCacheDirectory() === null) {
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
