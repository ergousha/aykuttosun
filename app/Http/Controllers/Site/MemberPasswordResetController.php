<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberPasswordResetConfirmRequest;
use App\Http\Requests\MemberPasswordResetRequest;
use App\Support\Members\MemberAuthenticator;
use App\Support\Members\MemberPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;

/**
 * Üye parola sıfırlama ekranları (#64): GET/POST /parola-sifirla, GET/POST /parola-sifirla/{token}.
 */
final class MemberPasswordResetController extends Controller
{
    public function create(MemberPages $pages): Response
    {
        return response($pages->forgotPassword());
    }

    public function store(MemberPasswordResetRequest $request, MemberAuthenticator $authenticator): RedirectResponse
    {
        $authenticator->sendPasswordResetLink((string) $request->string('eposta'));

        return redirect()
            ->route('site.uyelik.parola-sifirla')
            ->with('uyelik.basari', __('passwords.sent'));
    }

    public function edit(Request $request, string $token, MemberPages $pages): Response
    {
        $email = $request->input('email');

        return response($pages->resetPassword($token, is_string($email) ? $email : ''));
    }

    public function update(MemberPasswordResetConfirmRequest $request, string $token, MemberAuthenticator $authenticator): RedirectResponse
    {
        $status = $authenticator->resetPassword(
            (string) $request->string('eposta'),
            $token,
            (string) $request->string('parola'),
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()
                ->route('site.uyelik.giris')
                ->with('uyelik.basari', __('passwords.reset'));
        }

        return redirect()
            ->route('site.uyelik.parola-sifirla.form', ['token' => $token, 'email' => (string) $request->string('eposta')])
            ->withInput($request->only('eposta'))
            ->withErrors(['eposta' => __('passwords.token')]);
    }
}
