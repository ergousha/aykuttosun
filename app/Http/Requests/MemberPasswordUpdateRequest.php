<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\ErrorBag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

#[ErrorBag('parola')]
final class MemberPasswordUpdateRequest extends FormRequest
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
            'mevcut_parola' => ['required', 'string', 'current_password:member'],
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
            'mevcut_parola' => 'mevcut parola',
            'parola' => 'yeni parola',
            'parola_confirmation' => 'yeni parola tekrarı',
        ];
    }
}
