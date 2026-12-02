<?php

namespace Modules\Asset\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Asset\Entities\Asset;

class AssignAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'assigned_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'condition_on_assign' => ['nullable', Rule::in(Asset::CONDITIONS)],
            'assign_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
