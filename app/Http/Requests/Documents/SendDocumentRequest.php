<?php

namespace App\Http\Requests\Documents;

use App\Support\DocumentPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SendDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        $rules = [
            'title' => [$this->isMethod('post') ? 'required' : 'nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            ...self::destinationRules($this->integer('department_id')),
            'route_id' => [$this->isMethod('post') ? 'prohibited' : 'required', 'integer'],
        ];

        if ($this->isMethod('post')) {
            $rules += [
                'priority' => ['nullable', Rule::enum(DocumentPriority::class)],
                'creation_token' => ['nullable', 'uuid'],
                'attachment_count' => ['sometimes', 'integer', 'min:0', 'max:'.config('document-attachments.max_files')],
                'attachments' => ['sometimes', 'array', 'list', 'max:'.config('document-attachments.max_files')],
                'attachments.*' => ['required', 'file', 'max:'.config('document-attachments.max_file_kib'), 'mimetypes:'.implode(',', config('document-attachments.mime_types'))],
                'attachment_sources' => ['sometimes', 'array', 'list', 'max:'.config('document-attachments.max_files')],
                'attachment_sources.*' => ['required', Rule::in(['upload', 'camera'])],
            ];
        }

        return $rules;
    }

    public static function destinationRules(int $departmentId): array
    {
        return [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'recipient_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)->where('department_id', $departmentId)],
        ];
    }

    public function after(): array
    {
        if (! $this->isMethod('post')) {
            return [];
        }

        return [function (Validator $validator): void {
            $files = $this->file('attachments', []);
            if (! is_array($files)) {
                return;
            }
            if ($this->has('attachment_count') && count($files) !== $this->integer('attachment_count')) {
                $validator->errors()->add('attachments', 'Some attachments were not received. Check the upload size and try again.');
            }
            $bytes = 0;
            foreach ($files as $file) {
                if ($file instanceof UploadedFile && $file->isValid()) {
                    $bytes += $file->getSize();
                }
            }
            if ($bytes > config('document-attachments.max_total_kib') * 1024) {
                $validator->errors()->add('attachments', 'The combined attachment size exceeds the allowed limit.');
            }
        }];
    }
}
