<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberRegisterRequest;
use App\Models\Member;
use App\Support\Http\Turnstile;
use App\Support\Members\MemberPages;
use App\Support\Members\MemberRegistrar;
use App\Support\Members\MemberSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Site üyeliği kayıt ekranı (#64): GET/POST /kayit.
 */
final class MemberRegistrationController extends Controller
{
    public function create(MemberRegistrar $registrar, MemberPages $pages, Turnstile $turnstile): Response
    {
        return response($pages->register($registrar->consentNotice(), $turnstile));
    }

    public function store(MemberRegisterRequest $request, MemberRegistrar $registrar, MemberSession $sessions): RedirectResponse
    {
        $result = $registrar->register($request->submission(), $request->ip());

        if ($result['status'] === MemberRegistrar::STATUS_OK && $result['member'] instanceof Member) {
            $sessions->completeLogin($request, $result['member']);

            return redirect()
                ->route('site.uyelik.dogrula')
                ->with('uyelik.basari', 'Üyeliğiniz oluşturuldu. E-posta adresinize gönderilen doğrulama bağlantısına tıklayarak hesabınızı etkinleştirin.');
        }

        $message = match ($result['status']) {
            MemberRegistrar::STATUS_BOT_FAILED => 'Güvenlik doğrulaması tamamlanamadı. Lütfen tekrar deneyin.',
            MemberRegistrar::STATUS_CONSENT_OUTDATED => 'Aydınlatma ve onay metni güncellenmiş. Lütfen yeniden onaylayın.',
            MemberRegistrar::STATUS_BLOCKED => 'Bu e-posta adresi ile üyelik oluşturulamaz.',
            MemberRegistrar::STATUS_DUPLICATE => 'Bu e-posta adresi ile kayıtlı bir hesap zaten bulunuyor. Giriş yapabilir veya parolanızı sıfırlayabilirsiniz.',
            default => 'Üyelik oluşturulamadı. Lütfen bilgilerinizi kontrol edin.',
        };

        $errorField = match ($result['status']) {
            MemberRegistrar::STATUS_BLOCKED, MemberRegistrar::STATUS_DUPLICATE => 'eposta',
            MemberRegistrar::STATUS_CONSENT_OUTDATED => 'onay',
            default => 'kayit',
        };

        return redirect()
            ->route('site.uyelik.kayit')
            ->withInput($request->except(['parola', 'parola_confirmation', 'onay', 'onay_surumu']))
            ->withErrors([$errorField => $message]);
    }
}
