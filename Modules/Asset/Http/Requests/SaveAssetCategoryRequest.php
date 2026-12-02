<?php

namespace Modules\Asset\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Asset\Entities\AssetCategory;

class SaveAssetCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:2', 'max:100']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $taken = AssetCategory::query()
                ->where('company_id', $this->user()->company_id)
                ->where('name', trim((string) $this->input('name')))
                ->when($this->route('id'), fn ($q) => $q->where('id', '!=', $this->route('id')))
                ->exists();
            if ($taken) {
                $v->errors()->add('name', 'This category already exists.');
            }
        });
    }
}
