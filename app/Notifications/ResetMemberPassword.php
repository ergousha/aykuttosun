<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use SensitiveParameter;

/**
 * Site üyesi parola sıfırlama bildirimi (#64): 60 dakika geçerli tek kullanımlık bağlantı kuyruktan gönderilir.
 */
class ResetMemberPassword extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(#[SensitiveParameter] private readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = $notifiable instanceof Member ? $notifiable->getEmailForPasswordReset() : '';
        $url = URL::route('site.uyelik.parola-sifirla.form', [
            'token' => $this->token,
            'email' => $email,
        ]);

        return (new MailMessage)
            ->subject('Parola Sıfırlama Talebi – Aykut Tosun')
            ->greeting('Merhaba,')
            ->line('Hesabınız için parola sıfırlama talebi aldık. Yeni parolanızı belirlemek için aşağıdaki bağlantıyı kullanabilirsiniz.')
            ->action('Parolamı Sıfırla', $url)
            ->line('Bu bağlantı 60 dakika boyunca geçerlidir. Parolanız yenilendiğinde diğer tüm açık oturumlarınız kapatılır.')
            ->line('Bu talebi siz yapmadıysanız başka bir işlem yapmanıza gerek yoktur.');
    }
}
