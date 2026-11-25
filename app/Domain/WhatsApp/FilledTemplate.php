<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Bir alıcının değerleriyle doldurulmuş şablon. Değerler (Zoom bağlantısı dahil) yalnızca bellekte ve Meta'ya giden
 * istekte bulunur; veritabanına ve günlüğe yazılmaz (TG-APP-14, TG-SEC-13).
 */
final readonly class FilledTemplate
{
    /**
     * @param  list<string>  $parameters  {{1}} … {{n}} değerleri
     */
    public function __construct(
        public string $name,
        public string $language,
        public array $parameters,
        public ?string $body = null,
    ) {}

    /**
     * WhatsApp Cloud API şablon mesajı gövdesi (POST /{sürüm}/{telefon-kimliği}/messages).
     *
     * @param  string  $to  alıcı: ülke koduyla, "+" olmadan rakamlar (PhoneNumber::digits())
     * @param  string|null  $callbackData  Meta'nın durum webhook'unda aynen geri gönderdiği değer (en çok 512 karakter)
     * @return array<string, mixed>
     */
    public function payload(string $to, ?string $callbackData = null): array
    {
        $template = [
            'name' => $this->name,
            'language' => ['code' => $this->language],
        ];

        if ($this->parameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(static fn (string $text): array => ['type' => 'text', 'text' => $text], $this->parameters),
            ]];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ];

        if ($callbackData !== null) {
            $payload['biz_opaque_callback_data'] = $callbackData;
        }

        return $payload;
    }

    /**
     * Gövde metninde yer tutucular değerlerle değiştirilmiş hâli (panel önizlemesi). Gövde bilinmiyorsa değerler
     * alt alta listelenir.
     */
    public function preview(): string
    {
        if ($this->body === null || trim($this->body) === '') {
            $lines = [];

            foreach ($this->parameters as $index => $value) {
                $lines[] = '{{'.($index + 1).'}} '.$value;
            }

            return implode("\n", $lines);
        }

        return (string) preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn (array $match): string => $this->parameters[(int) $match[1] - 1] ?? $match[0],
            $this->body,
        );
    }
}
