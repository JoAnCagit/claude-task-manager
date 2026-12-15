<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTasksRequest extends FormRequest
{
    public const OPEN = 'abiertas';

    public const ALL = 'todas';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'carpeta' => ['nullable', 'string', 'max:255'],
            'proyecto' => ['nullable', 'string', 'max:255'],
            'buscar' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', Rule::in([self::OPEN, self::ALL])],
        ];
    }
}
