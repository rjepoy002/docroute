<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class BulkDocumentActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        $id = '[1-9][0-9]{0,17}';

        return [
            'documents' => ['required', 'array', 'list', 'min:1', 'max:'.config('document-routing.bulk_max_documents')],
            'documents.*' => ['required', 'string', "regex:/\A(?:(?:native|legacy):$id:route:$id|legacy:$id:projection:$id:$id)\z/"],
            'reason' => DocumentActionRequest::reasonRules($this->routeIs('documents.bulk-decline'), 'prohibited'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $identities = array_map(fn (string $item) => implode(':', array_slice(explode(':', $item), 0, 2)), $this->input('documents'));
            if (count($identities) !== count(array_unique($identities))) {
                $validator->errors()->add('documents', 'Select each document only once.');
            }
        }];
    }
}
