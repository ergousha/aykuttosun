<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\WhatsApp\FilledTemplate;
use App\Domain\WhatsApp\GraphError;
use App\Domain\WhatsApp\SendResult;
use App\Exceptions\OutboundRequestBlocked;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Cloud API istemcisi (TG-APP-17). Yalnızca Laravel Http facade'ı kullanılır; her istek dış HTTP izin
 * listesinden geçer (TG-SEC-16: üretimde graph.facebook.com, yerelde/testte yalnızca taklit). Erişim anahtarı
 * ayarlardan (şifreli) okunur. İstek gövdesi (Zoom bağlantısı içerebilir) günlüğe yazılmaz.
 */
final readonly class WhatsAppClient
{
    public const int TIMEOUT_SECONDS = 15;

    public const int CONNECT_TIMEOUT_SECONDS = 5;

    public function __construct(private WhatsAppConfig $config) {}

    /**
     * @param  string  $to  alıcı rakamları (ülke kodlu, "+" yok)
     */
    public function sendTemplate(string $to, FilledTemplate $template, ?string $callbackData = null): SendResult
    {
        $url = sprintf('%s/%s/%s/messages', $this->config->graphBaseUrl(), $this->config->apiVersion(), rawurlencode($this->config->phoneNumberId()));

        try {
            $response = $this->request()->post($url, $template->payload($to, $callbackData));
        } catch (ConnectionException $exception) {
            return SendResult::failed($this->connectionError($exception));
        } catch (OutboundRequestBlocked) {
            return SendResult::failed($this->blocked());
        }

        if ($response->successful()) {
            $wamid = $response->json('messages.0.id');

            return is_string($wamid) && $wamid !== ''
                ? SendResult::accepted($wamid)
                : SendResult::failed(GraphError::unknownOutcome('Yanıtta mesaj kimliği yok.'));
        }

        return SendResult::failed($this->errorFrom($response));
    }

    /**
     * "Bağlantıyı sına": telefon numarası kimliğinin bilgilerini okur (mesaj göndermez, ücretsizdir).
     */
    public function checkConnection(): ConnectionCheck
    {
        if (! $this->config->isConfigured()) {
            return ConnectionCheck::failed('Ayarlar eksik: '.implode(', ', $this->config->missing()).'.');
        }

        $url = sprintf('%s/%s/%s', $this->config->graphBaseUrl(), $this->config->apiVersion(), rawurlencode($this->config->phoneNumberId()));

        try {
            $response = $this->request()->get($url, ['fields' => 'display_phone_number,verified_name,quality_rating']);
        } catch (ConnectionException) {
            return ConnectionCheck::failed('WhatsApp servisine bağlanılamadı ('.$this->config->graphBaseUrl().').');
        } catch (OutboundRequestBlocked) {
            return ConnectionCheck::failed($this->blocked()->message);
        }

        if (! $response->successful()) {
            $error = $this->errorFrom($response);

            return ConnectionCheck::failed($error->reason().($error->code > 0 ? ' (kod '.$error->code.')' : ''));
        }

        $phone = $response->json('display_phone_number');
        $name = $response->json('verified_name');
        $quality = $response->json('quality_rating');

        return ConnectionCheck::succeeded(
            is_string($phone) ? $phone : null,
            is_string($name) ? $name : null,
            is_string($quality) ? $quality : null,
        );
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->config->accessToken())
            ->acceptJson()
            ->asJson()
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS);
    }

    private function errorFrom(Response $response): GraphError
    {
        $retryAfter = $response->header('Retry-After');
        $body = $response->json();

        return GraphError::fromResponse(
            is_array($body) ? $body : null,
            $response->status(),
            is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    /**
     * Bağlantı kurulamadıysa istek Meta'ya ulaşmamıştır (yeniden denenir); bağlantı kurulup yanıt beklenirken zaman
     * aşımı olduysa mesaj gitmiş olabilir (yeniden denenmez, K-D2-05).
     */
    private function connectionError(ConnectionException $exception): GraphError
    {
        $message = $exception->getMessage();
        $neverReached = preg_match('/cURL error (6|7|35|60)\b|Could not resolve|Failed to connect|Connection refused|Connection timed out/i', $message) === 1;

        if (! $neverReached && preg_match('/timed out|cURL error 28\b/i', $message) === 1) {
            return GraphError::unknownOutcome('Yanıt beklenirken zaman aşımı.');
        }

        return GraphError::network('Bağlantı kurulamadı.');
    }

    private function blocked(): GraphError
    {
        return new GraphError(GraphError::LOCAL, 'Dış istek engellendi', 'WhatsApp grafik adresi bu ortamın dış HTTP izin listesinde değil.');
    }
}
