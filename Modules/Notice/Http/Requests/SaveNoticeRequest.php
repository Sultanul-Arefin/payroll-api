<?php

namespace Modules\Notice\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Notice\Entities\Notice;

class SaveNoticeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Multipart forms can't send nested arrays easily, so accept JSON strings too.
     */
    protected function prepareForValidation(): void
    {
        // Form-data sends booleans as text ("true"/"false"/"1"/"0"): normalise them.
        foreach (['is_pinned', 'send_email'] as $flag) {
            if ($this->has($flag)) {
                $this->merge([$flag => filter_var($this->input($flag), FILTER_VALIDATE_BOOLEAN)]);
            }
        }

        foreach (['targets', 'remove_attachments'] as $field) {
            if (is_string($this->input($field))) {
                $decoded = json_decode($this->input($field), true);
                if (is_array($decoded)) {
                    $this->merge([$field => $decoded]);
                }
            }
        }
    }

    public function rules(): array
    {
        $isUpdate = $this->route('id') !== null;
        $att = config('notice.attachment');

        return [
            'title' => ['required', 'string', 'min:2', 'max:250'],
            'body' => ['required', 'string', 'max:20000'],
            'priority' => ['required', Rule::in(Notice::PRIORITIES)],
            'is_pinned' => ['sometimes', 'boolean'],
            'send_email' => ['sometimes', 'boolean'],

            // draft | publish | schedule  (create only; use the /publish endpoint later)
            'action' => [$isUpdate ? 'nullable' : 'required', Rule::in(['draft', 'publish', 'schedule'])],
            'publish_at' => ['required_if:action,schedule', 'nullable', 'date_format:Y-m-d H:i:s', 'after:now'],
            'expires_at' => ['nullable', 'date_format:Y-m-d H:i:s', 'after:now'],

            'targets' => ['required', 'array', 'min:1', 'max:200'],
            'targets.*.type' => ['required', Rule::in([
                Notice::TARGET_ALL,
                Notice::TARGET_DEPARTMENT,
                Notice::TARGET_DESIGNATION,
                Notice::TARGET_USER,
            ])],
            'targets.*.id' => ['nullable', 'integer'],

            'attachments' => ['sometimes', 'array', 'max:'.$att['max_files']],
            'attachments.*' => ['file', 'max:'.$att['max_kb'], 'mimes:'.implode(',', $att['mimes'])],
            'remove_attachments' => ['sometimes', 'array'],
            'remove_attachments.*' => ['string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach ((array) $this->input('targets', []) as $i => $t) {
                $type = $t['type'] ?? null;
                if ($type && $type !== Notice::TARGET_ALL && empty($t['id'])) {
                    $v->errors()->add("targets.$i.id", 'A target id is required for this target type.');
                }
            }

            $publishAt = $this->input('publish_at');
            $expiresAt = $this->input('expires_at');
            if ($publishAt && $expiresAt && $expiresAt <= $publishAt) {
                $v->errors()->add('expires_at', 'Expiry must be after the publish time.');
            }
        });
    }
}
