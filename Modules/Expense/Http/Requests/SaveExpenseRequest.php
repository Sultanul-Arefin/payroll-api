<?php

namespace Modules\Expense\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Multipart forms send arrays and booleans as text: accept both. */
    protected function prepareForValidation(): void
    {
        if ($this->has('confirm_duplicate')) {
            $this->merge(['confirm_duplicate' => filter_var($this->input('confirm_duplicate'), FILTER_VALIDATE_BOOLEAN)]);
        }

        if (is_string($this->input('remove_receipts'))) {
            $decoded = json_decode($this->input('remove_receipts'), true);
            if (is_array($decoded)) {
                $this->merge(['remove_receipts' => $decoded]);
            }
        }
    }

    public function rules(): array
    {
        $r = config('expense.receipts');

        return [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'category_id' => ['nullable', 'integer'],
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'description' => ['nullable', 'string', 'max:2000'],
            // set when a rejected claim is edited and sent again as a new claim
            'resubmit_from_id' => ['nullable', 'integer'],
            // set after the employee confirmed "yes, this is a different expense"
            'confirm_duplicate' => ['sometimes', 'boolean'],
            'receipts' => ['sometimes', 'array', 'max:'.$r['max_files']],
            'receipts.*' => ['file', 'max:'.$r['max_kb'], 'mimes:'.implode(',', $r['mimes'])],
            'remove_receipts' => ['sometimes', 'array'],
            'remove_receipts.*' => ['string'],
        ];
    }
}
