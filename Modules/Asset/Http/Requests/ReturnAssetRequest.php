<?php

namespace Modules\Asset\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Asset\Entities\Asset;

class ReturnAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'returned_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'condition_on_return' => ['required', Rule::in(Asset::CONDITIONS)],
            // What happens to the asset next: back in stock, to repair, scrapped, or lost.
            'status_after' => ['required', Rule::in(Asset::MANUAL_STATUSES)],
            'return_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
