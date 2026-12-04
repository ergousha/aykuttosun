<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Members\MemberEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class MemberPasswordResetConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'eposta' => ['required', 'string', 'email', 'max:'.MemberEmail::MAX_LENGTH],
            'parola' => ['required', 'string', 'confirmed', Password::default()],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function attributes(): array
    {
        return [
            'eposta' => 'e-posta adresi',
            'parola' => 'yeni parola',
            'parola_confirmation' => 'yeni parola tekrarı',
        ];
    }
}
