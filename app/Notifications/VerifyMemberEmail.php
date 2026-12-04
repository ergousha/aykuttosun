<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Site üyesi e-posta doğrulama bildirimi (#64): imzalı, 60 dakika geçerli bağlantı kuyruktan gönderilir.
 */
class VerifyMemberEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public const int EXPIRE_MINUTES = 60;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject('E-posta Adresinizi Doğrulayın – Aykut Tosun')
            ->greeting('Merhaba,')
            ->line('Aykut Tosun sitesindeki üyeliğinizi tamamlamak için aşağıdaki düğmeye tıklayarak e-posta adresinizi doğrulayın.')
            ->action('E-posta Adresimi Doğrula', $url)
            ->line('Bu bağlantı '.self::EXPIRE_MINUTES.' dakika boyunca geçerlidir.')
            ->line('Bu hesabı siz oluşturmadıysanız bu e-postayı dikkate almayabilirsiniz.');
    }

    public function verificationUrl(object $notifiable): string
    {
        if (! $notifiable instanceof Member) {
            return URL::to('/eposta-dogrula');
        }

        return URL::temporarySignedRoute(
            'site.uyelik.dogrula.onayla',
            Carbon::now()->addMinutes(self::EXPIRE_MINUTES),
            [
                'id' => $notifiable->getKey(),
                'hash' => hash('sha256', $notifiable->getEmailForVerification()),
            ],
        );
    }
}
