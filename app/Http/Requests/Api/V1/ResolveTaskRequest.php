<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ResolveTaskRequest extends FormRequest
{
    /** Cabe siempre en una columna TEXT (65 535 bytes), aunque cada carácter ocupe 4. */
    public const MAX_TEXT = 16000;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'solucion' => ['required', 'string', 'max:'.self::MAX_TEXT],
            'causa' => ['nullable', 'string', 'max:'.self::MAX_TEXT],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['solucion' => 'solución'];
    }
}
