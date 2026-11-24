<?php

declare(strict_types=1);

namespace App\Support\Site;

use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode as QrEncoder;
use chillerlan\QRCode\QROptions;

/**
 * "QR ile aç": site adresinin QR kodu sunucuda, saf PHP ile satır içi SVG olarak üretilir (dış servis veya
 * CDN betiği yok; eski site cdnjs'ten qrcodejs yüklüyordu). Renk ve boyut site-extra.css'teki .qr kuralındadır.
 */
final class QrCode
{
    public function svg(string $data): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
            'addQuietzone' => false,
            'cssClass' => 'qr-svg',
        ]);

        $svg = (string) new QrEncoder($options)->render($data);

        // Ekran okuyucular için ad; SVG dekoratif değil, bir bağlantıyı temsil eder.
        return (string) preg_replace('/^<svg /', '<svg role="img" aria-label="'.e('QR kod: '.$data).'" ', trim($svg), 1);
    }
}
