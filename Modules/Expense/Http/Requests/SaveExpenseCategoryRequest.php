<?php

namespace Modules\Expense\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Expense\Entities\ExpenseCategory;

class SaveExpenseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            // Both are optional. Empty = no limit.
            'max_per_claim' => ['nullable', 'numeric', 'min:0.01', 'max:99999999.99'],
            'monthly_limit' => ['nullable', 'numeric', 'min:0.01', 'max:99999999.99'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $taken = ExpenseCategory::query()
                ->where('company_id', $this->user()->company_id)
                ->where('name', trim((string) $this->input('name')))
                ->when($this->route('id'), fn ($q) => $q->where('id', '!=', $this->route('id')))
                ->exists();
            if ($taken) {
                $v->errors()->add('name', 'This category already exists.');
            }

            $max = $this->input('max_per_claim');
            $monthly = $this->input('monthly_limit');
            if ($max !== null && $max !== '' && $monthly !== null && $monthly !== '' && (float) $monthly < (float) $max) {
                $v->errors()->add('monthly_limit', 'The monthly limit cannot be lower than the per-claim limit.');
            }
        });
    }
}
