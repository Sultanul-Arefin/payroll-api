<?php

namespace Modules\Expense\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // The employee must be told why, so a reason is required.
        return ['note' => ['required', 'string', 'min:3', 'max:1000']];
    }
}
