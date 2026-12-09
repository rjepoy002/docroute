<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class DocumentActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return [
            'route_id' => ['required', 'integer', 'min:1'],
            'reason' => self::reasonRules($this->routeIs('documents.decline')),
            'remarks' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public static function reasonRules(bool $required, string $otherwise = 'nullable'): array
    {
        return [$required ? 'required' : $otherwise, 'string', 'max:5000'];
    }
}
