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

        $action = $this->route('action');

        return [
            'documents' => ['required', 'array', 'list', 'min:1', 'max:'.config('document-routing.bulk_max_documents')],
            'documents.*' => ['required', 'string', "regex:/\A(?:(?:native|legacy):$id:route:$id|legacy:$id:projection:$id:$id)\z/"],
            'reason' => DocumentActionRequest::reasonRules($action === 'decline', 'prohibited'),
            'remarks' => [in_array($action, ['forward', 'close'], true) ? 'nullable' : 'prohibited', 'string', 'max:5000'],
        ] + ($action === 'forward' ? SendDocumentRequest::destinationRules($this->integer('department_id')) : [
            'department_id' => ['prohibited'],
            'recipient_id' => ['prohibited'],
        ]);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $tokens = $this->input('documents');
            $identities = array_map(fn (string $item) => implode(':', array_slice(explode(':', $item), 0, 2)), $tokens);
            if (count($identities) !== count(array_unique($identities))) {
                $validator->errors()->add('documents', 'Select each document only once.');
            }
        }];
    }
}
