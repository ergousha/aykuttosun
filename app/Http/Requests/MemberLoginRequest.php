<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Members\MemberEmail;
use Illuminate\Foundation\Http\FormRequest;

final class MemberLoginRequest extends FormRequest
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
            'eposta' => ['required', 'string', 'email', 'max:'.MemberEmail::MAX_LENGTH],
            'parola' => ['required', 'string', 'max:255'],
            'hatirla' => ['nullable', 'boolean'],
            'hedef' => ['nullable', 'string', 'max:255'],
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
            'parola' => 'parola',
        ];
    }
}
