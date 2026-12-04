<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Members\MemberEmail;
use Illuminate\Foundation\Http\FormRequest;

final class MemberPasswordResetRequest extends FormRequest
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
        ];
    }
}
